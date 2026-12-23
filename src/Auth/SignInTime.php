<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Sunrice\Admin\Security\AccountGuard;

/**
 * When this session signed in on the site, which "Sign out everywhere" is
 * compared with. Staff and an account may be signed in in one session, on
 * two guards, so each guard has a time of its own: the admin's is
 * AccountGuard::LOGIN_AT, the site's is kept apart from it (unless the
 * site shares the admin's guard: then it is one sign-in, with one time).
 *
 * A session from before the site had its own time has only LOGIN_AT, which
 * may as well be the time staff signed in. It is never taken for the
 * site's: such a session has no known time, so it stands until its account
 * is signed out everywhere, and is over if the account ever was.
 *
 * @internal
 */
final class SignInTime
{
    /** Session key, by guard: as Sunrice Admin keeps the times of guards other than the admin's. */
    private const LOGINS_AT = 'sunrice.logins_at';

    public function __construct(private AccountGuard $accounts) {}

    /** The site's guard signed someone in, just now. */
    public function start(): void
    {
        if (request()->hasSession()) {
            request()->session()->put(self::key(), now()->getTimestamp());
        }
    }

    /** Whether this session may stay signed in on the site as `$user`: not locked, nor signed out everywhere since. */
    public function stands(Request $request, Authenticatable $user): bool
    {
        return $request->hasSession()
            ? $this->accounts->signInStands($user, self::read($request, self::key()))
            : ! $this->accounts->isLocked($user);
    }

    /**
     * Signs `$user` out everywhere. The admin's guard keeps this session
     * when they are signed in to the admin in it, and renews its time: an
     * admin sign-in that was already over goes first, so it isn't renewed.
     */
    public function signOutEverywhere(Model&Authenticatable $user): void
    {
        $admin = Auth::guard(SiteGuard::panelGuard());
        $staff = request()->hasSession() ? $admin->user() : null;
        if ($staff !== null && $staff->getAuthIdentifier() === $user->getAuthIdentifier()
            && ! $this->accounts->signInStands($staff, self::read(request(), AccountGuard::LOGIN_AT))) {
            $admin->logout();
        }
        $this->accounts->signOutEverywhere($user, false);
    }

    private static function key(): string
    {
        return SiteGuard::sharesPanelGuard() ? AccountGuard::LOGIN_AT : self::LOGINS_AT.'.'.SiteGuard::name();
    }

    private static function read(Request $request, string $key): ?int
    {
        $time = $request->session()->get($key);

        return is_numeric($time) ? (int) $time : null;
    }
}
