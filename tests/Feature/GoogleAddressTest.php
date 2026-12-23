<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Workbench\App\Models\User;

/* Google verifies the address it vouches for now; proving an address ends the sign-ins that belong to another. */

beforeEach(function () {
    Notification::fake();
    config(['services.google' => ['client_id' => 'client', 'client_secret' => 'secret']]);
    accountSettings(['googleLogin' => true]);
});

/** Signs in with Google as gita@example.com: a linked account. */
function googleCustomer(): User
{
    googleReturns();
    test()->get(startGoogleLogin())->assertRedirect('/account');

    return User::query()->where('email', 'gita@example.com')->sole();
}

function changesAddress(string $email = 'gita.new@example.com'): void
{
    test()->put('/account/profile', ['name' => 'Gita', 'email' => $email, 'phone' => '0812'])->assertSessionHasNoErrors();
}

/** @return list<string> */
function googleLinks(User $user): array
{
    return DB::table('account_social_accounts')->where('user_id', $user->id)->orderBy('id')->pluck('provider_id')->all();
}

function provesAddress(string $way, User $user): void
{
    $email = $user->fresh()->email;
    if ($way === 'code') {
        test()->post('/account/login/code', ['email' => $email]);
        $code = Notification::sent($user, LoginCodeNotification::class)->last()->code;
        test()->post('/account/login/code/check', ['code' => $code])->assertRedirect('/account');
    } elseif ($way === 'reset') {
        $token = Password::broker()->createToken($user->fresh());
        test()->post('/account/reset-password', ['token' => $token, 'email' => $email, 'password' => 'New-Correct-Horse-9', 'password_confirmation' => 'New-Correct-Horse-9'])->assertRedirect('/account/login');
    } else {
        googleReturns($email, id: 'g-2');
        test()->get(startGoogleLogin())->assertRedirect('/account');
    }
}

it('verifies by Google only the address Google vouches for', function () {
    $user = googleCustomer();
    changesAddress();
    $this->post('/account/logout');

    $this->get(startGoogleLogin())->assertRedirect('/account')
        ->assertSessionHas('account.status', __('account::auth.verify.unproven', ['email' => 'gita.new@example.com']));

    // Signed in to the same account, nothing lost: the address waits for its own proof.
    $this->assertAuthenticatedAs($user, 'account');
    expect(Verification::verified($user->fresh()))->toBeFalse()
        ->and(User::query()->count())->toBe(1)
        ->and(Account::profile($user)->phone)->toBe('0812')
        ->and(googleLinks($user))->toBe(['g-1']);
    $this->get('/account/verify')->assertOk()->assertSee('gita.new@example.com');

    // The link, opened here, proves it, and the Google sign-in stays.
    $this->get(Verification::url($user->fresh(), 'id'))->assertRedirect('/account');
    expect(Verification::verified($user->fresh()))->toBeTrue()->and(googleLinks($user))->toBe(['g-1']);
    $this->post('/account/logout');
    $this->get(startGoogleLogin())->assertRedirect('/account')->assertSessionMissing('account.status');
    $this->assertAuthenticatedAs($user, 'account');
});

it('lets a customer go back to the address Google knows', function () {
    $user = googleCustomer();
    changesAddress();
    changesAddress('gita@example.com');
    expect(Verification::verified($user->fresh()))->toBeFalse();
    $this->post('/account/logout');

    $this->get(startGoogleLogin())->assertRedirect('/account')->assertSessionMissing('account.status');
    expect(Verification::verified($user->fresh()))->toBeTrue()->and(googleLinks($user))->toBe(['g-1']);
});

it('says nothing about the address while addresses needn\'t be verified', function () {
    googleCustomer();
    accountSettings(['verifyEmail' => false]);
    changesAddress();
    $this->post('/account/logout');

    $this->get(startGoogleLogin())->assertRedirect('/account')->assertSessionMissing('account.status');
});

it('follows an address changed at Google itself', function () {
    $user = googleCustomer();
    changesAddress();
    $this->post('/account/logout');

    googleReturns('gita.new@example.com');
    $this->get(startGoogleLogin())->assertRedirect('/account');

    $this->assertAuthenticatedAs($user, 'account');
    expect(Verification::verified($user->fresh()))->toBeTrue()->and(googleLinks($user))->toBe(['g-1']);
});

it('ends a Google sign-in of another address once the address is proven', function (string $way) {
    $user = googleCustomer();
    changesAddress();
    $this->post('/account/logout');

    provesAddress($way, $user);

    expect(Verification::verified($user->fresh()))->toBeTrue()
        ->and(googleLinks($user))->toBe($way === 'google' ? ['g-2'] : []);
    if ($way === 'google') {
        $this->post('/account/logout');
    } else {
        expect(session('account.status'))->toContain('Google');
        auth('account')->logout();
    }

    googleReturns();
    $this->get(startGoogleLogin());
    expect(auth('account')->id())->not->toBe($user->id);
})->with(['code', 'reset', 'google']);

it('keeps the Google sign-in of the same address, and of an address already verified', function (string $way) {
    $user = googleCustomer();
    $this->post('/account/logout');
    // Already verified: the usual customer.
    provesAddress($way, $user);
    expect(googleLinks($user))->toBe(['g-1'])->and((string) session('account.status'))->not->toContain('Google');

    // Waiting to be verified, with Google's own address.
    auth('account')->logout();
    $user->forceFill(['email_verified_at' => null])->save();
    $this->travel(61)->seconds();
    provesAddress($way, $user);
    expect(googleLinks($user))->toBe(['g-1'])->and((string) session('account.status'))->not->toContain('Google');
})->with(['code', 'reset']);
