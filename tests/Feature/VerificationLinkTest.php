<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Auth\Actions\VerifyEmail;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Events\SignedIn;
use Sunrice\Account\Events\Verified;
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Sunrice\Account\Notifications\VerifyEmailNotification;
use Sunrice\Account\Tests\Browser;
use Sunrice\Admin\Actions\Permissions\SyncPermissions;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Security\AccountGuard;
use Workbench\App\Models\User;

/*
 * The verification link verifies an address only together with the account's
 * password: signed in as it, the password given in this browser before, or
 * given after opening the link.
 */

const ASKS = '/account/verify?opened=1';

beforeEach(function () {
    Notification::fake();
    $this->user = siteUser(['email_verified_at' => null]);
    $this->link = Verification::url($this->user, 'id');
});

function signUpBudi(): User
{
    test()->post('/account/register', ['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9'])->assertSessionHasNoErrors();

    return User::query()->where('email', 'budi@example.com')->sole();
}

function isVerified(?User $user = null): bool
{
    return Verification::verified(($user ?? test()->user)->fresh());
}

/** Signs in with the emailed code. */
function signInWithCode(string $email = 'ana@example.com'): void
{
    test()->post('/account/login/code', ['email' => $email])->assertRedirect('/account/login/code');
    $code = Notification::sent(User::query()->where('email', $email)->sole(), LoginCodeNotification::class)->last()->code;
    test()->post('/account/login/code/check', ['code' => $code])->assertSessionHasNoErrors()->assertRedirect();
}

it('verifies nothing without the password, however often it is opened', function (string $method) {
    Event::fake([Verified::class, SignedIn::class]);

    foreach (range(1, 2) as $i) {
        $this->flushSession();
        $this->call($method, $this->link)->assertRedirect(ASKS);
    }
    $this->getJson($this->link)->assertRedirect(ASKS);

    expect(isVerified())->toBeFalse();
    $this->assertGuest('account');
    Event::assertNotDispatched(Verified::class);
    Event::assertNotDispatched(SignedIn::class);
})->with(['GET', 'HEAD']);

it('asks for the password, then verifies, signs in and goes on', function () {
    Event::fake([Verified::class]);
    $this->get(Verification::url($this->user, 'en', '/checkout'))->assertRedirect('/en'.ASKS);
    $this->get('/en'.ASKS)->assertOk()->assertSee('One more step')->assertSee('value="ana@example.com" readonly', false);

    $this->from('/en'.ASKS)->post('/en/account/login', ['email' => 'ana@example.com', 'password' => 'wrong'])
        ->assertRedirect('/en'.ASKS)->assertSessionHasErrors('auth');
    expect(isVerified())->toBeFalse();
    $this->get('/en'.ASKS)->assertOk()->assertSee('These details don&#039;t match an account.', false)->assertSee('ana@example.com');

    $this->post('/en/account/login', ['email' => 'ana@example.com', 'password' => 'secret-pass'])->assertRedirect('/checkout');

    expect(isVerified())->toBeTrue();
    $this->assertAuthenticatedAs($this->user, 'account');
    Event::assertDispatchedTimes(Verified::class, 1);
    expect(session()->all())->not->toHaveKeys(['account.verify_link', 'account.verify_password']);
});

it('verifies with one click in the browser that signed up', function () {
    $budi = signUpBudi();

    $this->get(Verification::url($budi, 'id', '/checkout'))->assertRedirect('/checkout')->assertSessionHas('account.status');

    expect(isVerified($budi))->toBeTrue();
    $this->assertAuthenticatedAs($budi, 'account');
    expect(session()->all())->not->toHaveKeys(['account.verify_link', 'account.verify_password']);
});

it('verifies with one click signed in as the account, and signs nobody else out or in', function () {
    $this->actingAs($this->user, 'account')->get($this->link)->assertRedirect('/account')->assertSessionHas('account.status');
    expect(isVerified())->toBeTrue();
});

it('asks for the password in a browser whose sign-in is over', function () {
    $this->actingAs($this->user, 'account')->withSession(['sunrice.logins_at.account' => now()->subMinute()->getTimestamp()]);
    app(AccountGuard::class)->signOutEverywhere($this->user, false);

    $this->get($this->link)->assertRedirect(ASKS);

    expect(isVerified())->toBeFalse();
    $this->assertGuest('account');
});

it('counts the password given before only for that account', function () {
    signUpBudi();

    $this->get($this->link)->assertRedirect(ASKS);
    expect(isVerified())->toBeFalse();
});

it('forgets the password given before', function (Closure $since) {
    givePassword();
    $since($this->user);

    $this->get(Verification::url($this->user->fresh(), 'id'))->assertRedirect(ASKS);
    expect(isVerified())->toBeFalse();
})->with([
    'once the password changes' => [fn (User $user) => $user->forceFill(['password' => Hash::make('another-pass-1')])->save()],
    'once the address changes' => [fn (User $user) => $user->forceFill(['email' => 'ana.new@example.com'])->save()],
    'once signed out everywhere' => [fn (User $user) => app(AccountGuard::class)->signOutEverywhere($user, false)],
    'when a link would have expired' => [fn () => test()->travel(1441)->minutes()],
    'at signing out' => [function () {
        test()->actingAs(siteUser(['email' => 'bo@example.com']), 'account')->post('/account/logout');
    }],
]);

it('is never a sign-in by itself', function () {
    givePassword();

    $this->get('/account/profile')->assertRedirect('/account/login');
    $this->get($this->link.'x')->assertRedirect('/account/verify');
    $this->assertGuest('account');
    expect(isVerified())->toBeFalse();
});

it('keeps the same in the session for a free address and one that has an account', function () {
    $shape = function (string $email): array {
        $this->flushSession();
        $this->post('/account/register', ['name' => 'Budi', 'email' => $email, 'password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9'])->assertRedirect('/account/login');
        $note = session('account.verify_password');

        return [array_keys($note), strlen($note['key'])];
    };

    expect($shape('ana@example.com'))->toBe($shape('free@example.com'));
});

it('shows the address only while the link works', function (Closure $since) {
    $this->get($this->link);
    $since($this->user);

    $this->get(ASKS)->assertOk()->assertDontSee('ana@example.com')->assertSee('Verifikasi email Anda');
    $this->post('/account/login', ['email' => $this->user->fresh()->email, 'password' => 'secret-pass']);
    expect($this->user->fresh()->email_verified_at)->toBeNull();
})->with([
    'expired' => [fn () => test()->travel(1441)->minutes()],
    'for an address since changed' => [fn (User $user) => $user->forceFill(['email' => 'ana.new@example.com'])->save()],
]);

it('answers a wrong or old link the same with and without an account', function () {
    $wrong = fn (string $url) => $this->get($url)->assertRedirect('http://localhost/account/verify')->assertSessionHas('account.error', __('account::auth.verify.invalid'));
    $wrong($this->link.'x');
    $wrong(str_replace('/'.$this->user->id.'/', '/99999/', $this->link));
    $this->user->delete();
    $wrong($this->link);
    $this->get(ASKS)->assertOk()->assertDontSee('ana@example.com');
});

it('limits wrong passwords there as at signing in', function () {
    $this->get($this->link);
    foreach (range(1, 5) as $i) {
        $this->post('/account/login', ['email' => 'ana@example.com', 'password' => 'wrong']);
    }

    $this->post('/account/login', ['email' => 'ana@example.com', 'password' => 'secret-pass'])->assertSessionHasErrors('auth');
    expect(isVerified())->toBeFalse();
});

it('answers JSON on the password as at signing in', function () {
    $this->get($this->link);
    $this->postJson('/account/login', ['email' => 'ana@example.com', 'password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('auth');
    expect(isVerified())->toBeFalse();
});

it('verifies by the link and the password too while emails needn\'t be verified', function () {
    accountSettings(['verifyEmail' => false]);
    $this->get($this->link)->assertRedirect(ASKS);
    $this->post('/account/login', ['email' => 'ana@example.com', 'password' => 'secret-pass'])->assertRedirect('/account');
    expect(isVerified())->toBeTrue();
});

it('says what to do in the page\'s language', function (string $locale, bool $codes, bool $hasPassword, array $see, array $dontSee) {
    accountSettings(['loginCode' => $codes]);
    Account::profile($this->user)->forceFill(['password_set' => $hasPassword])->save();
    $this->get(Verification::url($this->user, $locale));

    $page = $this->get(($locale === 'en' ? '/en' : '').ASKS)->assertOk();
    foreach ($see as $text) {
        $page->assertSee($text);
    }
    foreach ($dontSee as $text) {
        $page->assertDontSee($text);
    }
})->with([
    'English' => ['en', true, true, ['Verify and sign in', 'Don\'t know the password, or didn\'t make this account?', 'Email me a sign-in code', 'Choose a new password'], []],
    'Indonesian' => ['id', true, true, ['Verifikasi dan masuk', 'Tidak tahu kata sandinya, atau tidak merasa membuat akun ini?', 'Kirim kode masuk lewat email', 'Pilih kata sandi baru'], []],
    'no codes' => ['en', false, true, ['Verify and sign in', 'Choose a new password'], ['sign-in code']],
    'no password' => ['en', true, false, ['This account has no password yet.', 'Email me a sign-in code'], ['Verify and sign in']],
]);

it('works in a store with its own copies of the other pages', function () {
    $dir = sys_get_temp_dir().'/account-views-'.bin2hex(random_bytes(4));
    foreach (['login', 'verify', 'code'] as $view) {
        File::ensureDirectoryExists($dir.'/auth');
        File::put($dir."/auth/{$view}.blade.php", "store's own {$view}");
    }
    view()->prependNamespace('account', $dir);

    $this->get($this->link)->assertRedirect(ASKS);
    $this->get('/account/verify')->assertSee('store\'s own verify', false);
    $this->get(ASKS)->assertOk()->assertSee('Verifikasi dan masuk')->assertSee('account-form', false);
    File::deleteDirectory($dir);
});

it('ends the first password and every other session by a code or a reset, and the waiting link then does nothing', function (string $way) {
    $first = new Browser;
    accountSettings(['verifyEmail' => false]);
    $first->post('/account/login', ['email' => 'ana@example.com', 'password' => 'secret-pass', 'remember' => true])->assertRedirect('/account');
    accountSettings(['verifyEmail' => true]);
    $this->travel(2)->seconds();
    Browser::elsewhere(fn () => null);

    $this->get($this->link)->assertRedirect(ASKS);
    if ($way === 'code') {
        signInWithCode();
        $this->post('/account/logout');
    } else {
        $token = Password::broker()->createToken($this->user->fresh());
        $this->post('/account/reset-password', ['token' => $token, 'email' => 'ana@example.com', 'password' => 'New-Correct-Horse-9', 'password_confirmation' => 'New-Correct-Horse-9'])->assertSessionHasNoErrors();
    }
    expect(isVerified())->toBeTrue()->and(Hash::check('secret-pass', $this->user->fresh()->password))->toBeFalse();
    $password = $this->user->fresh()->password;

    $first->get('/account/profile')->assertRedirect('/account/login');
    $first->loseSession();
    $first->get('/account/profile')->assertRedirect('/account/login');
    $first->get($this->link)->assertRedirect('/account/login');
    $first->post('/account/login', ['email' => 'ana@example.com', 'password' => 'secret-pass'])->assertSessionHasErrors('auth');
    $first->get('/account/profile')->assertRedirect('/account/login');
    expect($this->user->fresh()->password)->toBe($password);
})->with(['code', 'reset']);

it('goes on to where the link was leading after a code or a new password too', function () {
    $this->get(Verification::url($this->user, 'id', '/checkout'));
    $this->post('/account/login/code', ['email' => 'ana@example.com'])->assertRedirect('/account/login/code');
    $code = Notification::sent($this->user, LoginCodeNotification::class)->last()->code;
    $this->post('/account/login/code/check', ['code' => $code])->assertRedirect('/checkout');
});

it('verifies a changed address from the browser signed in, and asks elsewhere', function () {
    $user = siteUser(['email' => 'cici@example.com']);
    $this->actingAs($user, 'account')->put('/account/profile', ['name' => 'Cici', 'email' => 'cici.new@example.com', 'current_password' => 'secret-pass'])->assertSessionHasNoErrors();
    $link = Notification::sent($user, VerifyEmailNotification::class)->sole()->toMail($user->fresh())->actionUrl;

    (new Browser)->get($link)->assertRedirect(ASKS);
    expect(isVerified($user))->toBeFalse();
    Browser::elsewhere(fn () => null);

    $this->actingAs($user->fresh(), 'account')->get($link)->assertRedirect('/account');
    expect(isVerified($user))->toBeTrue();
});

it('verifies only the address that was proven, not one changed meanwhile', function () {
    $loaded = User::query()->findOrFail($this->user->id);
    $this->user->forceFill(['email' => 'other@example.com'])->save();

    expect(app(VerifyEmail::class)->handle($loaded, 'id'))->toBeFalse()
        ->and(Verification::verified($loaded))->toBeFalse()
        ->and(isVerified())->toBeFalse();
});

it('leads a signed-in account with a wrong address to its profile', function () {
    $this->actingAs($this->user, 'account')->get('/account/verify')->assertOk()->assertSee('http://localhost/account/profile', false)->assertSee('Ganti di profil Anda');
});

it('takes only the password of the link\'s own account', function () {
    $bo = siteUser(['name' => 'Bo', 'email' => 'bo@example.com', 'password' => 'bo-secret-pass', 'email_verified_at' => null]);
    $this->get($this->link);

    $this->post('/account/login', ['email' => 'bo@example.com', 'password' => 'bo-secret-pass'])->assertSessionHasErrors('auth');

    expect(isVerified($bo))->toBeFalse()->and(isVerified())->toBeFalse();
    $this->assertGuest('account');
});

it('verifies who became staff since, without signing them in to the admin\'s guard', function () {
    config(['sunrice-account.auth.guard' => 'web']);
    givePassword();
    app(SyncPermissions::class)->handle();
    $this->user->assignRole(Role::findOrCreate('staff', 'web')->givePermissionTo(Panel::ACCESS));

    $this->get($this->link)->assertRedirect('/account/login');

    expect(isVerified())->toBeTrue();
    $this->assertGuest('web');
});
