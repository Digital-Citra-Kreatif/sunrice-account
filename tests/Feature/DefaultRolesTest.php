<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Health\AccountHealth;
use Sunrice\Account\Health\Check;
use Sunrice\Account\Permissions\SelfRegistrationRoles;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Resources\Forms\Form;
use Sunrice\Admin\Settings\SettingsFields;
use Workbench\App\Models\User;

/** A role on the panel's guard with these permissions (created when they're new). */
function roleWith(string $name, string ...$permissions): Role
{
    return Role::findOrCreate($name, 'web')->givePermissionTo(array_map(fn (string $permission) => Permission::findOrCreate($permission, 'web'), $permissions));
}

function refusal(string $role): ?string
{
    return app(SelfRegistrationRoles::class)->refusal($role);
}

function rolesCheck(): Check
{
    app()->forgetScopedInstances();

    return collect(app(AccountHealth::class)->checks())->firstOrFail(fn (Check $check): bool => $check->key === 'roles');
}

/** Settings → Accounts, saved with its required fields and these. */
function saveAccountsPage(array $values): mixed
{
    $boss = User::query()->where('email', 'boss@example.com')->first() ?? siteUser(['email' => 'boss@example.com']);

    return test()->actingAs($boss->assignRole(Role::findOrCreate('super-admin', 'web')), 'web')
        ->put('/admin/settings/accounts', ['phone' => 'optional', 'codeMinutes' => 10, 'announcementPosition' => 'above', ...$values]);
}

dataset('ways', ['form', 'code', 'google']);

it('never gives a self-registered account staff access, whichever way it registers', function (string $way, array $defaults, array $given) {
    Log::spy();
    roleWith('member', Panel::ACCESS);
    roleWith('club', 'club.lounge.enter');
    roleWith('drafts', 'cms.entries.view-drafts');
    Role::findOrCreate('super-admin', 'web');
    accountSettings(['defaultRoles' => $defaults]);

    $user = registerThrough($way);

    expect($user->getRoleNames()->all())->toBe($given)
        ->and($user->can(Panel::ACCESS))->toBeFalse();
    foreach (array_diff($defaults, $given) as $refused) {
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => str_contains($message, "\"{$refused}\"") && $context === ['role' => $refused, 'user' => $user->id])->once();
    }
    if ($defaults === $given) {
        Log::shouldNotHaveReceived('warning');
    }
    $this->actingAs($user, 'web')->get('/admin')->assertForbidden();
})->with('ways')->with([
    'a safe role' => [['club'], ['club']],
    'a role that opens the admin' => [['member'], []],
    'a role with a plugin\'s permission' => [['drafts'], []],
    'the super admin role' => [['super-admin'], []],
    'safe and unsafe roles' => [['member', 'club', 'super-admin'], ['club']],
]);

it('says nothing about the refused role to the visitor', function () {
    roleWith('member', Panel::ACCESS);

    $this->followingRedirects()->post('/account/register', ['name' => 'New', 'email' => 'new@example.com', 'password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9'])
        ->assertOk()->assertDontSee('sunrice.access')->assertDontSee('default role')->assertDontSee('staff permissions');
});

it('follows the configured super admin role, whatever its name', function () {
    config(['sunrice-admin.super_admin_role' => 'owner']);
    Role::findOrCreate('super-admin', 'web');

    // Missing yet or not: it is never created or given by a registration.
    expect(refusal('owner'))->not->toBeNull()->and(refusal('super-admin'))->toBeNull();
    Role::findOrCreate('owner', 'web');
    expect(refusal('owner'))->not->toBeNull();
});

it('counts the panel\'s, the plugins\' and privileged permissions as staff\'s, never the app\'s own', function (string $permission, bool $safe) {
    (fn () => $this->privilegedPermissions[] = 'payouts.*')->call(app(Panel::class));
    roleWith('some-role', $permission);

    expect(refusal('some-role') === null)->toBe($safe);
})->with([
    [Panel::ACCESS, false],
    ['sunrice.users.view', false],
    ['cms.entries.view-drafts', false],
    ['account.accounts.view', false],
    ['payouts.manage', false],
    ['club.lounge.enter', true],
    ['sunrices.taste', true],
]);

it('looks at the panel\'s guard only', function () {
    config(['auth.guards.api' => ['driver' => 'session', 'provider' => 'users']]);
    Role::findOrCreate('member', 'api')->givePermissionTo(Permission::findOrCreate(Panel::ACCESS, 'api'));
    expect(refusal('member'))->toBeNull();

    $user = registerThrough('form');
    expect($user->roles()->sole()->guard_name)->toBe('web')->and($user->can(Panel::ACCESS))->toBeFalse();
});

it('reads the role\'s permissions from the database, not from the permission cache', function () {
    $role = roleWith('member', 'club.lounge.enter');
    $access = Permission::findOrCreate(Panel::ACCESS, 'web');
    siteUser()->assignRole($role)->can('club.lounge.enter'); // fills the cache
    // Behind the cache's back, as another process or a seeder would.
    DB::table('role_has_permissions')->insert(['role_id' => $role->id, 'permission_id' => $access->id]);

    expect(refusal('member'))->toContain(Panel::ACCESS);
});

it('follows wildcard permissions while the app has them on', function (string $pattern) {
    roleWith('member', $pattern);
    expect(refusal('member'))->toBeNull(); // off: it is only a name

    config(['permission.enable_wildcard_permission' => true]);
    expect(refusal('member'))->toContain(Panel::ACCESS)
        ->and(registerThrough('form')->can(Panel::ACCESS))->toBeFalse();
})->with(['*', '*.access', 'club,sunrice.access']);

it('leaves the app\'s own wildcards alone', function () {
    config(['permission.enable_wildcard_permission' => true]);
    roleWith('member', 'club.*');

    expect(refusal('member'))->toBeNull();
});

it('creates a role that doesn\'t exist yet, unless the panel declares it with staff permissions', function () {
    expect(registerThrough('form')->getRoleNames()->all())->toBe(['member']);

    (fn () => $this->defaultRoles['partner'] = ['sunrice.*', '!sunrice.users.*'])->call(app(Panel::class));
    (fn () => $this->defaultRoles['reader'] = ['*', '!*'])->call(app(Panel::class));
    accountSettings(['defaultRoles' => ['partner', 'reader']]);
    User::query()->delete();

    expect(registerThrough('form')->getRoleNames()->all())->toBe(['reader'])
        ->and(Role::query()->where('name', 'partner')->exists())->toBeFalse();
});

it('reports an unsafe default role as an error, with the accounts that already have it', function () {
    $role = roleWith('member');
    $registered = registerThrough('form');
    siteUser()->assignRole($role); // made in the admin: never registered
    expect(rolesCheck()->status)->toBe(Check::OK);

    $role->givePermissionTo(Permission::findOrCreate(Panel::ACCESS, 'web'));

    expect(rolesCheck()->status)->toBe(Check::ERROR)
        ->and(rolesCheck()->message)->toContain('"member"')->toContain(Panel::ACCESS)->toContain('1 registered account has it already');
    $this->artisan('account:check')->assertFailed();
    // Only reported: nobody loses a role.
    expect($registered->fresh()->hasRole('member'))->toBeTrue();
});

it('offers and accepts only safe roles in Settings → Accounts', function () {
    roleWith('member', Panel::ACCESS);
    roleWith('club', 'club.lounge.enter');
    accountSettings(['defaultRoles' => []]);

    saveAccountsPage(['defaultRoles' => ['member']])->assertSessionHasErrors('defaultRoles');
    expect(session('errors')->first('defaultRoles'))->toContain('"Member"')->toContain('staff permissions');
    saveAccountsPage(['defaultRoles' => ['super-admin']])->assertSessionHasErrors('defaultRoles');
    saveAccountsPage(['defaultRoles' => ['club']])->assertSessionHasNoErrors();
    expect(Account::settings()->roles())->toBe(['club']);

    $this->get('/admin/settings/accounts')->assertInertia(fn ($page) => $page
        ->where('form.0.fields', fn ($fields): bool => collect($fields)->firstWhere('name', 'defaultRoles')['options'] == [['value' => 'club', 'label' => 'Club', 'group' => null]]));
});

it('saves the other settings while an unsafe role is saved, which it explains and lets go of', function () {
    roleWith('member', Panel::ACCESS);
    roleWith('editor', 'cms.entries.update');
    $form = fn (): array => SettingsFields::make(AccountSettings::class, AccountSettings::form(new Form))->props();
    $labels = array_column(collect($form()['sections'][0]['fields'])->firstWhere('name', 'defaultRoles')['options'], 'label', 'value');

    expect($labels)->toHaveKey('member')->not->toHaveKey('editor')
        ->and($labels['member'])->toStartWith('Member (')->toContain('not given to new accounts');

    // The page as shown, with another setting changed.
    saveAccountsPage([...$form()['values'], 'phone' => 'required'])->assertSessionHasNoErrors();
    expect(Account::settings()->phone)->toBe('required')->and(rolesCheck()->status)->toBe(Check::ERROR);
    saveAccountsPage(['defaultRoles' => ['member', 'editor']])->assertSessionHasErrors('defaultRoles');

    // Unticked, it's gone for good.
    saveAccountsPage(['defaultRoles' => []])->assertSessionHasNoErrors();
    expect(Account::settings()->roles())->toBe([])->and(rolesCheck()->status)->toBe(Check::OK);
    saveAccountsPage(['defaultRoles' => ['member']])->assertSessionHasErrors('defaultRoles');
});

it('saves the settings before the default role exists', function () {
    saveAccountsPage(['defaultRoles' => ['member'], 'phone' => 'required'])->assertSessionHasNoErrors();

    expect(Account::settings()->phone)->toBe('required');
});

it('leaves roles staff give on purpose alone', function () {
    roleWith('editor', Panel::ACCESS);
    $user = siteUser()->assignRole('editor');

    $this->actingAs($user, 'web')->get('/admin')->assertOk();
    expect($user->fresh()->hasRole('editor'))->toBeTrue();
});
