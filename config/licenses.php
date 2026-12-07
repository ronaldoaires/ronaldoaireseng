<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Spreadsheet licenses
    |--------------------------------------------------------------------------
    |
    | Paid spreadsheets get a license key. The workbook calls the license API
    | (LicenseController) to start a free trial, to activate a key on a
    | computer and to check it again from time to time. Every answer is signed
    | with the RSA private key below; the workbook holds only the public key,
    | so nobody can forge an answer from what is inside the file.
    |
    | Create the key pair once with `php artisan licenses:keygen`.
    |
    */

    // Free trial length, counted by the server from the first start on a computer.
    'trial_days' => (int) env('LICENSE_TRIAL_DAYS', 7),

    // Computers one key can be active on at the same time.
    'max_activations' => (int) env('LICENSE_MAX_ACTIVATIONS', 2),

    // A paid copy works offline for this many days after its last check.
    'offline_days' => (int) env('LICENSE_OFFLINE_DAYS', 30),

    // PEM file of the RSA private key, outside the public folder.
    'private_key_path' => env('LICENSE_PRIVATE_KEY_PATH', storage_path('app/private/licenses/private.pem')),

];
