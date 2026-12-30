<?php

namespace App\Services\Mailing;

use App\Enums\MailingOrigin;
use App\Models\LicenseTrial;
use App\Models\Mailing;
use App\Models\MailingOptout;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Who receives a mailing.
 *
 * With products: who has a paid (or granted) purchase of any of them, and
 * optionally who started a free trial. Without products: every active account
 * with a confirmed e-mail. Each address appears once.
 */
class MailingAudience
{
    /** @var array<string, array{email: string, name: ?string, user_id: ?int, origin: MailingOrigin}> */
    private array $recipients = [];

    /** @var array<string, int> */
    private array $optouts;

    /** Addresses left out because the person asked for no news. */
    private array $optedOut = [];

    /** Paid orders of the chosen products without any e-mail to write to. */
    private int $ordersWithoutEmail = 0;

    private function __construct(private readonly Mailing $mailing)
    {
        $this->optouts = MailingOptout::query()->pluck('id', 'email_hash')->all();

        $productIds = $mailing->products()->pluck('products.id')->all();

        if ($productIds === []) {
            $this->addEveryCustomer();

            return;
        }

        $this->addBuyers($productIds);

        if ($mailing->include_trials) {
            $this->addTrials($productIds);
        }
    }

    public static function for(Mailing $mailing): self
    {
        return new self($mailing);
    }

    /**
     * @return array<int, array{email: string, name: ?string, user_id: ?int, origin: MailingOrigin}>
     */
    public function recipients(): array
    {
        return array_values($this->recipients);
    }

    public function count(): int
    {
        return count($this->recipients);
    }

    public function countFrom(MailingOrigin $origin): int
    {
        return count(array_filter($this->recipients, fn (array $recipient) => $recipient['origin'] === $origin));
    }

    public function optedOutCount(): int
    {
        return count($this->optedOut);
    }

    public function ordersWithoutEmail(): int
    {
        return $this->ordersWithoutEmail;
    }

    /**
     * Whether the account can be written to right now.
     */
    public static function canReceive(?User $user): bool
    {
        return $user !== null
            && filled($user->email)
            && $user->is_active
            && $user->delete_requested_at === null;
    }

    /**
     * @param  array<int, int>  $productIds
     */
    private function addBuyers(array $productIds): void
    {
        Purchase::query()
            ->paid()
            ->whereIn('product_id', $productIds)
            ->with('user:id,name,email,is_active,delete_requested_at')
            ->lazyById(500)
            ->each(function (Purchase $purchase) {
                // Guest order paid without an e-mail: only the phone is known.
                if ($purchase->user_id === null) {
                    $this->ordersWithoutEmail++;

                    return;
                }

                if (self::canReceive($purchase->user)) {
                    $this->add($purchase->user->email, $purchase->user->name, $purchase->user->id, MailingOrigin::Buyer);
                }
            });
    }

    /**
     * @param  array<int, int>  $productIds
     */
    private function addTrials(array $productIds): void
    {
        LicenseTrial::query()
            ->whereIn('product_id', $productIds)
            ->lazyById(500)
            ->each(fn (LicenseTrial $trial) => $this->add($trial->email, null, null, MailingOrigin::Trial));
    }

    private function addEveryCustomer(): void
    {
        User::query()
            ->active()
            ->whereNotNull('email')
            ->whereNotNull('email_verified_at')
            ->whereNull('delete_requested_at')
            ->withExists(['purchases as is_buyer' => fn ($query) => $query->paid()])
            ->lazyById(500)
            ->each(fn (User $user) => $this->add(
                $user->email,
                $user->name,
                $user->id,
                $user->is_buyer ? MailingOrigin::Buyer : MailingOrigin::Account,
            ));
    }

    private function add(string $email, ?string $name, ?int $userId, MailingOrigin $origin): void
    {
        $email = Str::lower(trim($email));

        if (isset($this->recipients[$email]) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        // A notice about what the person bought is part of the sale; everything else respects the opt-out.
        $mustReceive = $this->mailing->is_essential && $origin === MailingOrigin::Buyer;

        if (! $mustReceive && isset($this->optouts[MailingOptout::hash($email)])) {
            $this->optedOut[$email] = true;

            return;
        }

        $this->recipients[$email] = [
            'email' => $email,
            'name' => $name,
            'user_id' => $userId,
            'origin' => $origin,
        ];
    }
}
