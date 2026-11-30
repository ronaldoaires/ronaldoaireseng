<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\YoutubeAutomation;
use App\Models\YoutubeAutomationRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Links posted in the YouTube automation replies: counts the click, then redirects.
 * The code is either the short slug of an automation ("/y/sapata", typed by
 * hand from Shorts) or the per-person token of one reply ("/y/Ab3dE5gH7j").
 */
class YoutubeLinkController extends Controller
{
    public function __invoke(Request $request, string $token): RedirectResponse
    {
        $automation = YoutubeAutomation::query()->where('link_slug', strtolower($token))->first();

        if ($automation !== null) {
            return $this->redirectFromShortLink($request, $automation);
        }

        $run = YoutubeAutomationRun::query()
            ->with('automation')
            ->where('link_token', $token)
            ->first();

        abort_if($run === null || blank($run->automation?->link_url), 404);

        // Only the first click of each reply counts, so refreshes do not inflate the number.
        if ($run->clicked_at === null) {
            $run->update(['clicked_at' => now()]);
            $run->automation->increment('click_count');
        }

        return redirect()->away($run->automation->link_url);
    }

    private function redirectFromShortLink(Request $request, YoutubeAutomation $automation): RedirectResponse
    {
        abort_if(blank($automation->link_url), 404);

        // Everyone shares the short link, so a visit counts once per browser session.
        $sessionKey = 'youtube_short_link_clicked.'.$automation->id;

        if (! $request->session()->has($sessionKey)) {
            $request->session()->put($sessionKey, true);
            $automation->increment('click_count');
        }

        return redirect()->away($automation->link_url);
    }
}
