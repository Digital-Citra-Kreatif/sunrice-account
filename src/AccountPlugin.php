<?php

declare(strict_types=1);

namespace Sunrice\Account;

use Sunrice\Account\Admin\AccountResource;
use Sunrice\Account\Health\AccountHealth;
use Sunrice\Account\Permissions\AccountPermissions;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Account\Support\Cms;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Console\InstallOutput;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Permissions\Permission;

/**
 * Site accounts, added to the panel in the app's panel provider:
 *
 *     $panel->plugin(AccountPlugin::make());
 *
 * On a site with the CMS or plugins built on accounts (commerce), the
 * panel sorts them: the CMS first, then accounts, then the others.
 *
 * Adds Settings → Accounts, the account permissions, the "member" role
 * new accounts get, and the developer docs.
 */
final class AccountPlugin extends BasePlugin
{
    public const ID = 'account';

    /** The role new accounts get by default (Settings → Accounts). It has no admin permissions. */
    public const MEMBER_ROLE = 'member';

    public function id(): string
    {
        return self::ID;
    }

    /** @return list<string> the CMS when the site has it, so it always registers before accounts */
    public function requires(): array
    {
        return Cms::registered() ? [Cms::PLUGIN] : [];
    }

    public function register(Panel $panel): void
    {
        foreach (AccountPermissions::all() as $name => [$label, $group]) {
            $panel->permissions(Permission::make($name, $label, $group));
        }
        // Settings → Accounts, behind account.settings.accounts (hidden while a plugin shows it: Account::settingsShownBy()).
        $panel->settings(AccountSettings::class);
        $panel->privilegedPermissions('account.settings.*', 'account.accounts.delete', 'account.accounts.export');
        // Administration → Accounts, behind account.accounts.view, .update, .delete and .export.
        $panel->resources(AccountResource::class);
        // Created by `sunrice:roles`, without any permission: members never open the admin.
        $panel->defaultRole(self::MEMBER_ROLE, []);
        // `sunrice:install` ends with what accounts still need from the app (AccountHealth).
        $panel->installStep('account.checks', function (InstallOutput $output): void {
            foreach (app(AccountHealth::class)->problems() as $check) {
                $output->warn("Accounts, {$check->label}: {$check->message}");
            }
        });
        $panel->docs('Accounts', dirname(__DIR__).'/docs');
    }
}
