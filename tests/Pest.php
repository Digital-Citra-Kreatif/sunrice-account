<?php

declare(strict_types=1);

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Sunrice\Account\Auth\SiteGuard;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Account\Tests\AdminOnly\AdminOnlyTestCase;
use Sunrice\Account\Tests\TestCase;
use Workbench\App\Models\User;

uses(TestCase::class)->in('Feature');
uses(AdminOnlyTestCase::class)->in('AdminOnly');

/** A site user (no roles), verified unless said otherwise. */
function siteUser(array $attributes = []): User
{
    return User::query()->create([...['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-pass', 'email_verified_at' => now()], ...$attributes]);
}

/** Types the right password of an unverified account in this browser: refused until its address is verified. */
function givePassword(string $email = 'ana@example.com', string $password = 'secret-pass'): void
{
    test()->post('/account/login', ['email' => $email, 'password' => $password])->assertSessionHasErrors('auth');
    test()->assertGuest(SiteGuard::name());
}

/** Saves account settings (Settings → Accounts), as the settings page does: the others keep their values. */
function accountSettings(array $values): void
{
    app(AccountSettings::class)->fill($values)->save();
}

/** Stub only Google's network calls, leaving Socialite's state handling active. */
function googleReturns(string $email = 'gita@example.com', bool $verified = true, string $id = 'g-1'): void
{
    // Called again in one test, the new answer replaces the one before.
    app()->forgetInstance(Factory::class);
    Socialite::clearResolvedInstance(Factory::class);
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

/** Someone new registers through the form, an emailed code or Google: their account. */
function registerThrough(string $way): User
{
    Notification::fake();
    $email = 'new@example.com';
    if ($way === 'form') {
        test()->post('/account/register', ['name' => 'New', 'email' => $email, 'password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9'])
            ->assertSessionHasNoErrors()->assertRedirect();
    } elseif ($way === 'code') {
        test()->post('/account/login/code', ['email' => $email])->assertSessionHasNoErrors();
        $code = Notification::sent(new AnonymousNotifiable, LoginCodeNotification::class)->sole()->code;
        test()->post('/account/login/code/check', ['code' => $code])->assertSessionHasNoErrors()->assertRedirect('/account');
    } else {
        config(['services.google' => ['client_id' => 'client', 'client_secret' => 'secret']]);
        accountSettings(['googleLogin' => true]);
        googleReturns($email);
        test()->get(startGoogleLogin())->assertRedirect('/account');
    }

    return User::query()->where('email', $email)->sole();
}
