<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Admin\AccountResource;
use Sunrice\Account\Auth\Actions\SignInWithGoogle;
use Sunrice\Account\Profiles\Actions\AnonymizeAccount;
use Sunrice\Account\Profiles\Models\Profile;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Admin\Actions\Preferences\SetPanelLanguage;
use Workbench\App\Models\User;

/** What the package adds to the staff panel, in the panel's languages. */
function panelReader(): User
{
    $staff = User::query()->create(['name' => 'Rina', 'email' => 'rina@example.com', 'password' => 'secret-pass', 'email_verified_at' => now()]);

    return $staff->assignRole(Role::findOrCreate('super-admin', 'web'));
}

/** @return array<string, string> path => text, of every text staff read in these props */
function panelWords(array $props, string $path = ''): array
{
    $words = [];
    foreach ($props as $key => $value) {
        if (is_array($value)) {
            $words += panelWords($value, "{$path}.{$key}");
        } elseif (is_string($value) && preg_match('/\pL{2}/u', $value) === 1
            && in_array($key, ['label', 'singularLabel', 'title', 'description', 'help', 'placeholder', 'text', 'detail', 'confirm', 'warnWhenChanged', 'value'], true)
            && ! ($key === 'value' && ! array_key_exists('type', $props))) { // an option's stored value
            $words["{$path}.{$key}"] = $value;
        }
    }

    return $words;
}

/** The words of the Accounts list, an account's page and Settings → Accounts for this user, in a language. */
function accountScreens(User $staff, User $account, string $locale): array
{
    app(SetPanelLanguage::class)->handle($staff, $locale);
    session()->flush();
    // What the screens are made of, not the panel around them nor the records on them.
    $screens = [
        '/admin/account/accounts' => ['resource', 'columns', 'filters', 'rowActions', 'bulkActions'],
        "/admin/account/accounts/{$account->id}/edit" => ['sections', 'deleteAction', 'aside'],
        '/admin/settings/accounts' => ['section', 'form'],
    ];
    $words = [];
    foreach ($screens as $url => $parts) {
        test()->actingAs($staff, 'web')->get($url)->assertOk()->assertInertia(function ($page) use (&$words, $url, $parts) {
            $props = $page->toArray()['props'];
            expect($props)->toHaveKeys($parts);
            $words += panelWords(array_intersect_key($props, array_flip($parts)), $url);

            return $page;
        });
    }

    return $words;
}

it('says everything on the account screens in Indonesian', function () {
    [$staff, $account] = [panelReader(), siteUser(['email_verified_at' => null])];
    Profile::forUser($account)->forceFill(['deletion_requested_at' => now(), 'locale' => 'id', 'password_set' => false])->save();
    DB::table(SignInWithGoogle::TABLE)->insert(['user_id' => $account->id, 'provider' => 'google', 'provider_id' => 'g-1', 'created_at' => now(), 'updated_at' => now()]);
    accountSettings(['defaultRoles' => ['super-admin']]);

    $english = accountScreens($staff, $account, 'en');
    $indonesian = accountScreens($staff, $account, 'id');

    expect(array_keys($indonesian))->toBe(array_keys($english))->and(count($english))->toBeGreaterThan(100)
        // The same in both: words Indonesian shares, names, and examples of an address.
        ->and(array_values(array_diff(array_unique(array_intersect_assoc($english, $indonesian)), [
            'Email', 'Google', 'Filter', 'Super admin', 'Bahasa Indonesia', 'English', 'account', '/terms', '/members',
        ])))->toBe([]);
});

it('has Indonesian for what the account screens answer', function () {
    app()->setLocale('id');
    // Every text said by the code itself (messages, errors), and what it writes in the activity log.
    $texts = ['Staff are managed in Users.'];
    foreach ([AccountResource::class, AccountSettings::class, AnonymizeAccount::class] as $class) {
        $code = (string) file_get_contents((string) (new ReflectionClass($class))->getFileName());
        preg_match_all('/(?:say\(|->record\()\'((?:[^\'\\\\]|\\\\.)+)\'/', $code, $found);
        $texts = [...$texts, ...array_map(stripslashes(...), $found[1])];
    }

    expect(count($texts))->toBeGreaterThan(25)
        ->and(array_values(array_filter($texts, fn (string $text): bool => ! Lang::has($text, 'id', false) && ! Lang::has("activity: {$text}", 'id', false))))->toBe([]);
});

it('answers a refused setting in the panel\'s language', function () {
    config(['services.google' => null, 'sunrice-account.google' => ['client_id' => null, 'client_secret' => null]]);
    $staff = panelReader();
    app(SetPanelLanguage::class)->handle($staff, 'id');

    $this->actingAs($staff, 'web')->put('/admin/settings/accounts', [
        'defaultRoles' => ['super-admin'], 'googleLogin' => true, 'path' => 'admin', 'phone' => 'optional', 'codeMinutes' => 10, 'announcementPosition' => 'above',
    ])->assertSessionHasErrors([
        'defaultRoles' => 'Peran "Super admin" tidak bisa diberikan ke akun baru karena punya izin staf. Pilih peran lain.',
        'googleLogin' => 'Minta developer Anda menghubungkan Google dulu.',
        'path' => 'Alamat itu sudah dipakai panel admin atau salah satu bahasa. Pilih alamat lain.',
    ]);
});

it('names roles and languages as people read them', function () {
    config(['sunrice-cms.locale_names' => ['id' => 'Indonesian', 'en' => 'English']]);
    [$staff, $account] = [panelReader(), siteUser()];
    $account->assignRole(Role::findOrCreate('gold-member', 'web'), Role::findOrCreate('VIP Club', 'web'));
    Profile::forUser($account)->forceFill(['locale' => 'id'])->save();
    accountSettings(['staffRegistrationRoles' => ['super-admin']]);
    $names = [['gold-member', 'Gold member'], ['VIP Club', 'VIP Club']];
    $options = fn ($field): array => array_map(fn (array $option): array => [$option['value'], $option['label']], $field['options']);
    $field = fn ($sections, string $name): array => collect($sections)->flatMap(fn (array $section): array => $section['fields'])->firstWhere('name', $name);

    $this->actingAs($staff, 'web')->get('/admin/account/accounts')->assertInertia(fn ($page) => $page
        ->where('rows.data.0.cells', fn ($cells): bool => collect(explode(', ', $cells['roles.name']))->sort()->values()->all() === ['Gold member', 'VIP Club'])
        ->where('filters.0', fn ($filter): bool => $options($filter) === array_reverse($names) || $options($filter) === $names));
    $this->get("/admin/account/accounts/{$account->id}/edit")->assertInertia(fn ($page) => $page
        ->where('sections', fn ($sections): bool => collect($options($field($sections, 'roles')))->sort()->values()->all() === collect($names)->sort()->values()->all())
        ->where('aside.0.blocks.0.rows', fn ($rows): bool => collect($rows)->firstWhere('label', 'Language')['value'] === 'Bahasa Indonesia'));
    $this->get('/admin/settings/accounts')->assertInertia(fn ($page) => $page
        ->where('form', fn ($form): bool => $options($field($form, 'staffRegistrationRoles')) === [['super-admin', 'Super admin']]
            && in_array(['gold-member', 'Gold member'], $options($field($form, 'defaultRoles')), true)));
});

it('keeps what only a developer can do out of the help', function () {
    $words = accountScreens(panelReader(), siteUser(), 'en');

    foreach ($words as $path => $text) {
        if (! str_contains($path, '.developerHelp.')) {
            expect($text)->not->toMatch('/GOOGLE_|\.blade\.php|resources\/|sunrice\.access/');
        }
    }
    $this->get('/admin/settings/accounts')->assertInertia(fn ($page) => $page
        ->where('form.1.fields', fn ($fields): bool => str_contains(collect($fields)->firstWhere('name', 'googleLogin')['developerHelp']['text'], '`/account/login/google/callback`')));
});

it('has an icon the panel knows', function () {
    $icons = (string) file_get_contents(InstalledVersions::getInstallPath('sunrice/admin').'/resources/js/components/app/nav-icon.tsx');

    expect($icons)->toMatch('/[\s\']'.preg_quote(AccountResource::navigationIcon(), '/').'\'?: [A-Z]/');
});
