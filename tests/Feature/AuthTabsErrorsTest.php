<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Workbench\App\Models\User;

/** The sign-in page's two forms share field names (email, password): each keeps its own errors, input and tab. */
function authPanel(string $html, string $name): string
{
    return $name === 'login'
        ? Str::between($html, 'id="account-panel-login"', 'id="account-panel-register"')
        : Str::between($html, 'id="account-panel-register"', '</form>');
}

it('brings a failed registration back to the Register tab, the mismatch under Confirm password, name and email kept', function () {
    // Sent from the sign-in address (the tabs switch in place, so "back" is /login), on the way to a checkout.
    $this->get('/en/account/login?return=/checkout');
    $response = $this->from('/en/account/login?return=/checkout')->post('/en/account/register', [
        'name' => 'Rina Wijaya', 'email' => 'rina@example.com',
        'password' => 'kursijatiku-1', 'password_confirmation' => 'kursijatiku-2',
    ]);
    $response->assertRedirect('http://localhost/en/account/register?return=/checkout')
        ->assertSessionHasErrors(['password_confirmation' => "The two passwords don't match."], null, 'register')
        ->assertSessionDoesntHaveErrors(['password'], null, 'register');

    // Even where a theme or an old link lands back on /login.
    foreach (['/en/account/register?return=/checkout', '/en/account/login'] as $url) {
        $html = (string) $this->get($url)->assertOk()->getContent();
        $login = authPanel($html, 'login');
        $register = authPanel($html, 'register');

        expect($html)->toMatch('/id="account-tab-register"[^>]*aria-selected="true"/')
            ->and($html)->toMatch('/id="account-panel-login"[^>]*hidden/')
            ->and($html)->not->toMatch('/id="account-panel-register"[^>]*hidden/')
            ->and(substr_count($html, 'class="account-field__error"'))->toBe(1)
            ->and($register)->toMatch('/name="password_confirmation"[^>]*aria-invalid="true"/')
            ->and(Str::after($register, 'name="password_confirmation"'))->toContain('The two passwords don&#039;t match.')
            ->and($register)->not->toMatch('/name="password"[^>]*aria-invalid/')
            ->and($register)->toContain('value="Rina Wijaya"')->toContain('value="rina@example.com"')
            ->and($register)->not->toContain('kursijatiku')
            ->and($login)->not->toContain('rina@example.com')
            ->and($login)->not->toContain('aria-invalid');
        // The errors are shown once: the next page has none.
        $this->get('/en/account/register')->assertDontSee('class="account-field__error"', false);
        $this->get('/en/account/login?return=/checkout');
        $this->from('/en/account/login?return=/checkout')->post('/en/account/register', [
            'name' => 'Rina Wijaya', 'email' => 'rina@example.com',
            'password' => 'kursijatiku-1', 'password_confirmation' => 'kursijatiku-2',
        ]);
    }
});

it('creates the account once the passwords match', function () {
    $this->from('/account/login')->post('/account/register', [
        'name' => 'Rina Wijaya', 'email' => 'rina@example.com',
        'password' => 'kursijatiku-1', 'password_confirmation' => 'kursijatiku-1',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(User::where('email', 'rina@example.com')->exists())->toBeTrue();
});

it('keeps a wrong sign-in password on the Sign in tab only, even sent from the Register address', function () {
    siteUser();
    $this->from('/en/account/register')->post('/en/account/login', ['email' => 'ana@example.com', 'password' => 'not-the-password'])
        ->assertRedirect('/en/account/register')->assertSessionHasErrors('auth');

    $html = (string) $this->get('/en/account/register')->assertOk()->getContent();
    expect($html)->toMatch('/id="account-tab-login"[^>]*aria-selected="true"/')
        ->and($html)->toMatch('/id="account-panel-register"[^>]*hidden/')
        ->and($html)->toContain('account-message--error')
        ->and(authPanel($html, 'login'))->toContain('value="ana@example.com"')
        ->and(authPanel($html, 'register'))->not->toContain('ana@example.com')
        ->and(authPanel($html, 'register'))->not->toContain('aria-invalid');
});

it('shows a sign-in field error under the Sign in form only', function () {
    $this->from('/account/register')->post('/account/login', ['email' => 'not-an-email', 'password' => 'x'])->assertSessionHasErrors('email');

    $html = (string) $this->get('/account/register')->getContent();
    expect($html)->toMatch('/id="account-tab-login"[^>]*aria-selected="true"/')
        ->and(substr_count($html, 'id="account-error-email"'))->toBe(1)
        ->and(authPanel($html, 'login'))->toContain('id="account-error-email"');
});

it('says the passwords don\'t match under Confirm password in Indonesian too', function () {
    $this->from('/account/login')->post('/account/register', [
        'name' => 'Rina', 'email' => 'rina@example.com', 'password' => 'kursijatiku-1', 'password_confirmation' => 'beda',
    ])->assertRedirect('http://localhost/account/register');

    $html = (string) $this->get('/account/register')->getContent();
    expect(Str::after(authPanel($html, 'register'), 'name="password_confirmation"'))->toContain('Kedua kata sandi tidak sama.')
        ->and($html)->toMatch('/id="account-tab-register"[^>]*aria-selected="true"/');
});

it('keeps the password\'s own problems under the password, and the mismatch under its confirmation', function () {
    $this->from('/account/register')->post('/account/register', [
        'name' => 'Rina', 'email' => 'rina@example.com', 'password' => 'short', 'password_confirmation' => 'other',
    ]);
    $bag = session('errors')->getBag('register');

    expect($bag->get('password'))->not->toBeEmpty()->not->toContain('Kedua kata sandi tidak sama.')
        ->and($bag->get('password_confirmation'))->toBe(['Kedua kata sandi tidak sama.']);
});

it('opens the Sign in tab when the registration form is closed, whatever the errors', function () {
    accountSettings(['registration' => false]);

    $this->get('/en/account/login')->assertOk()->assertDontSee('account-panel-register', false);
});

it('lets a theme add a line above the forms without copying the page', function () {
    $this->get('/en/account/login')->assertOk();
    expect(view()->exists('account::auth.intro'))->toBeTrue();
});

it('puts the mismatch under Confirm password on the reset and change-password forms too', function () {
    $user = siteUser();
    $token = Password::broker()->createToken($user);
    $this->from('/account/reset-password/'.$token)->post('/account/reset-password', ['token' => $token, 'email' => 'ana@example.com', 'password' => 'kursijatiku-1', 'password_confirmation' => 'kursijatiku-2'])
        ->assertSessionHasErrors(['password_confirmation' => 'Kedua kata sandi tidak sama.'])->assertSessionDoesntHaveErrors('password');

    $this->actingAs($user, 'account')->from('/account/profile')
        ->put('/account/profile/password', ['current_password' => 'secret-pass', 'password' => 'kursijatiku-1', 'password_confirmation' => 'kursijatiku-2'])
        ->assertSessionHasErrors('password_confirmation', errorBag: 'password');
    expect(Str::after((string) $this->get('/account/profile')->getContent(), 'name="password_confirmation"'))
        ->toStartWith(' aria-invalid="true"')->toContain('Kedua kata sandi tidak sama.');
});

it('scrolls the first invalid field with its message into the middle of the screen', function () {
    $this->from('/account/login')->post('/account/register', ['name' => 'Rina', 'email' => 'rina@example.com', 'password' => 'kursijatiku-1', 'password_confirmation' => 'x']);

    $this->get('/account/register')->assertSee('first.focus({ preventScroll: true });', false)
        ->assertSee("scrollIntoView({ block: 'center', behavior: 'instant' })", false);
});
