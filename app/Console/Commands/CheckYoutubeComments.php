<?php

namespace App\Console\Commands;

use App\Services\YoutubeAutomationService;
use Illuminate\Console\Command;

class CheckYoutubeComments extends Command
{
    protected $signature = 'youtube:check-comments';

    protected $description = 'Replies to new YouTube comments that match an active automation';

    public function handle(YoutubeAutomationService $automations): int
    {
        $summary = $automations->checkComments();

        $this->info("Videos: {$summary['videos']}. New comments: {$summary['comments']}. Replied: {$summary['replied']}. Failed: {$summary['failed']}.");

        foreach ($summary['errors'] as $error) {
            $this->error($error);
        }

        return self::SUCCESS;
    }
}
