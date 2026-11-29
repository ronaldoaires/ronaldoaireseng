<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use App\Notifications\AccessLinkNotification;
use App\Services\LoginLogService;
use App\Support\BotTrap;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Password-less access for buyers: a signed link e-mailed to them. Owning
 * the inbox is the proof, the same one a password reset relies on.
 */
class AccessLinkController extends Controller
{
    public const VALID_DAYS = 3;

    /**
     * Signed sign-in link for a customer account.
     */
    public static function linkFor(User $user): string
    {
        return URL::temporarySignedRoute(
            'access.login',
            now()->addDays(self::VALID_DAYS),
            // The hash ties the link to the current e-mail: changing it voids old links.
            ['user' => $user->id, 'hash' => sha1((string) $user->email)],
        );
    }

    /**
     * Sends the link when the account may use it, naming the product when there is one.
     * One e-mail per address every two minutes, on top of the route throttle.
     */
    public static function send(User $user, ?Product $product = null): void
    {
        if (! self::canUseLink($user)) {
            return;
        }

        RateLimiter::attempt(
            'access-link:'.$user->id,
            1,
            fn () => $user->notify(new AccessLinkNotification($product)),
            120,
        );
    }

    public function create(): View
    {
        return view('site.access.create');
    }

    /**
     * "Já comprei e não recebi o acesso". Always the same answer, so the form
     * cannot be used to find out which e-mails are registered.
     */
    public function store(Request $request): RedirectResponse
    {
        $human = BotTrap::verify($request);

        $email = Str::lower(trim((string) $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ])['email']));

        $user = User::where('email', $email)->first();

        if ($human && $user && $user->purchases()->exists()) {
            self::send($user);
        }

        return redirect()->route('access.create')
            ->with('status', 'Se houver compras com este e-mail, enviamos um link de acesso. Confira também a caixa de spam.');
    }

    /**
     * Opened from the e-mail, usually in a browser without a session.
     */
    public function login(Request $request, User $user, string $hash, LoginLogService $logs): RedirectResponse
    {
        abort_unless(hash_equals(sha1((string) $user->email), $hash) && self::canUseLink($user), 403);

        // Opening the link proves the inbox belongs to this person.
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        Auth::login($user);
        $request->session()->regenerate();
        $logs->record($request, $user, true);

        return redirect()->route('account.library');
    }

    /**
     * Admin accounts always sign in with their password.
     */
    private static function canUseLink(User $user): bool
    {
        return $user->isUser() && $user->is_active && $user->delete_requested_at === null;
    }
}
