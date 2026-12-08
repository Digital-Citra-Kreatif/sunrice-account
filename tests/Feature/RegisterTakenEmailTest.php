<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Notifications\ExistingAccountNotification;
use Sunrice\Account\Settings\AccountSettings;
use Workbench\App\Models\User;

/** Setting revealExistingEmail: registering with an email that has an account says so, with links. */
function takenRegistration(array $overrides = []): array
{
    return [...['name' => 'Rina Wijaya', 'email' => 'rina@example.com', 'password' => 'kursijatiku-1', 'password_confirmation' => 'kursijatiku-1'], ...$overrides];
}

function registerPanel(string $html): string
{
    return Str::between($html, 'id="account-panel-register"', '</form>');
}

it('is off by default: the owner is emailed and the visitor told to check their email', function () {
    Notification::fake();
    $existing = siteUser(['email' => 'rina@example.com']);

    expect(app(AccountSettings::class)->revealExistingEmail)->toBeFalse();
    $this->post('/account/register', takenRegistration())->assertRedirect('/account/login')
        ->assertSessionHas('account.status', 'Periksa email Anda untuk melanjutkan.')
        ->assertSessionDoesntHaveErrors([], null, 'register');

    expect(User::query()->count())->toBe(1);
    Notification::assertSentTo($existing, ExistingAccountNotification::class);
});

it('says the email has an account on the Register tab when switched on, creating nothing and sending nothing', function () {
    Notification::fake();
    accountSettings(['revealExistingEmail' => true]);
    siteUser(['email' => 'rina@example.com']);

    // Any case, spaces around it.
    $this->get('/en/account/login?return=/checkout');
    $this->from('/en/account/login?return=/checkout')->post('/en/account/register', takenRegistration(['email' => '  Rina@Example.COM ']))
        ->assertRedirect('http://localhost/en/account/register?return=/checkout')
        ->assertSessionHasErrors(['email' => 'This email already has an account. Sign in or reset your password.'], null, 'register')
        ->assertSessionMissing('account.status');

    expect(User::query()->count())->toBe(1);
    $this->assertGuest('account');
    Notification::assertNothingSent();

    $html = (string) $this->get('/en/account/register?return=/checkout')->assertOk()->getContent();
    $register = registerPanel($html);
    expect($html)->toMatch('/id="account-tab-register"[^>]*aria-selected="true"/')
        ->and($register)->toMatch('/name="email"[^>]*aria-invalid="true"[^>]*aria-describedby="account-error-email"/')
        ->and($register)->toContain('value="Rina Wijaya"')
        ->and($register)->not->toContain('kursijatiku')
        // Real links inside the message (the email as typed, trimmed): the sign-in tab (keeping ?return=) and the forgot-password page, the email filled in.
        ->and($register)->toContain('<span class="account-field__error" id="account-error-email"><span>This email already has an account. <a href="http://localhost/en/account/login?return=%2Fcheckout&amp;email=Rina%40Example.COM" data-account-open-tab="login">Sign in</a> or <a href="http://localhost/en/account/forgot-password?email=Rina%40Example.COM">reset your password</a>.</span></span>')
        // Switching to the sign-in tab in place finds the email there too.
        ->and(Str::between($html, 'id="account-panel-login"', 'id="account-panel-register"'))->toMatch('/name="email"[^>]*value="Rina@Example.COM"/');
});

it('says it in Indonesian', function () {
    accountSettings(['revealExistingEmail' => true]);
    siteUser(['email' => 'rina@example.com']);

    $this->from('/account/register')->post('/account/register', takenRegistration())
        ->assertSessionHasErrors(['email' => 'Email ini sudah punya akun. Masuk atau atur ulang kata sandi.'], null, 'register');

    expect(registerPanel((string) $this->get('/account/register')->getContent()))
        ->toContain('Email ini sudah punya akun. <a href="http://localhost/account/login?email=rina%40example.com" data-account-open-tab="login">Masuk</a> atau <a href="http://localhost/account/forgot-password?email=rina%40example.com">atur ulang kata sandi</a>.');
});

it('still registers a new email while switched on', function () {
    accountSettings(['revealExistingEmail' => true, 'verifyEmail' => false]);
    siteUser(['email' => 'rina@example.com']);

    $this->post('/account/register', takenRegistration(['email' => 'dewi@example.com']))->assertSessionHasNoErrors()->assertRedirect('/account');

    expect(User::query()->where('email', 'dewi@example.com')->exists())->toBeTrue();
});

it('counts taken emails toward the registration limit', function () {
    accountSettings(['revealExistingEmail' => true]);
    siteUser(['email' => 'rina@example.com']);

    foreach (range(1, 5) as $try) {
        $this->from('/account/register')->post('/account/register', takenRegistration(['email' => "rina{$try}@example.com"]))->assertSessionDoesntHaveErrors(['auth'], null, 'register');
    }
    $this->from('/account/register')->post('/account/register', takenRegistration())
        ->assertSessionHasErrors(['auth'], null, 'register')->assertSessionDoesntHaveErrors(['email'], null, 'register');
});

it('fills in an email given in the address of the sign-in and forgot-password pages', function () {
    expect(Str::between((string) $this->get('/en/account/login?email=rina%40example.com')->getContent(), 'id="account-panel-login"', 'id="account-panel-register"'))
        ->toMatch('/name="email"[^>]*value="rina@example.com"/');
    $this->get('/en/account/forgot-password?email=rina%40example.com')->assertSee('value="rina@example.com"', false);

    // Not an email address: nothing.
    $this->get('/en/account/login?email=%22%3E%3Cscript%3Ealert(1)%3C/script%3E')->assertDontSee('<script>alert(1)', false)->assertDontSee('alert(1)');
    $this->get('/en/account/forgot-password?email[]=x')->assertOk();
});

it('is a switch on Settings → Accounts, in the panel\'s language', function () {
    $admin = siteUser(['name' => 'Boss', 'email' => 'boss@example.com']);
    $admin->assignRole(Role::findOrCreate((string) config('sunrice-admin.super_admin_role', 'super-admin'), 'web'));
    $this->actingAs($admin, 'web')->get('/admin/settings/accounts')->assertOk()
        ->assertInertia(fn ($page) => $page->where('values.revealExistingEmail', false));
    $this->put('/admin/settings/accounts', ['revealExistingEmail' => true, 'phone' => 'optional', 'codeMinutes' => 10, 'announcementPosition' => 'above'])->assertSessionHasNoErrors();

    expect(Account::settings()->revealExistingEmail)->toBeTrue();
    app()->setLocale('id');
    expect(__('Tell people when an email already has an account'))->toBe('Beri tahu jika email sudah punya akun');
});
