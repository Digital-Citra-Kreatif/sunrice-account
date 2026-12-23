<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Facades\Account;
use Workbench\App\Models\User;

/* Google verifies the address it vouches for now, and no other. */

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
