<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Auth\PasswordRules;
use Sunrice\Account\Profiles\Actions\ChangePassword;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Security\SecuritySettings;
use Workbench\App\Models\User;

// A shopper's password: 9 lower case letters, nothing else.
const SIMPLE = 'kursijati';

/** Someone who opens the admin (a role with the panel's access permission). */
function staffMember(string $email = 'staff@example.com'): User
{
    $role = Role::findOrCreate('editor-'.md5($email), 'web');
    $role->syncPermissions([Permission::findOrCreate(Panel::ACCESS, 'web')]);
    $user = User::query()->create(['name' => 'Staff', 'email' => $email, 'password' => 'secret-pass', 'email_verified_at' => now()]);
    $user->assignRole($role);

    return $user;
}

/** The password's messages from a change, or [] when it was saved. */
function changeErrors(User $user, string $password): array
{
    try {
        app(ChangePassword::class)->handle($user, ['current_password' => 'secret-pass', 'password' => $password, 'password_confirmation' => $password]);
    } catch (ValidationException $e) {
        return $e->errors()['password'] ?? [];
    }

    return [];
}

/** Have I Been Pwned's range API, knowing only `$leaked` (and padding). */
function fakePwned(string $leaked): void
{
    $hash = strtoupper(sha1($leaked));
    Http::fake(['api.pwnedpasswords.com/range/*' => fn (HttpRequest $request) => str_ends_with($request->url(), substr($hash, 0, 5))
        ? Http::response(substr($hash, 5).":3861493\r\n0018A45C4D1DEF81644B54AB7F969B88D65:0")
        : Http::response('0018A45C4D1DEF81644B54AB7F969B88D65:0')]);
}

beforeEach(function () {
    // The panel's strong passwords are on (as by default): staff keep them.
    config(['sunrice-admin.auth.strong_passwords' => true]);
});

it('registers a shopper with a simple password of 8 or more characters', function () {
    accountSettings(['verifyEmail' => false]);

    $this->post('/en/account/register', ['name' => 'Budi', 'email' => 'budi@example.com', 'password' => SIMPLE, 'password_confirmation' => SIMPLE])
        ->assertSessionHasNoErrors()->assertRedirect('/en/account');

    expect(Hash::check(SIMPLE, User::query()->where('email', 'budi@example.com')->firstOrFail()->password))->toBeTrue();
});

it('refuses a shopper password under 8 characters, or the email or name', function () {
    $form = ['name' => 'Budi Santoso', 'email' => 'budi@example.com'];

    $this->post('/en/account/register', [...$form, 'password' => 'kursi12', 'password_confirmation' => 'kursi12'])
        ->assertSessionHasErrors(['password' => 'Use at least 8 characters.'], null, 'register');
    $this->post('/en/account/register', [...$form, 'password' => 'Budi@Example.com', 'password_confirmation' => 'Budi@Example.com'])
        ->assertSessionHasErrors(['password' => 'Don\'t use your email address or name as the password.'], null, 'register');
    $this->post('/en/account/register', [...$form, 'password' => 'budi santoso', 'password_confirmation' => 'budi santoso'])
        ->assertSessionHasErrors('password', null, 'register');

    expect(User::query()->where('email', 'budi@example.com')->exists())->toBeFalse();
});

it('takes a longer minimum from the config, never one under 8', function () {
    config(['sunrice-account.passwords.min' => 10]);
    expect(PasswordRules::problems(SIMPLE))->toHaveKey('min')
        ->and(PasswordRules::hint())->toBe('At least 10 characters.');

    config(['sunrice-account.passwords.min' => 4]);
    expect(PasswordRules::minLength())->toBe(8)
        ->and(PasswordRules::problems('kursi12'))->toHaveKey('min')
        ->and(PasswordRules::problems(SIMPLE))->toBe([]);
});

it('refuses a leaked password, asking only by the first 5 characters of its hash', function () {
    config(['sunrice-account.passwords.uncompromised' => true]);
    fakePwned('password123');

    $this->post('/en/account/register', ['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'password123', 'password_confirmation' => 'password123'])
        ->assertSessionHasErrors(['password' => 'This password has appeared in a data leak. Please choose another.'], null, 'register');
    expect(PasswordRules::problems(SIMPLE))->toBe([]);

    Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('Add-Padding', 'true')
        && preg_match('#^https://api\.pwnedpasswords\.com/range/[0-9A-F]{5}$#', $request->url()) === 1);
    Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), substr(strtoupper(sha1('password123')), 5)));
});

it('accepts the password when the leak check can\'t be reached', function () {
    config(['sunrice-account.passwords.uncompromised' => true]);
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 503)]);

    expect(PasswordRules::problems('password123'))->toBe([]);
});

it('doesn\'t ask about leaks when it\'s turned off', function () {
    Http::fake();

    expect(PasswordRules::problems('password123'))->toBe([]);
    Http::assertNothingSent();
});

it('lets a shopper change to a simple password, but not to their email', function () {
    $user = siteUser();

    expect(changeErrors($user, 'ana@example.com'))->not->toBe([])
        ->and(changeErrors($user, 'short'))->not->toBe([])
        ->and(changeErrors($user, SIMPLE))->toBe([])
        ->and(Hash::check(SIMPLE, $user->fresh()->password))->toBeTrue();
});

it('keeps the panel\'s strong policy for staff changing their password', function () {
    $staff = staffMember();

    expect(changeErrors($staff, SIMPLE))->not->toBe([])
        ->and(changeErrors($staff, 'Strong-Enough-Pass-42'))->toBe([]);
});

it('resets a shopper\'s password to a simple one, and a staff member\'s only to a strong one', function () {
    $shopper = siteUser();
    $token = Password::broker()->createToken($shopper);
    $this->post('/en/account/reset-password', ['token' => $token, 'email' => 'ana@example.com', 'password' => 'ana@example.com', 'password_confirmation' => 'ana@example.com'])
        ->assertSessionHasErrors('password');
    $this->post('/en/account/reset-password', ['token' => $token, 'email' => 'ana@example.com', 'password' => SIMPLE, 'password_confirmation' => SIMPLE])
        ->assertSessionHasNoErrors();
    expect(Hash::check(SIMPLE, $shopper->fresh()->password))->toBeTrue();

    $staff = staffMember();
    $token = Password::broker()->createToken($staff);
    $this->post('/en/account/reset-password', ['token' => $token, 'email' => 'staff@example.com', 'password' => SIMPLE, 'password_confirmation' => SIMPLE])
        ->assertSessionHasErrors('password');
    expect(Hash::check(SIMPLE, $staff->fresh()->password))->toBeFalse();
    $this->post('/en/account/reset-password', ['token' => $token, 'email' => 'staff@example.com', 'password' => 'Strong-Enough-Pass-42', 'password_confirmation' => 'Strong-Enough-Pass-42'])
        ->assertSessionHasNoErrors();
    expect(Hash::check('Strong-Enough-Pass-42', $staff->fresh()->password))->toBeTrue();
});

it('checks the link before the password, so a reset never tells staff from shoppers', function () {
    staffMember();
    siteUser();

    foreach (['staff@example.com', 'ana@example.com', 'nobody@example.com'] as $email) {
        $this->post('/en/account/reset-password', ['token' => 'wrong', 'email' => $email, 'password' => SIMPLE, 'password_confirmation' => SIMPLE])
            ->assertSessionHasErrors('token')->assertSessionDoesntHaveErrors('password');
    }
});

it('shows the short hint under the new password fields', function () {
    $this->get('/en/account/register')->assertOk()
        ->assertSee('At least 8 characters.')
        ->assertSee('aria-describedby="account-help-password"', false)
        ->assertDontSee('upper and lower case');
    $this->get('/account/register')->assertOk()->assertSee('Minimal 8 karakter.');
    $this->get('/en/account/reset-password/token?email=ana@example.com')->assertOk()->assertSee('At least 8 characters.');

    $this->actingAs(siteUser(), 'account')->get('/en/account/profile')->assertOk()->assertSee('At least 8 characters.');
    expect(PasswordRules::hint(staffMember()))->toBe('At least 12 characters, with upper and lower case letters, a number and a symbol.');
});

it('never asks a shopper to choose a stronger password at sign-in', function () {
    app(SecuritySettings::class)->fill(['strongPasswords' => true, 'changeWeakPasswords' => true])->save();
    siteUser(['password' => SIMPLE]);

    $this->post('/en/account/login', ['email' => 'ana@example.com', 'password' => SIMPLE])->assertRedirect('/en/account');
    $this->get('/en/account')->assertOk();
    $this->get('/en/account/profile')->assertOk()->assertDontSee('stronger');
});
