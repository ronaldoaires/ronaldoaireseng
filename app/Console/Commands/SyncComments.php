<?php

namespace App\Console\Commands;

use App\Enums\CommentPlatform;
use App\Services\CommentInboxService;
use Illuminate\Console\Command;

class SyncComments extends Command
{
    protected $signature = 'comments:sync';

    protected $description = 'Reads new Instagram and YouTube comments into the admin inbox';

    public function handle(CommentInboxService $inbox): int
    {
        foreach (CommentPlatform::cases() as $platform) {
            $summary = $inbox->sync($platform);

            $this->info("{$platform->getLabel()}: {$summary['updated']} thread(s) updated.");

            foreach ($summary['errors'] as $error) {
                $this->error($error);
            }
        }

        return self::SUCCESS;
    }
}
