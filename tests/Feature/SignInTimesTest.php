<?php

declare(strict_types=1);

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Auth\SiteGuard;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Sunrice\Account\Tests\Browser;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Security\AccountGuard;
use Workbench\App\Models\User;

/*
 * Staff and an account signed in in one browser session, on two guards:
 * ending one's sign-ins ends only theirs, and nothing the other does
 * brings them back.
 */

const SIGN_IN_PASSWORD = 'Correct-Horse-Battery-9';
const NEXT_PASSWORD = 'Another-Horse-Battery-8';

beforeEach(function () {
    config(['hashing.bcrypt.rounds' => 4]);
    Notification::fake();
    accountSettings(['verifyEmail' => false]);
    $this->files = sys_get_temp_dir().'/sunrice-account-sessions-'.bin2hex(random_bytes(6));
    sessionsIn('file');
    $this->browser = new Browser;
    $this->staff = siteUser(['name' => 'Boss', 'email' => 'boss@example.com', 'password' => SIGN_IN_PASSWORD]);
    $this->staff->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->ana = siteUser(['password' => SIGN_IN_PASSWORD]);
});

afterEach(fn () => File::deleteDirectory($this->files));

dataset('session drivers', ['file', 'database', 'database, the admin not on the default guard']);

function sessionsIn(string $driver): void
{
    File::ensureDirectoryExists(test()->files);
    config(['session.driver' => str_starts_with($driver, 'database') ? 'database' : $driver, 'session.files' => test()->files]);
    // Laravel notes the default guard's user on a session's row, so "Sign out everywhere" can't delete the admin's.
    if (str_contains($driver, 'not on the default guard')) {
        config(['auth.defaults.guard' => 'account']);
    }
}

function staffSignsIn(): void
{
    test()->browser->post('/admin/login', ['email' => 'boss@example.com', 'password' => SIGN_IN_PASSWORD])->assertRedirect('/admin');
    test()->browser->get('/admin/account')->assertOk();
}

function signsInOnSite(string $email = 'ana@example.com', bool $remember = false): void
{
    test()->browser->post('/account/login', ['email' => $email, 'password' => SIGN_IN_PASSWORD, 'remember' => $remember])->assertRedirect('/account');
}

function changesPasswordOnSite(): void
{
    test()->browser->send('PUT', '/account/profile/password', ['current_password' => SIGN_IN_PASSWORD, 'password' => NEXT_PASSWORD, 'password_confirmation' => NEXT_PASSWORD])
        ->assertSessionHasNoErrors()->assertSessionHas('account.status');
}

/** "Sign out everywhere", by someone else, between two moments. */
function signedOutEverywhere(User $user): void
{
    test()->travel(5)->seconds();
    Browser::elsewhere(fn () => app(AccountGuard::class)->signOutEverywhere($user, false));
    test()->travel(5)->seconds();
}

function expectOnSite(bool $in = true): void
{
    $page = test()->browser->get('/account/profile');
    $in ? $page->assertOk() : $page->assertRedirect('/account/login');
}

function expectInAdmin(bool $in = true): void
{
    $page = test()->browser->get('/admin/account');
    $in ? $page->assertOk() : $page->assertRedirect('/admin/login');
}

/** Makes the browser's session one from before the site had a time of its own. */
function beforeTheUpdate(): void
{
    Route::middleware('web')->get('/before-the-update', function () {
        session()->put(AccountGuard::LOGIN_AT, max(session('sunrice.logins_at.account', 0), session(AccountGuard::LOGIN_AT, 0)));
        session()->forget('sunrice.logins_at');
    });
    test()->browser->get('/before-the-update')->assertOk();
}

it('leaves an ended staff sign-in ended, however a customer signs in', function (string $driver, string $way) {
    sessionsIn($driver);
    $browser = $this->browser;
    if ($way === 'remember me') {
        signsInOnSite(remember: true);
        $browser->loseSession();
    }
    staffSignsIn();
    signedOutEverywhere($this->staff);

    if ($way === 'password') {
        signsInOnSite();
    } elseif ($way === 'registration') {
        $browser->post('/account/register', ['name' => 'New', 'email' => 'new@example.com', 'password' => SIGN_IN_PASSWORD, 'password_confirmation' => SIGN_IN_PASSWORD])->assertRedirect('/account');
    } elseif ($way === 'code' || $way === 'code, new address') {
        $email = $way === 'code' ? 'ana@example.com' : 'new@example.com';
        $browser->post('/account/login/code', ['email' => $email])->assertRedirect('/account/login/code');
        $code = Notification::sent($way === 'code' ? $this->ana : new AnonymousNotifiable, LoginCodeNotification::class)->sole()->code;
        $browser->post('/account/login/code/check', ['code' => $code])->assertRedirect('/account');
    } elseif ($way === 'google') {
        config(['services.google' => ['client_id' => 'client', 'client_secret' => 'secret']]);
        accountSettings(['googleLogin' => true]);
        googleReturns();
        $browser->get('/account/login/google')->assertRedirect();
        $browser->get('/account/login/google/callback?'.http_build_query(['code' => 'google-code', 'state' => session('state')]))->assertRedirect('/account');
    } elseif ($way === 'verification link') {
        $link = Verification::url(siteUser(['email' => 'new@example.com', 'password' => SIGN_IN_PASSWORD, 'email_verified_at' => null]), 'id');
        accountSettings(['verifyEmail' => true]);
        $browser->post('/account/login', ['email' => 'new@example.com', 'password' => SIGN_IN_PASSWORD])->assertSessionHasErrors('auth');
        $browser->get($link)->assertRedirect('/account');
    }

    expectOnSite();
    expectInAdmin(false);
})->with('session drivers')->with(['password', 'registration', 'code', 'code, new address', 'google', 'verification link', 'remember me']);

it('leaves an ended staff sign-in ended when the customer in that session changes their password', function (string $driver) {
    sessionsIn($driver);
    signsInOnSite();
    staffSignsIn();
    signedOutEverywhere($this->staff);
    if ($driver === 'database') {
        // The row went with the staff's sign-in, and the customer's with it.
        expect(DB::table('sessions')->whereNotNull('user_id')->count())->toBe(0);
        signsInOnSite();
    }

    changesPasswordOnSite();

    expectOnSite();
    expectInAdmin(false);
})->with('session drivers');

it('leaves an ended staff sign-in ended when the same person signs in on the site', function (string $driver, string $then) {
    sessionsIn($driver);
    staffSignsIn();
    signedOutEverywhere($this->staff);
    $browser = $this->browser;

    if ($then === 'changes their password') {
        signsInOnSite('boss@example.com');
        changesPasswordOnSite();
        expectOnSite();
    } elseif ($then === 'resets their password') {
        $token = Browser::elsewhere(fn () => Password::broker()->createToken($this->staff));
        $browser->post('/account/reset-password', ['token' => $token, 'email' => 'boss@example.com', 'password' => NEXT_PASSWORD, 'password_confirmation' => NEXT_PASSWORD])->assertSessionHasNoErrors();
    } else {
        $this->staff->forceFill(['email_verified_at' => null])->save();
        $browser->post('/account/login/code', ['email' => 'boss@example.com']);
        $browser->post('/account/login/code/check', ['code' => Notification::sent($this->staff, LoginCodeNotification::class)->sole()->code])->assertRedirect('/account');
        expectOnSite();
    }

    expectInAdmin(false);
})->with('session drivers')->with(['changes their password', 'resets their password', 'proves their address']);

it('keeps the session someone changes their password in, on both guards when both are theirs', function (string $driver) {
    sessionsIn($driver);
    $elsewhere = new Browser;
    $elsewhere->post('/account/login', ['email' => 'boss@example.com', 'password' => SIGN_IN_PASSWORD])->assertRedirect('/account');
    staffSignsIn();
    signsInOnSite('boss@example.com');
    $this->travel(5)->seconds();

    changesPasswordOnSite();

    $this->travel(5)->seconds();
    expectOnSite();
    expectInAdmin();
    $elsewhere->get('/account/profile')->assertRedirect('/account/login');
})->with('session drivers');

it('leaves an ended customer sign-in ended, whatever staff do in that session', function (string $driver, string $then) {
    sessionsIn($driver);
    signsInOnSite();
    if ($then === 'change their password') {
        staffSignsIn();
    }
    signedOutEverywhere($this->ana);

    if ($then === 'change their password') {
        if ($driver === 'database, the admin not on the default guard') {
            staffSignsIn(); // the row went with the customer's sign-in
        }
        $this->browser->send('PUT', '/admin/account', ['name' => 'Boss', 'email' => 'boss@example.com', 'current_password' => SIGN_IN_PASSWORD, 'password' => NEXT_PASSWORD, 'password_confirmation' => NEXT_PASSWORD])->assertSessionHasNoErrors();
        expectInAdmin();
    } else {
        staffSignsIn();
    }

    expectOnSite(false);
})->with('session drivers')->with(['sign in', 'change their password']);

it('brings a customer back with "Keep me signed in", also after an earlier "Sign out everywhere"', function (string $driver) {
    sessionsIn($driver);
    signedOutEverywhere($this->ana);
    signsInOnSite(remember: true);
    $this->browser->loseSession();
    $this->travel(1)->hours();
    expectOnSite();

    // Signed out everywhere, the cookie no longer works.
    signedOutEverywhere($this->ana);
    $this->browser->loseSession();
    expectOnSite(false);
})->with('session drivers');

it('keeps a locked account out, whoever else signs in in its session', function (string $driver) {
    sessionsIn($driver);
    staffSignsIn();
    $this->travel(5)->seconds();
    Browser::elsewhere(fn () => app(AccountGuard::class)->lock($this->staff));
    $this->travel(5)->seconds();
    signsInOnSite();
    changesPasswordOnSite();
    expectOnSite();
    expectInAdmin(false);

    // Unlocked, the sign-in from before the lock is still over.
    $this->browser = new Browser;
    Browser::elsewhere(fn () => app(AccountGuard::class)->unlock($this->staff));
    staffSignsIn();
    $this->travel(5)->seconds();
    Browser::elsewhere(function (): void {
        app(AccountGuard::class)->lock($this->staff);
        app(AccountGuard::class)->unlock($this->staff);
    });
    $this->travel(5)->seconds();
    $this->browser->post('/account/login', ['email' => 'ana@example.com', 'password' => NEXT_PASSWORD])->assertRedirect('/account');
    expectInAdmin(false);
})->with('session drivers');

it('keeps customers signed in over the update, until they are signed out everywhere', function (string $driver) {
    sessionsIn($driver);
    signsInOnSite();
    beforeTheUpdate();
    expectOnSite();

    signedOutEverywhere($this->ana);
    expectOnSite(false);
})->with('session drivers');

it('never takes the admin\'s time for the site\'s in a session from before the update', function (string $driver) {
    sessionsIn($driver);
    signsInOnSite();
    beforeTheUpdate();
    signedOutEverywhere($this->ana);
    staffSignsIn();

    expectOnSite(false);
})->with('session drivers');

it('asks a customer who was once signed out everywhere to sign in again after the update', function () {
    signedOutEverywhere($this->ana);
    signsInOnSite();
    beforeTheUpdate();
    expectOnSite(false);

    signsInOnSite();
    expectOnSite();
});

it('has one time for one sign-in while the site shares the admin\'s guard', function () {
    config(['sunrice-account.auth.guard' => 'web']);
    signsInOnSite();
    expect(session(AccountGuard::LOGIN_AT))->toBe(now()->getTimestamp())->and(session()->has('sunrice.logins_at'))->toBeFalse();
    $this->travel(5)->seconds();
    changesPasswordOnSite();
    $this->travel(5)->seconds();
    expectOnSite();

    signedOutEverywhere($this->ana);
    expectOnSite(false);
});

it('leaves the admin\'s time alone on a page where the panel is another one, on the site\'s guard', function () {
    signsInOnSite(remember: true);
    $this->browser->loseSession();
    staffSignsIn();
    signedOutEverywhere($this->staff);

    $own = app(Panel::class);
    app()->instance(Panel::class, Panel::make()->guard('account'));
    expect(SiteGuard::sharesPanelGuard())->toBeFalse();
    expectOnSite();
    app()->instance(Panel::class, $own);

    expectInAdmin(false);
});
