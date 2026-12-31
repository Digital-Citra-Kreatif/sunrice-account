<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Spatie\Honeypot\Honeypot;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Sunrice\Account\Notifications\NewRegistrationNotification;
use Sunrice\Account\Notifications\ResetPasswordNotification;
use Sunrice\Account\Notifications\VerifyEmailNotification;
use Sunrice\Account\Support\Locales;
use Sunrice\Account\Tests\Browser;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Security\AccountGuard;
use Workbench\App\Models\User;

const ADMIN_ONLY_PASSWORD = 'Correct-Horse-Battery-9';

/** @return array<string, string> */
function newAccount(array $overrides = []): array
{
    return [...['name' => 'Budi', 'email' => 'budi@example.com', 'password' => ADMIN_ONLY_PASSWORD, 'password_confirmation' => ADMIN_ONLY_PASSWORD], ...$overrides];
}

function adminOnlyBoss(): User
{
    $user = siteUser(['name' => 'Boss', 'email' => 'boss@example.com']);

    return $user->assignRole(Role::findOrCreate('super-admin', 'web'));
}

it('compiles every view, as view:cache and optimize do', function () {
    // Only without the CMS in vendor (CI's "admin only") is a component of it unknown here.
    $views = File::allFiles(dirname(__DIR__, 2).'/resources/views');
    expect($views)->not->toBeEmpty();

    foreach ($views as $view) {
        // An unknown component throws; an unknown directive would stay in the page as text.
        expect(Blade::compileString($view->getContents()))
            ->not->toMatch('/@[a-z]\w*\(/i', "{$view->getRelativePathname()} has a directive nobody compiles");
    }
});

it('boots with accounts as the only plugin, and installs', function () {
    expect(app(Panel::class)->hasPlugin('account'))->toBeTrue()
        ->and(app(Panel::class)->hasPlugin('cms'))->toBeFalse();

    $this->artisan('account:install');
    expect(Role::query()->where('name', 'member')->exists())->toBeTrue();
});

it('has its pages once, without a language prefix', function () {
    expect(Route::has('sunrice.account.login'))->toBeTrue()
        ->and(Route::has('sunrice.account.login.locale'))->toBeFalse()
        ->and(Account::url('sunrice.account.login', locale: 'id'))->toBe('http://localhost/account/login');
});

it('keeps the language the app picked for the visitor', function () {
    app()->setLocale('id');

    $this->get('/account/login')->assertOk()->assertSee('<html lang="id" dir="ltr"', false)->assertSee('Masuk');
    // The site's main language stays the configured one, whoever is looking.
    expect(Locales::default())->toBe('en');
});

it('takes the direction of its language from the panel\'s list', function () {
    config(['sunrice-admin.rtl_locales' => ['ar']]);
    app()->setLocale('ar');

    $this->get('/account/login')->assertOk()->assertSee('<html lang="ar" dir="rtl"', false);
});

it('registers an account, which its email verifies and signs in', function () {
    Notification::fake();
    adminOnlyBoss();

    $this->post('/account/register', newAccount())->assertRedirect('/account/login');

    $user = User::query()->where('email', 'budi@example.com')->sole();
    $this->assertGuest('account');
    expect($user->hasRole('member'))->toBeTrue()->and(Account::profile($user)->locale)->toBe('en');
    Notification::assertSentTo($user, VerifyEmailNotification::class);
    Notification::assertSentTo(User::query()->where('email', 'boss@example.com')->sole(), NewRegistrationNotification::class);

    $this->get(Verification::url($user, 'en'))->assertRedirect('/account');
    $this->assertAuthenticatedAs($user, 'account');
    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

it('signs in with a password and signs out', function () {
    $user = siteUser();
    $this->get('/account')->assertRedirect('/account/login');

    $this->post('/account/login', ['email' => 'ana@example.com', 'password' => 'wrong'])->assertSessionHasErrors('auth');
    $this->post('/account/login', ['email' => 'ana@example.com', 'password' => 'secret-pass'])->assertRedirect('/account');
    $this->assertAuthenticatedAs($user, 'account');

    $this->post('/account/logout')->assertRedirect('http://localhost');
    $this->assertGuest('account');
});

it('signs in with an emailed code', function () {
    Notification::fake();
    $user = siteUser();

    $this->post('/account/login/code', ['email' => 'ana@example.com'])->assertRedirect('/account/login/code');
    $this->get('/account/login/code')->assertOk();
    $code = Notification::sent($user, LoginCodeNotification::class)->sole()->code;

    $this->post('/account/login/code/check', ['code' => $code])->assertRedirect('/account');
    $this->assertAuthenticatedAs($user, 'account');
});

it('resets a password from the emailed link', function () {
    Notification::fake();
    $user = siteUser();

    $this->post('/account/forgot-password', ['email' => 'ana@example.com'])->assertSessionHasNoErrors();
    Notification::assertSentTo($user, ResetPasswordNotification::class);

    $token = Password::broker()->createToken($user);
    $this->get("/account/reset-password/{$token}?email=ana@example.com")->assertOk();
    $this->post('/account/reset-password', ['token' => $token, 'email' => 'ana@example.com', 'password' => ADMIN_ONLY_PASSWORD, 'password_confirmation' => ADMIN_ONLY_PASSWORD])
        ->assertSessionHasNoErrors();
    expect(Hash::check(ADMIN_ONLY_PASSWORD, $user->fresh()->password))->toBeTrue();
});

it('shows and saves the profile', function () {
    $user = siteUser();
    $this->actingAs($user, 'account');

    $this->get('/account/overview')->assertOk();
    $this->get('/account/profile')->assertOk()->assertSee('ana@example.com');
    $this->put('/account/profile', ['name' => 'Ana Maria', 'email' => 'ana@example.com'])->assertSessionHasNoErrors();
    expect($user->fresh()->name)->toBe('Ana Maria');
});

it('shows and saves Settings → Accounts', function () {
    Role::findOrCreate('member', 'web');
    $this->actingAs(adminOnlyBoss(), 'web');

    $this->get('/admin/settings/accounts')->assertOk()->assertInertia(fn ($page) => $page->where('section.key', 'accounts'));
    $this->put('/admin/settings/accounts', ['defaultRoles' => ['member'], 'phone' => 'required', 'codeMinutes' => 10, 'announcementPosition' => 'above', 'path' => 'members'])
        ->assertSessionHasNoErrors();
    expect(Account::settings()->phone)->toBe('required')->and(Account::settings()->path)->toBe('members');
});

it('has its own Indonesian for words the panel lacks and only the CMS has', function () {
    $own = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/lang/id.json'), true);

    expect($own)->toHaveKeys(['Phone', 'Required', 'Message', 'Message in other languages']);
});

it('manages accounts in Administration → Accounts', function () {
    $member = siteUser();
    Account::profile($member)->forceFill(['locale' => 'id'])->save();
    $this->actingAs(adminOnlyBoss(), 'web');

    $this->get('/admin/account/accounts')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Resources/Index')->has('rows.data', 1)->where('rows.data.0.cells.email', 'ana@example.com'));
    $this->get("/admin/account/accounts/{$member->id}/edit")->assertOk();
});

it('turns away spam on every form that sends email', function (string $path, array $input) {
    $trap = app(Honeypot::class);
    $this->get($path)->assertOk()->assertSee('name="'.$trap->unrandomizedNameFieldName(), false)->assertSee('name="'.$trap->validFromFieldName().'"', false);

    // A bot fills the hidden field in, or sends the form at once.
    Notification::fake();
    $validFrom = [$trap->validFromFieldName() => $trap->encryptedValidFrom()];
    $this->travel(5)->seconds();
    $this->post($path, [...$input, ...$validFrom, $trap->nameFieldName() => 'Bot'])->assertOk()->assertContent('');
    $this->post($path, [...$input, $trap->nameFieldName() => '', $trap->validFromFieldName() => (string) app(Honeypot::class)->encryptedValidFrom()])->assertOk()->assertContent('');
    Notification::assertNothingSent();

    // A person doesn't.
    $this->post($path, [...$input, ...$validFrom, $trap->nameFieldName() => ''])->assertRedirect();
    Notification::assertCount(1);
})->with([
    'register' => ['/account/register', fn () => newAccount()],
    'forgot password' => ['/account/forgot-password', fn () => ['email' => siteUser()->email]],
    'verify' => ['/account/verify', fn () => ['email' => siteUser(['email_verified_at' => null])->email]],
]);

it('has a plain layout: title, noindex, the stacks and the app\'s nonce', function () {
    config(['app.name' => 'Acme']);
    Vite::useCspNonce('the-nonce');
    View::composer('account::auth.login', fn ($view) => $view->getFactory()->startPush('scripts', '<script src="/app.js"></script>'));

    $html = (string) $this->get('/account/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->getContent();

    expect($html)->toContain(' | Acme</title>')
        ->toContain('<meta name="robots" content="noindex, nofollow">')
        ->toContain('<style nonce="the-nonce">')->toContain('<script nonce="the-nonce">')
        ->toContain('<script src="/app.js"></script>')
        ->not->toContain('nonce=""')->not->toContain('sunrice-cms')->not->toContain('@bodyClass');
});

it('uses the app\'s own layout when it names one', function () {
    View::addLocation(__DIR__.'/views');
    config(['sunrice-account.layout' => 'app-layout']);

    $this->get('/account/login')->assertOk()->assertSee('class="our-app"', false)->assertSee('account-auth');
});

it('never gives a self-registered account staff access', function (string $way) {
    Role::findOrCreate('member', 'web')->givePermissionTo(Permission::findOrCreate(Panel::ACCESS, 'web'));
    Role::findOrCreate('club', 'web')->givePermissionTo(Permission::findOrCreate('club.lounge.enter', 'web'));
    Role::findOrCreate('super-admin', 'web');
    accountSettings(['defaultRoles' => ['member', 'club', 'super-admin']]);

    $user = registerThrough($way);

    expect($user->getRoleNames()->all())->toBe(['club']);
    $this->actingAs($user, 'web')->get('/admin')->assertForbidden();
})->with(['form', 'code', 'google']);

it('keeps staff\'s and a customer\'s sign-ins in one session apart', function () {
    config(['session.driver' => 'database', 'auth.defaults.guard' => 'account']);
    $boss = adminOnlyBoss();
    $boss->update(['password' => ADMIN_ONLY_PASSWORD]);
    siteUser(['password' => ADMIN_ONLY_PASSWORD]);
    $browser = new Browser;
    $browser->post('/admin/login', ['email' => 'boss@example.com', 'password' => ADMIN_ONLY_PASSWORD])->assertRedirect('/admin');
    $this->travel(5)->seconds();
    Browser::elsewhere(fn () => app(AccountGuard::class)->signOutEverywhere($boss, false));
    $this->travel(5)->seconds();

    $browser->post('/account/login', ['email' => 'ana@example.com', 'password' => ADMIN_ONLY_PASSWORD])->assertRedirect('/account');

    $browser->get('/account/profile')->assertOk();
    $browser->get('/admin/account')->assertRedirect('/admin/login');
});
