<?php

return [

    /*
    |--------------------------------------------------------------------------
    | E-mail notices to customers
    |--------------------------------------------------------------------------
    |
    | Shared hosting limits how many e-mails an account sends per hour, and
    | going over it blocks every e-mail of the site, purchase access included.
    | The scheduler sends one batch per run and stops at the hourly limit.
    | Keep "per_hour" well below the limit of the hosting plan.
    |
    */

    'per_run' => (int) env('MAILING_PER_RUN', 20),

    'per_hour' => (int) env('MAILING_PER_HOUR', 100),

    // Temporary refusals of the mail server are tried again this many times.
    'max_attempts' => 3,

    'retry_minutes' => 15,

];
