<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Permissions\SelfRegistrationRoles;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Admin\Panel;

/**
 * Gives a new account the default roles (Settings → Accounts), on the
 * panel's guard. Every registration goes through here (the form, an
 * emailed code, Google), so a role with staff access is left out here,
 * whatever the settings say: the account is made without it, and the log
 * and `account:check` tell staff why.
 */
final class AssignDefaultRoles
{
    public function __construct(private AccountSettings $settings, private SelfRegistrationRoles $allowed, private Panel $panel) {}

    public function handle(Authenticatable $user): void
    {
        // The user model needs spatie's HasRoles, as the panel's does (see the README).
        if (! method_exists($user, 'assignRole')) {
            return;
        }
        foreach ($this->settings->roles() as $role) {
            $refusal = $this->allowed->refusal($role);
            if ($refusal !== null) {
                Log::warning("Sunrice Account didn't give a new account the default role \"{$role}\": {$refusal}. Choose another in Settings → Accounts.", ['role' => $role, 'user' => $user->getAuthIdentifier()]);

                continue;
            }
            $user->assignRole(Role::findOrCreate($role, $this->panel->getGuard()));
        }
    }
}
