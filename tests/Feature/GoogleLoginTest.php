<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Notifications\NewRegistrationNotification;
use Sunrice\Account\Notifications\WelcomeNotification;
use Sunrice\Admin\Actions\Permissions\SyncPermissions;
use Sunrice\Admin\Panel;
use Workbench\App\Models\User;

beforeEach(function () {
    Notification::fake();
    config(['services.google' => ['client_id' => 'client', 'client_secret' => 'secret']]);
    accountSettings(['googleLogin' => true]);
});

/** Stub only Google's network calls, leaving Socialite's state handling active. */
function googleReturns(string $email = 'gita@example.com', bool $verified = true, string $id = 'g-1'): void
{
    Socialite::shouldReceive('driver')->with('google')->andReturnUsing(function () use ($email, $verified, $id) {
        $provider = Mockery::mock(GoogleProvider::class, [request(), 'client', 'secret', null])->makePartial()->shouldAllowMockingProtectedMethods();
        $provider->shouldReceive('getAccessTokenResponse')->with('google-code')->andReturn(['access_token' => 'token']);
        $provider->shouldReceive('getUserByToken')->with('token')->andReturn([
            'sub' => $id, 'name' => 'Gita', 'email' => $email, 'email_verified' => $verified, 'picture' => 'https://example.com/a.png',
        ]);

        return $provider;
    });
}

function startGoogleLogin(string $path = '/account/login/google'): string
{
    $redirect = test()->get($path)->assertRedirect();
    expect($redirect->headers->get('Location'))->toStartWith('https://accounts.google.com/o/oauth2/auth?');
    $state = session('state');
    expect($state)->toBeString()->not->toBeEmpty();

    return '/account/login/google/callback?'.http_build_query(['code' => 'google-code', 'state' => $state]);
}

it('is off unless the settings turn it on and Google is set up', function () {
    accountSettings(['googleLogin' => false]);
    $this->get('/account/login/google')->assertNotFound();

    accountSettings(['googleLogin' => true]);
    config(['services.google' => [], 'sunrice-account.google' => ['client_id' => null, 'client_secret' => null]]);
    $this->get('/account/login/google')->assertNotFound();
    $this->get('/account/login')->assertDontSee('/account/login/google');
});

it('goes to Google and back in the visitor\'s language', function () {
    googleReturns();

    $this->get('/en/account/login')->assertSee('Sign in with Google');
    $this->get(startGoogleLogin('/en/account/login/google'))->assertRedirect('/en/account');
});

it('completes an unscoped Google sign-in started before the upgrade', function () {
    googleReturns();
    $callback = startGoogleLogin('/en/account/login/google');
    session()->forget('account.google');
    $this->withSession(['account.google_locale' => 'en'])->get($callback)->assertRedirect('/en/account');
    $this->assertAuthenticated('account');
});

it('creates a verified account for a new Google user, and signs it in', function () {
    googleReturns();
    $admin = siteUser(['email' => 'admin@example.com']);
    $admin->assignRole(Role::findOrCreate('administrator', 'web'));

    $this->get(startGoogleLogin())->assertRedirect('/account');

    $user = User::query()->where('email', 'gita@example.com')->firstOrFail();
    expect($user->name)->toBe('Gita')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->hasRole('member'))->toBeTrue()
        ->and(Account::profile($user)->password_set)->toBeFalse()
        ->and(DB::table('account_social_accounts')->where('provider_id', 'g-1')->value('user_id'))->toBe($user->id);
    $this->assertAuthenticatedAs($user, 'account');
    Notification::assertSentTo($user, WelcomeNotification::class);
    Notification::assertSentTo($admin, NewRegistrationNotification::class);
});

it('links an existing account by its verified email, then by the link', function () {
    $user = siteUser(['email' => 'gita@example.com', 'email_verified_at' => null]);
    googleReturns();

    $this->get(startGoogleLogin())->assertRedirect('/account');
    $this->assertAuthenticatedAs($user, 'account');
    expect($user->fresh()->email_verified_at)->not->toBeNull()
        ->and(User::query()->count())->toBe(1);

    // Later, with another email at Google: the link still finds the account.
    auth('account')->logout();
    googleReturns('gita.new@example.com');
    $this->get(startGoogleLogin())->assertRedirect('/account');
    $this->assertAuthenticatedAs($user, 'account');
});

it('creates no account for an unverified Google email, nor while registration is closed', function () {
    googleReturns(verified: false);
    $this->get(startGoogleLogin())->assertRedirect('/account/login')->assertSessionHasErrors('email');

    accountSettings(['googleLogin' => true, 'registration' => false]);
    googleReturns();
    $this->get(startGoogleLogin())->assertRedirect('/account/login')->assertSessionHasErrors('email');

    expect(User::query()->count())->toBe(0);
    $this->assertGuest('account');
});

it('refuses staff while the site shares the admin\'s guard', function () {
    config(['sunrice-account.auth.guard' => 'web']);
    app(SyncPermissions::class)->handle();
    siteUser(['email' => 'gita@example.com'])->assignRole(Role::findOrCreate('staff', 'web')->givePermissionTo(Panel::ACCESS));
    googleReturns();

    $this->get(startGoogleLogin())->assertRedirect('/account/login')->assertSessionHasErrors('email');
    $this->assertGuest('web');
});

it('requires the state from an Accounts redirect before signing in', function () {
    googleReturns();
    $this->get('/account/login/google/callback')->assertRedirect('/account/login')->assertSessionHasErrors('email');
    startGoogleLogin('/en/account/portal/store/login/google');
    $this->get('/account/login/google/callback?state=stale')
        ->assertRedirect('/en/account/portal/store/login')->assertSessionHasErrors(['email' => "Signing in with Google didn't work. Try again."]);
    $this->assertGuest('account');
    expect(User::query()->count())->toBe(0);
});

it('takes back an unverified account from whoever made it, when Google proves its email', function () {
    // Someone made an account with Gita's address and a password of theirs, before she came.
    siteUser(['name' => 'Not Gita', 'email' => 'gita@example.com', 'password' => 'attacker-pass', 'email_verified_at' => null]);
    googleReturns();

    $this->get(startGoogleLogin())->assertRedirect('/account');
    $this->post('/account/logout');

    $this->post('/account/login', ['email' => 'gita@example.com', 'password' => 'attacker-pass'])->assertSessionHasErrors('email');
    $this->assertGuest('account');
    expect(Account::profile(User::query()->where('email', 'gita@example.com')->sole())->password_set)->toBeFalse();
});

it('keeps Google sign-in for existing passwordless customers in a form-only portal', function (bool $registration) {
    accountSettings(['registration' => $registration]);
    $user = siteUser(['email' => 'gita@example.com', 'email_verified_at' => null]);
    Account::profile($user)->forceFill(['password_set' => false])->save();
    googleReturns();

    $this->get('/en/account/portal/store/login?return=/en/checkout')->assertSee('/en/account/portal/store/login/google');
    $callback = startGoogleLogin('/en/account/portal/store/login/google');
    $this->get('/en/account/portal/members/login?return=/en/members-only')->assertOk();
    $this->get($callback)->assertRedirect('/en/checkout');
    $this->assertAuthenticatedAs($user, 'account');
    expect($user->fresh()->email_verified_at)->not->toBeNull()->and(User::query()->count())->toBe(1);

    auth('account')->logout();
    googleReturns('changed@example.com', verified: false);
    $this->get(startGoogleLogin('/account/portal/store/login/google'))->assertRedirect('/account');
    $this->assertAuthenticatedAs($user, 'account');
})->with([true, false]);

it('uses the initiating portal and current Google creation policy at the shared callback', function () {
    googleReturns();

    $this->get(startGoogleLogin('/en/account/portal/store/login/google').'&portal=members')
        ->assertRedirect('/en/account/portal/store/login')->assertSessionHasErrors('email');
    expect(User::query()->count())->toBe(0);

    $callback = startGoogleLogin('/account/portal/members/login/google');
    config(['sunrice-account.portals.members.registrationByGoogle' => false]);
    $this->get($callback)->assertRedirect('/account/portal/members/login')->assertSessionHasErrors('email');
    expect(User::query()->count())->toBe(0);

    config(['sunrice-account.portals.members.registrationByGoogle' => true]);
    $this->get(startGoogleLogin('/account/portal/members/login/google'))->assertRedirect('/account');
    $this->assertAuthenticatedAs(User::query()->sole(), 'account');
});

it('still checks Socialite session state and the merchant Google switch on return', function () {
    googleReturns();
    $callback = startGoogleLogin('/account/portal/store/login/google');
    $this->withSession(['state' => 'other'])->get($callback)
        ->assertRedirect('/account/portal/store/login')->assertSessionHasErrors('email');
    $callback = startGoogleLogin('/account/portal/store/login/google');
    accountSettings(['googleLogin' => false]);
    $this->get($callback)->assertNotFound();
    $this->assertGuest('account');
});
