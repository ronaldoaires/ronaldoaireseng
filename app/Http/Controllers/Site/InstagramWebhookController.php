<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\CommentInboxService;
use App\Services\InstagramAutomationService;
use App\Services\InstagramService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Receives Instagram webhooks from Meta. Only the "comments" field is used,
 * to run the comment-to-DM automations and to feed the comment inbox.
 */
class InstagramWebhookController extends Controller
{
    /**
     * Handshake Meta does once, when the callback URL is saved in the dashboard.
     */
    public function verify(Request $request): Response
    {
        $verifyToken = (string) config('services.instagram.webhook_verify_token');

        // PHP turns the dots of "hub.mode" into underscores in query strings.
        $isValid = $request->query('hub_mode') === 'subscribe'
            && $verifyToken !== ''
            && hash_equals($verifyToken, (string) $request->query('hub_verify_token'));

        abort_unless($isValid, 403);

        return response((string) $request->query('hub_challenge'));
    }

    public function handle(Request $request, InstagramService $instagram, InstagramAutomationService $automations, CommentInboxService $inbox): Response
    {
        abort_unless($instagram->hasValidSignature($request), 401);

        $comments = collect($request->input('entry', []))
            ->flatMap(fn ($entry) => is_array($entry) ? ($entry['changes'] ?? []) : [])
            ->filter(fn ($change) => is_array($change) && ($change['field'] ?? null) === 'comments' && is_array($change['value'] ?? null))
            ->pluck('value')
            ->values();

        // Meta wants a quick 200, so the API calls run after the response is sent.
        if ($comments->isNotEmpty()) {
            defer(function () use ($comments, $automations, $inbox) {
                foreach ($comments as $comment) {
                    $automations->handleComment($comment);

                    // Runs second so it already knows whether an automation answered; never in the way of one.
                    rescue(fn () => $inbox->recordInstagramComment($comment));
                }
            });
        }

        return response('ok');
    }
}
