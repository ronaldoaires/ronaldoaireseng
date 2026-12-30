<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\MailingDelivery;
use App\Models\MailingOptout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Leaves the news list from the link in the e-mail, without signing in.
 */
class MailingUnsubscribeController extends Controller
{
    /**
     * Only shows the button: mail scanners open every link, so opening the
     * page must not unsubscribe anyone.
     */
    public function show(string $token): View
    {
        $delivery = $this->deliveryOrFail($token);

        return view('site.mailings.unsubscribe', [
            'token' => $token,
            'email' => self::mask($delivery->email),
            'optedOut' => MailingOptout::has($delivery->email),
        ]);
    }

    /**
     * Called by the page and, without a session, by the "unsubscribe" button of Gmail and Outlook.
     */
    public function store(Request $request, string $token): RedirectResponse|Response
    {
        MailingOptout::add($this->deliveryOrFail($token)->email);

        return $request->input('List-Unsubscribe') === 'One-Click'
            ? response()->noContent()
            : redirect()->route('mailings.unsubscribe', ['token' => $token]);
    }

    public function destroy(string $token): RedirectResponse
    {
        MailingOptout::remove($this->deliveryOrFail($token)->email);

        return redirect()->route('mailings.unsubscribe', ['token' => $token]);
    }

    private function deliveryOrFail(string $token): MailingDelivery
    {
        return MailingDelivery::query()->where('token', $token)->whereNotNull('email')->firstOrFail();
    }

    /**
     * The link may be forwarded: shows enough for the owner to recognize the address.
     */
    private static function mask(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 2).'***@'.$domain;
    }
}
