<?php

namespace App\Console\Commands;

use App\Services\Mailing\MailingSender;
use Illuminate\Console\Command;

class SendMailings extends Command
{
    protected $signature = 'mailings:send';

    protected $description = 'Sends the next batch of the confirmed e-mail notices';

    public function handle(MailingSender $sender): int
    {
        $this->info("Sent: {$sender->run()}.");

        return self::SUCCESS;
    }
}
