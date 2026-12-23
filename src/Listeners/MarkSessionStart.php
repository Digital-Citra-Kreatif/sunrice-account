<?php

declare(strict_types=1);

namespace Sunrice\Account\Listeners;

use Illuminate\Auth\Events\Login;
use Sunrice\Account\Auth\SignInTime;
use Sunrice\Account\Auth\SiteGuard;

/**
 * Notes when the site's guard signed in (a form, or "Keep me signed in"
 * bringing someone back), as the admin's sign-in does for its own: "Sign out
 * everywhere" ends the sessions that signed in before it (sunrice.account.auth
 * checks).
 */
final class MarkSessionStart
{
    public function __construct(private SignInTime $signIn) {}

    public function handle(Login $event): void
    {
        if ($event->guard === SiteGuard::name()) {
            $this->signIn->start();
        }
    }
}
