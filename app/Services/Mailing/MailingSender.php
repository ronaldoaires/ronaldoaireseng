<?php

namespace App\Services\Mailing;

use App\Enums\MailingDeliveryStatus;
use App\Enums\MailingOrigin;
use App\Mail\MailingMail;
use App\Models\Mailing;
use App\Models\MailingDelivery;
use App\Models\MailingOptout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/**
 * Sends the confirmed mailings a batch at a time, from the scheduler. No queue
 * worker: shared hosting does not keep one running.
 *
 * The rule behind the statuses: never send twice by itself. What the server
 * refused can be tried again; when the answer got lost, a person decides.
 */
class MailingSender
{
    /** A batch stops here even if not finished, so runs never pile up. */
    private const MAX_SECONDS = 45;

    /** "Sending" for longer than this means the process died halfway. */
    private const STALE_MINUTES = 10;

    private bool $serverDown = false;

    /**
     * Sends one batch. Returns how many e-mails the server accepted.
     */
    public function run(): int
    {
        // The scheduler and the first batch after the confirmation may meet.
        $lock = Cache::lock('mailings:send', 120);

        if (! $lock->get()) {
            return 0;
        }

        try {
            $this->closeInterrupted();

            return $this->sendBatch();
        } finally {
            $lock->release();
        }
    }

    private function sendBatch(): int
    {
        $this->serverDown = false;

        $limit = min((int) config('mailing.per_run'), $this->leftThisHour());

        if ($limit < 1) {
            return 0;
        }

        $deliveries = $this->due()->with('mailing')->limit($limit)->get();

        if ($deliveries->isEmpty() || ! $this->serverIsUp($deliveries->pluck('mailing_id')->unique()->all())) {
            return 0;
        }

        $deadline = now()->addSeconds(self::MAX_SECONDS);
        $sent = 0;

        foreach ($deliveries as $delivery) {
            if ($this->serverDown || now()->greaterThan($deadline)) {
                break;
            }

            $sent += (int) $this->deliver($delivery);
        }

        $deliveries->pluck('mailing')->unique('id')->each->completeIfDone();

        return $sent;
    }

    private function due(): Builder
    {
        return MailingDelivery::query()
            ->where('status', MailingDeliveryStatus::Pending)
            ->whereHas('mailing', fn (Builder $query) => $query->sending())
            // Refused a moment ago: gives the server some time.
            ->where(fn (Builder $query) => $query
                ->whereNull('attempted_at')
                ->orWhere('attempted_at', '<=', now()->subMinutes((int) config('mailing.retry_minutes'))))
            ->orderBy('id');
    }

    private function leftThisHour(): int
    {
        $tried = MailingDelivery::query()->where('attempted_at', '>', now()->subHour())->count();

        return (int) config('mailing.per_hour') - $tried;
    }

    /**
     * Connects before touching any delivery. A wrong password or a server that
     * is offline stops the batch and leaves everyone in the queue.
     *
     * @param  array<int, int>  $mailingIds
     */
    private function serverIsUp(array $mailingIds): bool
    {
        $transport = Mail::mailer()->getSymfonyTransport();

        if (! $transport instanceof SmtpTransport) {
            return true;
        }

        try {
            $transport->start();
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            Mailing::query()->whereKey($mailingIds)->update([
                'last_error' => 'O servidor de e-mail não respondeu às '.now()->format('H:i').'. Ninguém perdeu o aviso: o site tenta de novo sozinho.',
            ]);

            return false;
        }

        Mailing::query()->whereKey($mailingIds)->whereNotNull('last_error')->update(['last_error' => null]);

        return true;
    }

    private function deliver(MailingDelivery $delivery): bool
    {
        // Atomic: whoever changes the row first is the one who sends. Checks the pause again,
        // so the button works in the middle of a batch.
        $claimed = MailingDelivery::query()
            ->whereKey($delivery->id)
            ->where('status', MailingDeliveryStatus::Pending)
            ->whereHas('mailing', fn (Builder $query) => $query->sending())
            ->update([
                'status' => MailingDeliveryStatus::Sending,
                'attempts' => $delivery->attempts + 1,
                'attempted_at' => now(),
            ]);

        if (! $claimed) {
            return false;
        }

        $delivery->refresh()->load(['user', 'mailing.products']);

        if ($reason = $this->reasonToSkip($delivery)) {
            // Nothing went out, so it does not count for the hourly limit.
            $delivery->attempted_at = null;
            $this->finish($delivery, MailingDeliveryStatus::Skipped, $reason);

            return false;
        }

        try {
            Mail::to($delivery->email, $delivery->name)->send(new MailingMail($delivery->mailing, $delivery));
        } catch (UnexpectedResponseException $exception) {
            $this->handleRefusal($delivery, $exception);

            return false;
        } catch (TransportExceptionInterface $exception) {
            // The connection broke after the message started: it may have been accepted.
            report($exception);
            $this->serverDown = true;
            $this->finish($delivery, MailingDeliveryStatus::Unknown, 'A conexão caiu durante o envio. Pode ter chegado ou não.');

            return false;
        } catch (Throwable $exception) {
            report($exception);
            $this->finish($delivery, MailingDeliveryStatus::Failed, 'Não foi possível montar ou endereçar a mensagem.');

            return false;
        }

        $simulated = in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['log', 'array'], true);
        $this->finish($delivery, $simulated ? MailingDeliveryStatus::Simulated : MailingDeliveryStatus::Sent);

        return true;
    }

    private function handleRefusal(MailingDelivery $delivery, UnexpectedResponseException $exception): void
    {
        $code = $exception->getCode();
        // Symfony wraps the answer of the server: keeps only the answer.
        $answer = preg_replace('~^.*with message "(.*)"\.?$~s', '$1', $exception->getMessage());
        $answer = Str::limit(Str::squish(strip_tags($answer)), 150);

        // 4xx: mailbox busy, greylisting, too many messages. The server asks to try later.
        if ($code >= 400 && $code < 500 && $delivery->attempts < (int) config('mailing.max_attempts')) {
            $delivery->update(['status' => MailingDeliveryStatus::Pending, 'detail' => 'Recusa temporária: '.$answer]);

            return;
        }

        if ($code >= 400 && $code < 600) {
            $this->finish($delivery, MailingDeliveryStatus::Failed, 'Recusado: '.$answer);

            return;
        }

        $this->serverDown = true;
        $this->finish($delivery, MailingDeliveryStatus::Unknown, 'O servidor deu uma resposta que não confirma o envio.');
    }

    /**
     * The list was frozen at the confirmation, maybe hours ago. Checks what changed since.
     */
    private function reasonToSkip(MailingDelivery $delivery): ?string
    {
        if (blank($delivery->email)) {
            return 'Conta encerrada.';
        }

        $isBuyer = $delivery->origin === MailingOrigin::Buyer;

        if (! ($delivery->mailing->is_essential && $isBuyer) && MailingOptout::has($delivery->email)) {
            return 'A pessoa pediu para não receber novidades.';
        }

        if ($delivery->origin === MailingOrigin::Trial) {
            return null;
        }

        if (! MailingAudience::canReceive($delivery->user) || Str::lower($delivery->user->email) !== $delivery->email) {
            return 'A conta foi encerrada, desativada ou trocou de e-mail.';
        }

        $productIds = $delivery->mailing->products->modelKeys();

        if ($productIds !== [] && ! $delivery->user->purchases()->paid()->whereIn('product_id', $productIds)->exists()) {
            return 'A compra foi estornada ou cancelada.';
        }

        return null;
    }

    private function finish(MailingDelivery $delivery, MailingDeliveryStatus $status, ?string $detail = null): void
    {
        $delivery->fill(['status' => $status, 'detail' => $detail, 'finished_at' => now()])->save();
    }

    /**
     * Deliveries of a process that was killed halfway. Nobody knows if they went out.
     */
    private function closeInterrupted(): void
    {
        $stale = MailingDelivery::query()
            ->where('status', MailingDeliveryStatus::Sending)
            ->where('attempted_at', '<', now()->subMinutes(self::STALE_MINUTES));

        $mailings = Mailing::query()->whereKey((clone $stale)->distinct()->pluck('mailing_id'))->get();

        $stale->update([
            'status' => MailingDeliveryStatus::Unknown,
            'detail' => 'O envio foi interrompido. Pode ter chegado ou não.',
            'finished_at' => now(),
        ]);

        $mailings->each->completeIfDone();
    }
}
