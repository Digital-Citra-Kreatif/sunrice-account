<?php

declare(strict_types=1);

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Sunrice\Account\Notifications\ResetPasswordNotification;
use Sunrice\Account\Notifications\VerifyEmailNotification;
use Sunrice\Account\Routing\AccountRoutes;
use Workbench\App\Models\User;

beforeEach(function () {
    Notification::fake();
});

it('builds localized portal links and keeps portal policy independent of saved settings', function () {
    $this->get('/en/account/login')->assertOk()->assertSee('role="tablist"', false)->assertSee('/en/account/register');
    expect(Account::signInUrl('/checkout?step=2', portal: 'store'))->toEndWith('/en/account/portal/store/login?return=%2Fcheckout%3Fstep%3D2')
        ->and(Account::registerUrl('/checkout', portal: 'store'))->toEndWith('/en/account/portal/store/register?return=%2Fcheckout')
        ->and(Account::redirectToSignIn('/checkout', portal: 'store')->getTargetUrl())->toEndWith('/en/account/portal/store/login');
    expect(fn () => Account::signInUrl(portal: 'other'))->toThrow(InvalidArgumentException::class);

    $this->get('/en/account/portal/store/login')->assertOk()
        ->assertSee('/en/account/portal/store/register')->assertSee('/en/account/portal/store/login/code')->assertSee('role="tablist"', false);
    $this->get('/account/portal/members/login')->assertOk()
        ->assertDontSee('/account/portal/members/register')->assertDontSee('role="tablist"', false)->assertSee('Masuk atau buat akun');
    $this->get('/account/portal/members/register')->assertRedirect('/account/portal/members/login')->assertSessionHas('account.status');
    $this->post('/account/portal/members/register')->assertNotFound();
    $this->get('/account/portal/other/login')->assertNotFound();

    expect(Account::settings()->registration)->toBeTrue()->and(Account::settings()->loginCode)->toBeTrue();
    accountSettings(['registration' => false]);
    $this->get('/account/portal/store/login')->assertDontSee('/account/portal/store/register')->assertSee('/account/portal/store/login/code');
    $this->get('/account/portal/store/register')->assertRedirect('/account/portal/store/login');
    $this->post('/account/portal/store/register')->assertNotFound();
    $this->post('/account/portal/members/login/code', ['email' => 'unknown@example.com'])->assertSessionHasNoErrors();
    Notification::assertNothingSent();
});

it('keeps email-code sign-in for passwordless customers and uses the same response for unknown addresses', function (bool $registration) {
    accountSettings(['registration' => $registration]);
    $user = siteUser(['email_verified_at' => null]);
    Account::profile($user)->forceFill(['password_set' => false])->save();
    AccountRoutes::localized(function (): void {
        Route::middleware(['sunrice.account.auth:store', 'sunrice.account.verified'])->get('/checkout', fn () => 'Checkout');
    });
    $this->get('/checkout')->assertRedirect('/account/portal/store/login');
    $this->get('/account/portal/store/login')->assertOk();
    $this->withSession(['commerce.cart' => ['item' => 2]])->post('/account/portal/store/login', ['email' => 'unknown@example.com'])
        ->assertRedirect('/account/portal/store/login/code')->assertSessionHas('account.status');
    $this->get('/account/portal/store/login/code')->assertSee('unknown@example.com')->assertDontSee('akun Anda langsung dibuat');
    Notification::assertNothingSent();

    $this->post('/account/portal/store/login/code', ['email' => $user->email])
        ->assertRedirect('/account/portal/store/login/code')->assertSessionHas('account.status');
    $code = Notification::sent($user, LoginCodeNotification::class)->sole()->code;
    $this->get('/account/portal/members/login?return=/members-only')->assertOk();
    $this->post('/account/portal/store/login/code/check', ['code' => $code, 'remember' => '1'])
        ->assertRedirect('/checkout')->assertSessionHas('commerce.cart', ['item' => 2]);

    $this->assertAuthenticatedAs($user, 'account');
    $this->assertGuest('web');
    $this->get('/checkout')->assertOk()->assertSee('Checkout');
    expect($user->fresh()->email_verified_at)->not->toBeNull()->and(User::query()->count())->toBe(1);
})->with([true, false]);

it('keeps a code with its issuing portal and checks the current creation rule at consumption', function () {
    $this->post('/account/portal/members/login/code', ['email' => 'new@example.com'])->assertRedirect('/account/portal/members/login/code');
    $code = Notification::sent(new AnonymousNotifiable, LoginCodeNotification::class)->sole()->code;
    $this->get('/account/portal/store/login/code')->assertRedirect('/account/portal/store/login');
    $this->post('/account/portal/store/login/code/check', ['code' => $code])->assertSessionHasErrors('code');
    $this->post('/account/login/code/check', ['code' => $code])->assertSessionHasErrors('code');

    config(['sunrice-account.portals.members.registrationByCode' => false]);
    $this->post('/account/portal/members/login/code/check', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest('account');
    expect(User::query()->count())->toBe(0);

    config(['sunrice-account.portals.members.registrationByCode' => true]);
    $this->travel(61)->seconds();
    $this->post('/account/portal/members/login/code', ['email' => 'new@example.com'])->assertRedirect('/account/portal/members/login/code');
    $code = Notification::sent(new AnonymousNotifiable, LoginCodeNotification::class)->last()->code;
    $this->post('/account/portal/members/login/code/check', ['code' => $code])->assertRedirect('/account');
    $this->assertAuthenticatedAs(User::query()->sole(), 'account');
});

it('preserves scoped explicit signup, verification resend and cross-browser checkout return', function () {
    $this->get('/en/account/portal/store/register?return=/en/checkout?step=2')
        ->assertOk()->assertSee('Create an account')->assertSee('/en/account/portal/store/register');
    $this->post('/en/account/portal/store/register', [
        'name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9',
    ])->assertRedirect('/en/account/portal/store/login')->assertSessionHas('account.status', 'Check your email to continue.');
    $user = User::query()->sole();
    $this->assertGuest('account');

    $this->travel(61)->seconds();
    $this->get('/en/account/portal/store/verify')->assertOk()->assertSee('/en/account/portal/store/verify');
    $this->post('/en/account/portal/store/verify', ['email' => $user->email])->assertSessionHasNoErrors();
    Notification::assertSentToTimes($user, VerifyEmailNotification::class, 2);
    $link = Notification::sent($user, VerifyEmailNotification::class)->last()->toMail($user)->actionUrl;
    expect($link)->toContain('portal=store');

    $this->flushSession();
    $this->get($link)->assertRedirect('/en/account/portal/store/verify?opened=1');
    $this->get('/en/account/portal/store/verify?opened=1')->assertOk()
        ->assertSee('/en/account/portal/store/login"', false)->assertSee('/en/account/portal/store/forgot-password');
    $this->post('/en/account/portal/store/login', ['email' => $user->email, 'password' => 'Correct-Horse-Battery-9'])->assertRedirect('/en/checkout?step=2');
    $this->assertAuthenticatedAs($user, 'account');
    auth('account')->logout();
    $this->get($link)->assertRedirect('/en/account/portal/store/login');
});

it('recovers a passwordless account within its portal even when registration is closed', function () {
    accountSettings(['registration' => false]);
    $user = siteUser();
    Account::profile($user)->forceFill(['password_set' => false])->save();
    $this->get('/en/account/portal/store/login?return=/en/checkout')->assertSee('/en/account/portal/store/forgot-password');
    $this->post('/en/account/portal/store/forgot-password', ['email' => $user->email])->assertSessionHas('account.status');
    $notification = Notification::sent($user, ResetPasswordNotification::class)->sole();
    $url = $notification->toMail($user)->actionUrl;
    expect($url)->toContain('/en/account/portal/store/reset-password/');
    $this->get($url)->assertOk()->assertSee('/en/account/portal/store/reset-password');
    $this->post('/en/account/portal/store/reset-password', [
        'token' => $notification->token, 'email' => $user->email, 'password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9',
    ])->assertRedirect('/en/account/portal/store/login');
    $this->post('/en/account/portal/store/login', ['email' => $user->email, 'password' => 'Correct-Horse-Battery-9'])
        ->assertRedirect('/en/checkout');
    $this->assertAuthenticatedAs($user, 'account');
});
