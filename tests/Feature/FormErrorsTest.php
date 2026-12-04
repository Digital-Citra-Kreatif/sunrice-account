<?php

declare(strict_types=1);

use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Sunrice\Account\View\FormErrors;

/** The sign-in form's part of the page after following a redirect back to it. */
function loginForm(string $html): string
{
    return Str::between($html, 'id="account-panel-login"', '</form>');
}

it('shows a wrong password once above the form, without marking the email field', function () {
    siteUser();

    $html = $this->from('/en/account/login')->followingRedirects()
        ->post('/en/account/login', ['email' => 'ana@example.com', 'password' => 'nope'])->getContent();

    expect($html)->toContain('class="account-message account-message--error" role="alert" id="account-form-error">These details don&#039;t match an account.</p>')
        ->and(substr_count($html, 'match an account'))->toBe(1)
        ->and(loginForm($html))->not->toContain('aria-invalid')->not->toContain('class="account-field__error"')
        ->and($html)->not->toContain('account-message--summary');
});

it('reports an unverified email and too many attempts as the form\'s problem', function () {
    accountSettings(['verifyEmail' => true]);
    siteUser(['email_verified_at' => null]);

    $this->post('/account/login', ['email' => 'ana@example.com', 'password' => 'secret-pass'])
        ->assertSessionHasErrors(FormErrors::FORM)->assertSessionDoesntHaveErrors('email');

    foreach (range(1, 5) as $i) {
        $this->post('/account/login', ['email' => 'ana@example.com', 'password' => 'nope']);
    }
    $this->post('/account/login', ['email' => 'ana@example.com', 'password' => 'nope'])->assertSessionDoesntHaveErrors('email');
    expect(session('errors')->first(FormErrors::FORM))->toContain('Terlalu banyak percobaan');
});

it('ties a field\'s message to its input, right under it, with no summary for one or two fields', function () {
    $html = $this->from('/en/account/forgot-password')->followingRedirects()
        ->post('/en/account/forgot-password', ['email' => 'not-an-email'])->getContent();

    expect($html)->toContain('aria-invalid="true" aria-describedby="account-error-email"')
        ->toContain('<span class="account-field__error" id="account-error-email">Enter an email address like name@example.com.</span>')
        ->not->toContain('class="account-message account-message--error')
        ->not->toContain('Some details need another look');
});

it('adds a short summary from three failing fields, as configured', function () {
    $post = fn () => $this->from('/en/account/register')->followingRedirects()
        ->post('/en/account/register', ['name' => '', 'email' => 'x', 'password' => '', 'password_confirmation' => ''])->getContent();

    expect($post())->toContain('account-message account-message--error account-message--summary')
        ->toContain('Some details need another look');

    config(['sunrice-account.errors.summary_from' => null]);
    expect($post())->not->toContain('account-message--summary');

    config(['sunrice-account.errors.summary_from' => 1]);
    $html = $this->from('/en/account/forgot-password')->followingRedirects()
        ->post('/en/account/forgot-password', ['email' => ''])->getContent();
    expect($html)->toContain('account-message--summary')->toContain('Enter your email address.');
});

it('keeps the captcha above the form', function () {
    expect(FormErrors::banner(new ViewErrorBag))->toBeNull();

    $errors = (new ViewErrorBag)->put('default', new MessageBag(['captcha' => 'Robot?', 'email' => 'Bad.']));
    expect(FormErrors::banner($errors))->toBe(['message' => 'Robot?', 'summary' => false])
        ->and(FormErrors::field($errors, 'captcha'))->toBeNull()
        ->and(FormErrors::field($errors, 'email'))->toBe('Bad.')
        ->and(FormErrors::id('fields[size]'))->toBe('account-error-fields-size-');
});

it('moves focus to the first invalid field with a few lines of script, only after errors and while on', function () {
    $this->get('/en/account/forgot-password')->assertDontSee('.account-form [aria-invalid="true"]', false);

    $post = fn () => $this->from('/en/account/forgot-password')->followingRedirects()->post('/en/account/forgot-password', ['email' => ''])->getContent();
    expect($post())->toContain('.account-form [aria-invalid="true"]');

    config(['sunrice-account.errors.focus_first_invalid' => false]);
    expect($post())->not->toContain('.account-form [aria-invalid="true"]')->toContain('aria-invalid="true"');
});

it('takes the field messages from its translations, which an app can override', function () {
    $this->post('/en/account/forgot-password', ['email' => '']);
    expect(session('errors')->first('email'))->toBe('Enter your email address.');

    app('translator')->addLines(['validation.email.required' => 'Your email, please.'], 'en', 'account');
    $this->post('/en/account/forgot-password', ['email' => '']);
    expect(session('errors')->first('email'))->toBe('Your email, please.');
});

it('styles errors, focus and the card spacing with tokens a theme can set', function () {
    $css = view('account::partials.styles')->render();

    foreach (['--account-danger:', '--account-danger-bg:', '--account-focus-ring:', '--account-focus-offset:', '--account-error-icon:',
        '--account-card-padding:', '--account-title-size:', '--account-title-gap:', '--account-intro-gap:', '--account-label-gap:',
        '--account-field-gap:', '--account-button-gap:', '--account-links-gap:'] as $token) {
        expect($css)->toContain($token);
    }
    expect($css)->toContain('.account-field__error::before')->toContain('.account-message--error::before')
        ->toContain('[aria-invalid="true"]')->toContain(':focus-visible');
});
