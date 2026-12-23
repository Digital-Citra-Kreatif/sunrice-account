<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\Auth;
use Sunrice\Admin\Panel;

/**
 * The site's session guard (`sunrice-account.auth.guard`, default
 * `account`). Accounts and staff are rows of the same user model: staff
 * sign in to the panel's guard, accounts to this one, on the same user
 * provider, so a site sign-in never opens the admin.
 *
 * @api
 */
final class SiteGuard
{
    /** Config key: the guard of the app's own panel. */
    private const PANEL_GUARD = 'sunrice-account.auth.panel_guard';

    public static function name(): string
    {
        $guard = config('sunrice-account.auth.guard');

        return is_string($guard) && $guard !== '' ? $guard : 'account';
    }

    public static function get(): StatefulGuard
    {
        return Auth::guard(self::name());
    }

    /**
     * Whether the site shares the admin's guard (and session). Sign-ins
     * that skip the password (emailed code, Google) then refuse staff, so
     * the admin stays behind its own sign-in.
     */
    public static function sharesPanelGuard(): bool
    {
        return self::name() === self::panelGuard();
    }

    /**
     * The guard of the app's own panel, the staff's (noted by define()):
     * `app(Panel::class)` may be another panel on that panel's pages.
     *
     * @internal
     */
    public static function panelGuard(): string
    {
        $panel = app(Panel::class);
        $guard = config(self::PANEL_GUARD);

        return is_string($guard) ? $guard : $panel->getGuard();
    }

    /**
     * Whether the site refuses to sign this user in itself: staff (who can
     * open the admin) while the site shares the admin's guard, so the
     * admin's own sign-in (two-factor, lockouts) can't be skipped.
     */
    public static function refusesStaff(Authenticatable $user): bool
    {
        return self::sharesPanelGuard() && $user instanceof Authorizable && $user->can(Panel::ACCESS);
    }

    /**
     * Defines the guard, on the user provider of the panel's guard, unless
     * config/auth.php defines it already. Called when the app's own panel is made.
     */
    public static function define(Panel $panel): void
    {
        config([self::PANEL_GUARD => $panel->getGuard()]);
        $name = self::name();
        if (config("auth.guards.{$name}") !== null) {
            return;
        }
        $provider = config('auth.guards.'.$panel->getGuard().'.provider');
        config(["auth.guards.{$name}" => ['driver' => 'session', 'provider' => is_string($provider) ? $provider : 'users']]);
    }
}
