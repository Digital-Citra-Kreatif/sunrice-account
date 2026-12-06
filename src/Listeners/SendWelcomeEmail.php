<?php

declare(strict_types=1);

namespace Sunrice\Account\Listeners;

use Illuminate\Support\Facades\Notification;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Events\Registered;
use Sunrice\Account\Events\Verified;
use Sunrice\Account\Notifications\WelcomeNotification;
use Sunrice\Account\Settings\AccountSettings;

/**
 * The welcome email, once a new account is ready: when its email is
 * verified (by its link, a sign-in code, Google), or at registration
 * while emails aren't verified.
 *
 * @internal
 */
final class SendWelcomeEmail
{
    // Octane: the event dispatcher builds listeners in the worker's long-lived container, so the settings (read
    // per request) are looked up when the listener runs, never kept.
    private function settings(): AccountSettings
    {
        return app(AccountSettings::class);
    }

    public function handle(Registered|Verified $event): void
    {
        if ($event instanceof Registered && ($this->settings()->verifyEmail || Verification::verified($event->user))) {
            return;
        }
        Notification::send($event->user, new WelcomeNotification($event->locale));
    }
}
