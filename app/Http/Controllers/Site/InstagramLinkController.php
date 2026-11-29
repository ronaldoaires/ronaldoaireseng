<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\InstagramAutomationRun;
use Illuminate\Http\RedirectResponse;

/**
 * Tracked link sent in the automation DMs: counts the click, then redirects.
 */
class InstagramLinkController extends Controller
{
    public function __invoke(string $token): RedirectResponse
    {
        $run = InstagramAutomationRun::query()
            ->with('automation')
            ->where('link_token', $token)
            ->first();

        abort_if($run === null || blank($run->automation?->link_url), 404);

        // Only the first click of each person counts, so refreshes do not inflate the number.
        if ($run->clicked_at === null) {
            $run->update(['clicked_at' => now()]);
            $run->automation->increment('click_count');
        }

        return redirect()->away($run->automation->link_url);
    }
}
