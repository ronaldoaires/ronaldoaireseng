<?php

namespace App\Services\Mailing;

use App\Enums\MailingDeliveryStatus;
use App\Models\Mailing;
use App\Models\MailingDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a mailing (freezes the list of people) and controls it afterwards.
 * Nothing is sent here: see MailingSender.
 */
class MailingDispatcher
{
    /**
     * Identifies exactly what was reviewed: the message and the people. If any
     * of them changes before the confirmation, the review has to be redone.
     */
    public function fingerprint(Mailing $mailing, MailingAudience $audience): string
    {
        $emails = array_column($audience->recipients(), 'email');
        sort($emails);

        return hash('sha256', serialize([
            $mailing->only(['subject', 'body', 'button_label', 'button_url', 'is_essential', 'include_trials']),
            $mailing->products()->orderBy('products.id')->pluck('products.id')->all(),
            $emails,
        ]));
    }

    /**
     * @throws ValidationException when the mailing changed since the review or has nobody to go to
     */
    public function confirm(Mailing $mailing, string $fingerprint): void
    {
        DB::transaction(function () use ($mailing, $fingerprint) {
            $locked = Mailing::query()->lockForUpdate()->findOrFail($mailing->id);

            // Double click: the first one already did it.
            if (! $locked->isDraft()) {
                return;
            }

            $audience = MailingAudience::for($locked);

            if ($audience->count() === 0) {
                throw ValidationException::withMessages(['audience' => 'Ninguém receberia este aviso. Confira os produtos escolhidos.']);
            }

            if (! hash_equals($this->fingerprint($locked, $audience), $fingerprint)) {
                throw ValidationException::withMessages(['audience' => 'O aviso ou a lista de pessoas mudou depois da revisão. Revise de novo antes de enviar.']);
            }

            $now = now();

            foreach (array_chunk($audience->recipients(), 200) as $chunk) {
                MailingDelivery::query()->insert(array_map(fn (array $recipient) => [
                    ...$recipient,
                    'origin' => $recipient['origin']->value,
                    'mailing_id' => $locked->id,
                    'token' => Str::random(40),
                    'status' => MailingDeliveryStatus::Pending->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }

            $locked->forceFill(['dispatched_at' => $now])->save();
        });

        $mailing->refresh();
    }

    public function pause(Mailing $mailing): void
    {
        Mailing::query()->whereKey($mailing->id)->sending()->update(['paused_at' => now()]);
        $mailing->refresh();
    }

    public function resume(Mailing $mailing): void
    {
        Mailing::query()->whereKey($mailing->id)->whereNull('completed_at')->update(['paused_at' => null, 'last_error' => null]);
        $mailing->refresh();
    }

    /**
     * Puts refused deliveries back in the queue. Returns how many.
     */
    public function retryFailed(Mailing $mailing): int
    {
        return $this->requeue($mailing, fn ($query) => $query->where('status', MailingDeliveryStatus::Failed));
    }

    /**
     * Sends again to one person, also when it is not known whether the first one arrived.
     */
    public function retry(MailingDelivery $delivery): void
    {
        $this->requeue($delivery->mailing, fn ($query) => $query
            ->whereKey($delivery->id)
            ->whereIn('status', [MailingDeliveryStatus::Failed, MailingDeliveryStatus::Unknown]));
    }

    private function requeue(Mailing $mailing, callable $scope): int
    {
        return DB::transaction(function () use ($mailing, $scope) {
            $count = $mailing->deliveries()
                ->whereNotNull('email')
                ->tap($scope)
                ->update([
                    'status' => MailingDeliveryStatus::Pending,
                    'attempts' => 0,
                    'attempted_at' => null,
                    'finished_at' => null,
                    'detail' => null,
                ]);

            if ($count > 0) {
                Mailing::query()->whereKey($mailing->id)->update(['completed_at' => null, 'paused_at' => null, 'last_error' => null]);
            }

            return $count;
        });
    }
}
