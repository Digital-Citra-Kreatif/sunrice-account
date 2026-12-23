<?php

declare(strict_types=1);

use Illuminate\Auth\SessionGuard;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Sunrice\Account\Auth\LoginCodes;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Tests\Concurrency\ConcurrencyTestCase;
use Workbench\App\Models\User;

uses(ConcurrencyTestCase::class);

beforeEach(function () {
    accountSettings(['loginCode' => true]);
    $this->user = siteUser(['email' => 'race@example.com']);
});

/** @return array{method: string, uri: string, data: array<string, mixed>, session: string, noblock?: bool} */
function codeCheck(array $session, string $code, bool $noblock = false): array
{
    return ['method' => 'POST', 'uri' => '/account/login/code/check', 'data' => ['code' => $code, '_token' => $session['token']], 'session' => $session['session'], 'noblock' => $noblock];
}

function guard(): string
{
    return 'login_account_'.sha1(SessionGuard::class);
}

it('signs in once when "Sign in" is tapped many times, and the browser ends signed in', function () {
    $session = $this->sessionWithCode('race@example.com');

    $results = $this->race(array_fill(0, 8, codeCheck($session, $session['code'])));

    expect(collect($results)->where('status', 0)->all())->toBe([])
        // One request used the code; the others followed it.
        ->and(collect($results)->where('signed_in', true)->count())->toBe(1)
        ->and(collect($results)->pluck('location')->unique()->values()->all())->toBe(['http://localhost/account']);
    // Whatever answer the browser keeps, its cookie is a signed-in session.
    foreach ($results as $result) {
        expect($this->sessionData((string) $result['session'])[guard()] ?? null)->toBe($this->user->id);
    }
    $last = $this->last($results);
    expect($this->sessionData((string) $last['session'])[guard()] ?? null)->toBe($this->user->id)
        ->and($last['errors'])->toBe([]);
    // And the code can't be used again from the session it was sent to.
    expect($this->sessionData($session['session'])['sunrice_account_login'] ?? null)->toBeNull();
    expect(DB::table('account_login_codes')->whereNotNull('used_at')->count())->toBe(1);
});

it('uses the code once even without the session lock', function () {
    $session = $this->sessionWithCode('race@example.com');

    $results = $this->race(array_fill(0, 8, codeCheck($session, $session['code'], noblock: true)));

    expect(collect($results)->where('status', 0)->all())->toBe([])
        ->and(collect($results)->where('signed_in', true)->count())->toBe(1);
});

it('allows no more than 5 tries for a code when wrong guesses arrive at once', function (bool $noblock) {
    $session = $this->sessionWithCode('race@example.com');
    $wrong = $session['code'] === '000000' ? '111111' : '000000';

    // 8: under the throttles (10 per email + IP, 10 per address), so only the code's own limit can stop them.
    $results = $this->race(array_fill(0, 8, codeCheck($session, $wrong, $noblock)));

    expect(collect($results)->where('status', 0)->all())->toBe([])
        ->and(collect($results)->where('signed_in', true)->count())->toBe(0);
    // The code ended at its 5th try: the right one, typed now, is refused too (throttles cleared, so
    // it's the code's own limit that refuses it).
    (new Filesystem)->cleanDirectory($this->shared.'/cache');
    $after = $this->race([codeCheck($session, $session['code'], $noblock)]);
    expect($after[0]['signed_in'])->toBeFalse()
        ->and($after[0]['errors'])->toBe(['code']);
    expect((int) DB::table('account_login_codes')->max('attempts'))->toBe(LoginCodes::MAX_ATTEMPTS)
        ->and(User::query()->count())->toBe(1);
})->with(['session lock' => false, 'no session lock' => true]);

it('verifies and signs in once when the verification link is opened twice at once', function () {
    $this->user->forceFill(['email_verified_at' => null])->save();
    $session = $this->browserSession();
    $url = Verification::url($this->user, 'id');
    // This browser gave the password, refused only because the address isn't verified.
    $this->race([['method' => 'POST', 'uri' => '/account/login', 'data' => ['email' => 'race@example.com', 'password' => 'secret-pass', '_token' => $session['token']], 'session' => $session['session']]]);

    $results = $this->race(array_fill(0, 6, ['method' => 'GET', 'uri' => $url, 'session' => $session['session']]));

    expect(collect($results)->where('status', 0)->all())->toBe([])
        // One request verified (one welcome email) and signed in; the others followed it.
        ->and(collect($results)->pluck('events')->flatten()->all())->toBe(['Verified'])
        ->and(collect($results)->where('signed_in', true)->count())->toBe(1)
        ->and(collect($results)->pluck('location')->unique()->values()->all())->toBe(['http://localhost/account']);
    expect($this->sessionData((string) $this->last($results)['session'])[guard()] ?? null)->toBe($this->user->id)
        ->and($this->user->fresh()->email_verified_at)->not->toBeNull();
});

it('resets the password once when the reset form is sent twice at once, and answers both as done', function () {
    $session = $this->browserSession();
    $token = Password::broker()->createToken($this->user);
    $data = ['token' => $token, 'email' => 'race@example.com', 'password' => 'a-new-pass-123', 'password_confirmation' => 'a-new-pass-123', '_token' => $session['token']];

    $results = $this->race(array_fill(0, 6, ['method' => 'POST', 'uri' => '/account/reset-password', 'data' => $data, 'session' => $session['session']]));

    expect(collect($results)->where('status', 0)->all())->toBe([])
        ->and(collect($results)->pluck('events')->flatten()->all())->toBe(['PasswordReset'])
        ->and(collect($results)->pluck('errors')->flatten()->all())->toBe([])
        ->and(collect($results)->pluck('location')->unique()->values()->all())->toBe(['http://localhost/account/login'])
        ->and(Hash::check('a-new-pass-123', (string) $this->user->fresh()->password))->toBeTrue();
});
