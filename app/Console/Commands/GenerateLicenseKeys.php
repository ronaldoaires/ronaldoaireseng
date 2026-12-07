<?php

namespace App\Console\Commands;

use App\Services\LicenseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Creates the RSA key pair that signs the license answers. Run it on the
 * local machine (the shared hosting runs no commands), then upload the
 * private key to the same path on the server with the cPanel file manager.
 * The public key goes into the spreadsheets.
 */
class GenerateLicenseKeys extends Command
{
    protected $signature = 'licenses:keygen
                            {--force : Replace an existing key (every spreadsheet already sold stops trusting the server)}';

    protected $description = 'Creates the key pair that signs the spreadsheet license answers';

    public function handle(): int
    {
        $path = (string) config('licenses.private_key_path');

        if (is_file($path) && ! $this->option('force')) {
            $this->info('A private key already exists. Its public key, for the workbook:');
            $this->printPublicKey((string) file_get_contents($path));

            return self::SUCCESS;
        }

        $pem = LicenseService::createPrivateKey();

        if ($pem === null) {
            $this->error('OpenSSL could not create the key: '.(openssl_error_string() ?: 'unknown error'));

            return self::FAILURE;
        }

        File::ensureDirectoryExists(dirname($path), 0700);
        File::put($path, $pem);
        @chmod($path, 0600);

        $this->info("Private key saved to {$path}.");
        $this->info('Upload it to storage/app/private/licenses/private.pem on the server (cPanel file manager) and keep a backup: without it, no sold copy can be activated.');
        $this->printPublicKey($pem);

        return self::SUCCESS;
    }

    /**
     * Modulus and exponent in base64 (big-endian): the parts the workbook puts in
     * a BCRYPT_RSAPUBLIC_BLOB to check signatures with the Windows crypto API.
     */
    private function printPublicKey(string $privatePem): void
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_private($privatePem));

        $this->newLine();
        $this->line('Modulus:  '.base64_encode($details['rsa']['n']));
        $this->line('Exponent: '.base64_encode($details['rsa']['e']));
        $this->newLine();
        $this->line($details['key']);
    }
}
