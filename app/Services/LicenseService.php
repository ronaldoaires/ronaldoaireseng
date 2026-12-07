<?php

namespace App\Services;

use App\Enums\ProductType;
use App\Models\LicenseActivation;
use App\Models\LicenseTrial;
use App\Models\Product;
use App\Models\Purchase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Licenses of the paid spreadsheets: free trials, key activations per
 * computer and the signed answers the workbook trusts.
 *
 * The workbook sends a machine code (SHA-256 of hardware ids, so it survives
 * a Windows reinstall) and gets back a signed payload. It keeps that payload
 * and works offline until valid_until, then asks again. Everything that
 * matters (trial end, seats, refunds) is decided here, on the server clock.
 */
class LicenseService
{
    public const STATUS_TRIAL = 'trial';

    public const STATUS_TRIAL_EXPIRED = 'trial_expired';

    public const STATUS_NO_TRIAL = 'no_trial';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_RELEASED = 'released';

    public const STATUS_LIMIT_REACHED = 'limit_reached';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_INVALID_KEY = 'invalid_key';

    /** Characters of a key: no 0/O, 1/I/L, so it can be read aloud or typed from paper. */
    private const KEY_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const KEY_GROUPS = 4;

    private const KEY_GROUP_LENGTH = 4;

    /** A trial copy asks again after this many hours, so its end follows the server clock. */
    private const TRIAL_OFFLINE_HOURS = 24;

    /**
     * New random key, e.g. "K7Q2-MX9F-4TRA-PH3D".
     */
    public static function newKey(): string
    {
        do {
            $groups = [];

            for ($group = 0; $group < self::KEY_GROUPS; $group++) {
                $chars = '';

                for ($i = 0; $i < self::KEY_GROUP_LENGTH; $i++) {
                    $chars .= self::KEY_ALPHABET[random_int(0, strlen(self::KEY_ALPHABET) - 1)];
                }

                $groups[] = $chars;
            }

            $key = implode('-', $groups);
        } while (Purchase::query()->where('license_key', $key)->exists());

        return $key;
    }

    /**
     * Key as stored, whatever the buyer typed: lower case, spaces, missing dashes.
     * Null when it cannot be a key at all.
     */
    public static function normalizeKey(string $typed): ?string
    {
        $chars = preg_replace('/[^A-Z0-9]/', '', strtoupper($typed));
        $length = self::KEY_GROUPS * self::KEY_GROUP_LENGTH;

        if (strlen($chars) !== $length || strspn($chars, self::KEY_ALPHABET) !== $length) {
            return null;
        }

        return implode('-', str_split($chars, self::KEY_GROUP_LENGTH));
    }

    /**
     * Starts the free trial on this computer, or returns the one it already had:
     * a new e-mail or a new download never gives more days.
     *
     * @param  array{machine: string, machine_name?: ?string, app_version?: ?string, nonce?: ?string, terms?: ?string}  $client
     * @return array<string, mixed>
     */
    public function startTrial(Product $product, string $email, array $client): array
    {
        $now = now();

        $trial = LicenseTrial::query()->firstOrCreate(
            ['product_id' => $product->id, 'machine_hash' => $client['machine']],
            [
                'email' => $email,
                'machine_name' => $client['machine_name'] ?? null,
                'app_version' => $client['app_version'] ?? null,
                'terms_version' => $client['terms'] ?? null,
                'terms_accepted_at' => isset($client['terms']) ? $now : null,
                'started_at' => $now,
                'expires_at' => $now->copy()->addDays((int) config('licenses.trial_days')),
                'last_seen_at' => $now,
            ],
        );

        return $this->trialAnswer($product, $trial, $client);
    }

    /**
     * Activates a key on this computer. The same computer activating again
     * keeps its seat (or takes back the one it released).
     *
     * @param  array{machine: string, machine_name?: ?string, app_version?: ?string, nonce?: ?string, terms?: ?string}  $client
     * @return array<string, mixed>
     */
    public function activate(Product $product, string $typedKey, array $client): array
    {
        $purchase = $this->purchaseForKey($product, $typedKey);

        if (! $purchase) {
            return $this->answer($product, self::STATUS_INVALID_KEY, $client, [
                'message' => 'Chave não encontrada. Confira se digitou igual à chave da página do pedido.',
            ]);
        }

        if (! $purchase->isPaid()) {
            return $this->revokedAnswer($product, $client);
        }

        return DB::transaction(function () use ($product, $purchase, $client) {
            // One activation at a time per key, so two computers cannot take the last seat together.
            Purchase::query()->whereKey($purchase->id)->lockForUpdate()->first();

            $activation = $purchase->licenseActivations()->where('machine_hash', $client['machine'])->first();
            $seatsTaken = $purchase->licenseActivations()->active()->count();
            $maxSeats = (int) config('licenses.max_activations');

            if (! $activation?->isActive() && $seatsTaken >= $maxSeats) {
                return $this->answer($product, self::STATUS_LIMIT_REACHED, $client, [
                    'message' => "Esta chave já está ativa em {$maxSeats} computadores. Libere um deles em Minha conta, no site, e tente de novo.",
                    'max_activations' => $maxSeats,
                ]);
            }

            $now = now();
            $activation ??= $purchase->licenseActivations()->make([
                'machine_hash' => $client['machine'],
                'activated_at' => $now,
            ]);

            $activation->fill([
                'machine_name' => $client['machine_name'] ?? $activation->machine_name,
                'app_version' => $client['app_version'] ?? $activation->app_version,
                'terms_version' => $client['terms'] ?? $activation->terms_version,
                'terms_accepted_at' => isset($client['terms']) ? $now : $activation->terms_accepted_at,
                'last_seen_at' => $now,
                'released_at' => null,
            ])->save();

            return $this->activeAnswer($product, $purchase, $client);
        });
    }

    /**
     * Periodic check from the workbook: with a key it confirms the license,
     * without one it reports the trial of this computer.
     *
     * @param  array{machine: string, machine_name?: ?string, app_version?: ?string, nonce?: ?string, terms?: ?string}  $client
     * @return array<string, mixed>
     */
    public function check(Product $product, ?string $typedKey, array $client): array
    {
        if (blank($typedKey)) {
            $trial = LicenseTrial::query()
                ->where('product_id', $product->id)
                ->where('machine_hash', $client['machine'])
                ->first();

            if (! $trial) {
                return $this->answer($product, self::STATUS_NO_TRIAL, $client, [
                    'message' => 'Comece o teste grátis ou ative a sua chave.',
                ]);
            }

            $trial->update(['last_seen_at' => now(), 'app_version' => $client['app_version'] ?? $trial->app_version]);

            return $this->trialAnswer($product, $trial, $client);
        }

        $purchase = $this->purchaseForKey($product, $typedKey);

        if (! $purchase) {
            return $this->answer($product, self::STATUS_INVALID_KEY, $client, [
                'message' => 'Chave não encontrada.',
            ]);
        }

        if (! $purchase->isPaid()) {
            return $this->revokedAnswer($product, $client);
        }

        $activation = $purchase->licenseActivations()->where('machine_hash', $client['machine'])->first();

        if (! $activation?->isActive()) {
            return $this->answer($product, self::STATUS_RELEASED, $client, [
                'message' => 'Este computador foi liberado da sua chave. Ative de novo para continuar usando.',
            ]);
        }

        $activation->update([
            'last_seen_at' => now(),
            'app_version' => $client['app_version'] ?? $activation->app_version,
        ]);

        return $this->activeAnswer($product, $purchase, $client);
    }

    /**
     * Frees the seat of a computer (the buyer changed or formatted it).
     */
    public function release(LicenseActivation $activation): void
    {
        if ($activation->isActive()) {
            $activation->update(['released_at' => now()]);
        }
    }

    /**
     * Signs an answer for the workbook. The payload goes as base64 of the exact
     * JSON bytes that were signed, so nothing has to be re-encoded to check it.
     *
     * @param  array<string, mixed>  $answer
     * @return array{payload: string, signature: string}
     */
    public function sign(array $answer): array
    {
        $json = json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $path = (string) config('licenses.private_key_path');
        $privateKey = is_file($path) ? openssl_pkey_get_private((string) file_get_contents($path)) : false;

        if ($privateKey === false) {
            throw new RuntimeException('License private key not found. Run php artisan licenses:keygen.');
        }

        if (! openssl_sign($json, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the license answer.');
        }

        return [
            'payload' => base64_encode($json),
            'signature' => base64_encode($signature),
        ];
    }

    /**
     * RSA private key in PEM. PHP on Windows often has no openssl.cnf where
     * OpenSSL looks for it, and then key creation fails; in that case a
     * minimal config file is written to the temp folder and used instead.
     */
    public static function createPrivateKey(): ?string
    {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];

        $key = openssl_pkey_new($options);

        if ($key !== false && openssl_pkey_export($key, $pem)) {
            return $pem;
        }

        $config = tempnam(sys_get_temp_dir(), 'openssl-');
        file_put_contents($config, "[ req ]\ndistinguished_name = req_distinguished_name\n[ req_distinguished_name ]\n");

        try {
            $options['config'] = $config;
            $key = openssl_pkey_new($options);

            return $key !== false && openssl_pkey_export($key, $pem, null, ['config' => $config]) ? $pem : null;
        } finally {
            @unlink($config);
        }
    }

    /**
     * Spreadsheet sold on the site, also after it left the store
     * (a buyer keeps using what they paid for).
     */
    public static function findProduct(string $slug): ?Product
    {
        return Product::withTrashed()
            ->where('slug', $slug)
            ->where('type', ProductType::Spreadsheet)
            ->first();
    }

    private function purchaseForKey(Product $product, string $typedKey): ?Purchase
    {
        $key = self::normalizeKey($typedKey);

        if ($key === null) {
            return null;
        }

        return Purchase::query()
            ->with('user:id,name')
            ->where('license_key', $key)
            ->where('product_id', $product->id)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $client
     * @return array<string, mixed>
     */
    private function trialAnswer(Product $product, LicenseTrial $trial, array $client): array
    {
        if (! $trial->isRunning()) {
            return $this->answer($product, self::STATUS_TRIAL_EXPIRED, $client, [
                'message' => 'O teste grátis terminou. Os exemplos continuam abertos; para calcular suas vigas, compre a licença.',
                'email' => $trial->email,
                'expires_at' => $trial->expires_at->toIso8601String(),
            ]);
        }

        $now = now();
        $daysLeft = (int) ceil($now->diffInHours($trial->expires_at) / 24);

        return $this->answer($product, self::STATUS_TRIAL, $client, [
            'message' => $daysLeft === 1 ? 'Teste grátis: último dia.' : "Teste grátis: faltam {$daysLeft} dias.",
            'email' => $trial->email,
            'expires_at' => $trial->expires_at->toIso8601String(),
            'days_left' => $daysLeft,
            'valid_until' => $trial->expires_at->copy()->min($now->copy()->addHours(self::TRIAL_OFFLINE_HOURS))->toIso8601String(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $client
     * @return array<string, mixed>
     */
    private function activeAnswer(Product $product, Purchase $purchase, array $client): array
    {
        return $this->answer($product, self::STATUS_ACTIVE, $client, [
            'message' => 'Licença ativa.',
            'licensed_to' => $purchase->licensed_name ?: $purchase->user?->name,
            'valid_until' => now()->addDays((int) config('licenses.offline_days'))->toIso8601String(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $client
     * @return array<string, mixed>
     */
    private function revokedAnswer(Product $product, array $client): array
    {
        return $this->answer($product, self::STATUS_REVOKED, $client, [
            'message' => 'Esta licença foi cancelada (compra estornada ou não concluída). Em caso de dúvida, fale com o suporte.',
        ]);
    }

    /**
     * Common fields of every answer. The machine and the nonce tie it to this
     * computer and this request, so a saved answer cannot be replayed elsewhere.
     *
     * @param  array<string, mixed>  $client
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function answer(Product $product, string $status, array $client, array $extra): array
    {
        return [
            'status' => $status,
            'product' => $product->slug,
            'machine' => $client['machine'],
            'nonce' => $client['nonce'] ?? null,
            'issued_at' => now()->toIso8601String(),
            'licensed_to' => null,
            'valid_until' => null,
            ...$extra,
        ];
    }
}
