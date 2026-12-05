<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Sunrice\Account\Auth\Actions\VerifyEmail;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Events\SignedIn;
use Sunrice\Account\Events\Verified;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Workbench\App\Models\User;

/*
 * Parallel requests of one browser (a double tap, guesses fired at once),
 * replayed one after the other: a request that ran alongside another read
 * the session as it was before the other changed it. The real parallel
 * runs are in tests/Concurrency (MySQL, several processes).
 */

beforeEach(function () {
    Notification::fake();
    accountSettings(['loginCode' => true]);
    $this->signIns = 0;
    Event::listen(SignedIn::class, function () {
        $this->signIns++;
    });
});

function emailedCode(string $email = 'ana@example.com'): string
{
    test()->post('/account/login/code', ['email' => $email])->assertRedirect('/account/login/code');
    $code = '';
    Notification::assertSentTo(User::query()->where('email', $email)->firstOrFail(), LoginCodeNotification::class, function (LoginCodeNotification $n) use (&$code) {
        $code = $n->code;

        return true;
    });

    return $code;
}

/** Puts the session back as a parallel request would have read it: that id, those values. */
function asParallelRequest(string $sessionId, array $attributes): void
{
    $store = app('session.store');
    $store->flush();
    $store->put($attributes);
    app('auth')->forgetGuards();
    test()->withCookie((string) config('session.cookie'), $sessionId);
}

it('counts a code\'s tries in the database, so copies of the session read at once get 5 in all', function () {
    siteUser();
    $code = emailedCode();
    $wrong = $code === '000000' ? '111111' : '000000';
    $id = session()->getId();
    $before = session()->all();

    foreach (range(1, 5) as $try) {
        // Each guess read the session before any other was counted.
        asParallelRequest($id, $before);
        $this->post('/account/login/code/check', ['code' => $wrong])->assertSessionHasErrors('code');
    }
    asParallelRequest($id, $before);
    $this->post('/account/login/code/check', ['code' => $code])->assertSessionHasErrors('code');

    $this->assertGuest('account');
    expect($this->signIns)->toBe(0);
});

it('signs in once on a double tap, and the second tap goes on in the signed-in session', function () {
    $user = siteUser();
    $code = emailedCode();
    $this->get('/account/login?return=/checkout');
    $id = session()->getId();
    $before = session()->all();

    $this->withCookie((string) config('session.cookie'), $id)->post('/account/login/code/check', ['code' => $code])->assertRedirect('/checkout');
    $signedIn = session()->getId();
    expect($signedIn)->not->toBe($id);

    // The second tap read the session alongside the first: the code was still in it.
    asParallelRequest($id, $before);
    $this->post('/account/login/code/check', ['code' => $code])->assertRedirect('/checkout')->assertSessionHasNoErrors();

    expect($this->signIns)->toBe(1)
        ->and(session()->getId())->toBe($signedIn);
    $this->assertAuthenticatedAs($user, 'account');
});

it('lets the second tap follow when it waited for the first (the session lock) and found the code gone', function () {
    $user = siteUser();
    $code = emailedCode();
    $id = session()->getId();

    $this->withCookie((string) config('session.cookie'), $id)->post('/account/login/code/check', ['code' => $code])->assertRedirect('/account');
    $signedIn = session()->getId();

    // Blocked on the session, it then reads the old session, which signing in emptied.
    asParallelRequest($id, []);
    $this->post('/account/login/code/check', ['code' => $code])->assertRedirect('/account')->assertSessionHasNoErrors();

    expect($this->signIns)->toBe(1)
        ->and(session()->getId())->toBe($signedIn);
    $this->assertAuthenticatedAs($user, 'account');
});

it('lets nobody else follow a sign-in: not another session, not another code', function () {
    siteUser();
    $code = emailedCode();
    $id = session()->getId();
    $this->withCookie((string) config('session.cookie'), $id)->post('/account/login/code/check', ['code' => $code])->assertRedirect('/account');

    // The right code from another browser.
    asParallelRequest(str_repeat('a', 40), []);
    $this->post('/account/login/code/check', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest('account');

    // The old session with another code.
    asParallelRequest($id, []);
    $this->post('/account/login/code/check', ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
    $this->assertGuest('account');
    expect($this->signIns)->toBe(1);
});

it('verifies an email once when two requests verify it at the same time', function () {
    $verified = 0;
    Event::listen(Verified::class, function () use (&$verified) {
        $verified++;
    });
    $user = siteUser(['email_verified_at' => null]);
    // Both requests loaded the account before either saved it.
    $first = User::query()->findOrFail($user->id);
    $second = User::query()->findOrFail($user->id);

    expect(app(VerifyEmail::class)->handle($first, 'id'))->toBeTrue()
        ->and(app(VerifyEmail::class)->handle($second, 'id'))->toBeFalse()
        ->and($second->email_verified_at)->not->toBeNull()
        ->and($verified)->toBe(1);
});

it('signs in once when the verification link is opened twice, and the second opening follows it', function () {
    $user = siteUser(['email_verified_at' => null]);
    $url = Verification::url($user, 'id');
    $this->get('/account');
    $id = session()->getId();

    $this->withCookie((string) config('session.cookie'), $id)->get($url)->assertRedirect('/account');
    $signedIn = session()->getId();

    asParallelRequest($id, []);
    $this->get($url)->assertRedirect('/account');

    expect($this->signIns)->toBe(1)
        ->and(session()->getId())->toBe($signedIn);
    $this->assertAuthenticatedAs($user, 'account');
});

it('answers a reset form sent twice as done both times, and only with the same password', function () {
    $user = siteUser();
    $token = Password::broker()->createToken($user);
    $data = ['token' => $token, 'email' => 'ana@example.com', 'password' => 'a-new-pass-123', 'password_confirmation' => 'a-new-pass-123'];

    $this->post('/account/reset-password', $data)->assertRedirect('/account/login')->assertSessionHasNoErrors();
    // The second submit of the same form: the link is used, the password is set.
    $this->post('/account/reset-password', $data)->assertRedirect('/account/login')->assertSessionHasNoErrors();
    // The used link with another password is refused.
    $this->post('/account/reset-password', [...$data, 'password' => 'other-pass-456', 'password_confirmation' => 'other-pass-456'])->assertSessionHasErrors('token');

    expect(Hash::check('a-new-pass-123', (string) $user->fresh()->password))->toBeTrue();
});
