<?php

declare(strict_types=1);

namespace Sunrice\Account\Permissions;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Contracts\Wildcard;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Profiles\Models\Profile;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Users\PermissionRank;

/**
 * Decides whether a role may be given to people who register themselves
 * (Settings → Accounts, "Roles of new accounts"). Refused are the super
 * admin role, and every role with a staff permission: one of the panel's
 * own (`sunrice.…`, opening the admin among them) or of a plugin on it
 * (`cms.…`), or one marked with `$panel->privilegedPermissions()`. Staff
 * permissions other than opening the admin count too: some are checked
 * outside it (the CMS shows drafts on the site to who may view them).
 *
 * The app's own permissions ("club.lounge.enter") are the site's business
 * and pass, unless the app marks them privileged. Roles are looked up on
 * the panel's guard, with their permissions as the database has them now,
 * not as spatie's cache does.
 */
final class SelfRegistrationRoles
{
    public function __construct(private Panel $panel, private PermissionRank $rank) {}

    /** Why new accounts can't get this role, for staff and logs ("it opens the admin (sunrice.access)"); null when they can. */
    public function refusal(string $name): ?string
    {
        $role = $this->find($name) ?? new Role(['name' => $name, 'guard_name' => $this->panel->getGuard()]);
        if ($this->rank->isSuperAdminRole($role)) {
            return 'it is the super admin role';
        }
        $staff = $role->exists ? $this->staffPermissionsOf($role) : $this->declaredFor($name);

        return match (true) {
            $staff === [] => null,
            in_array(Panel::ACCESS, $staff, true) => 'it opens the admin ('.Panel::ACCESS.')',
            default => 'it has staff permissions ('.implode(', ', array_slice($staff, 0, 3)).(count($staff) > 3 ? '…' : '').')',
        };
    }

    /** @return list<string> the existing roles new accounts can get */
    public function safe(): array
    {
        $names = Role::query()->where('guard_name', $this->panel->getGuard())->orderBy('name')->pluck('name')->all();

        return array_values(array_filter($names, fn (mixed $name): bool => is_string($name) && $this->refusal($name) === null));
    }

    /** How many accounts that registered on the site have the role. */
    public function holders(string $name): int
    {
        $role = $this->find($name);

        return $role === null || ! Schema::hasTable('account_profiles') ? 0
            : $role->users()->whereIn($role->users()->getRelated()->getQualifiedKeyName(), Profile::query()->select('user_id'))->count();
    }

    private function find(string $name): ?Role
    {
        try {
            $role = Role::findByName($name, $this->panel->getGuard());
        } catch (RoleDoesNotExist) {
            return null;
        }

        return $role instanceof Role ? $role : null;
    }

    /** @return list<string> */
    private function staffPermissionsOf(Role $role): array
    {
        $staff = [];
        foreach ($role->permissions()->pluck('name')->all() as $name) {
            if (is_string($name) && $this->isStaffs($name)) {
                $staff[] = $name;
            }
        }
        // With wildcard permissions on, "*" gives staff permissions without naming them.
        $wildcards = $role->getWildcardClass() === '' ? null : app($role->getWildcardClass(), ['record' => $role]);
        if ($wildcards instanceof Wildcard) {
            $index = $wildcards->getIndex();
            $implied = array_filter($this->registered(), fn (string $name): bool => $wildcards->implies($name, $role->guard_name, $index));
            $staff = [...$staff, ...$implied];
        }

        return array_values(array_unique($staff));
    }

    /**
     * What `sunrice:roles` will give a role that isn't there yet
     * (`$panel->defaultRole()`): created by a registration, it would become
     * a staff role under the accounts that have it.
     *
     * @return list<string>
     */
    private function declaredFor(string $role): array
    {
        $patterns = $this->panel->getDefaultRoles()[$role] ?? [];
        $except = array_map(fn (string $pattern): string => substr($pattern, 1), array_filter($patterns, fn (string $pattern): bool => str_starts_with($pattern, '!')));

        return array_values(array_filter($this->registered(), fn (string $name): bool => Str::is($patterns, $name) && ! Str::is($except, $name)));
    }

    /** @return list<string> the staff permissions the panel and its plugins register */
    private function registered(): array
    {
        return array_values(array_filter(array_keys($this->panel->getPermissions()), $this->isStaffs(...)));
    }

    /** A plugin's permissions start with its id and the panel's with "sunrice": no other permission may (Panel::permissions()). */
    private function isStaffs(string $permission): bool
    {
        $owner = Str::before($permission, '.');

        return $owner === Panel::CORE || $this->panel->hasPlugin($owner) || $this->panel->isPrivilegedPermission($permission);
    }
}
