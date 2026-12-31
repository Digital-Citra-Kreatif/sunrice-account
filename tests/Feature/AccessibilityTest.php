<?php

declare(strict_types=1);
use Sunrice\Account\Facades\Account;

it('ties each error to its input, and announces them once', function () {
    $html = (string) $this->from('/account/register')->followingRedirects()
        ->post('/account/register', ['name' => '', 'email' => 'not-an-email', 'password' => 'x', 'password_confirmation' => 'y'])->getContent();

    expect($html)->toContain('name="name" aria-invalid="true" aria-describedby="account-error-name"')
        ->toContain('id="account-error-name"')
        ->toContain('aria-describedby="account-error-email"')
        ->and(substr_count($html, 'role="alert"'))->toBe(1);
});

it('marks the overview current on /account', function () {
    $this->actingAs(siteUser(), 'account')->get('/account')->assertOk()
        ->assertSee('href="http://localhost/account/overview" class="account-nav__link is-active"', false)->assertSee('aria-current="page"', false);
});

it('keeps profile guidance associated with invalid and optional fields', function () {
    Account::profileFields(fn () => [
        ['key' => 'shop_company', 'label' => 'Company', 'help' => 'Trading name', 'rules' => ['required']],
        ['key' => 'shop_opt', 'type' => 'checkbox', 'label' => 'Offers', 'help' => 'Weekly offers'],
    ]);
    $this->actingAs(siteUser(['email_verified_at' => null]), 'account');
    $this->get('/account/profile')->assertOk()
        ->assertSee('aria-describedby="account-help-email"', false)
        ->assertSee('id="account-help-email"', false)
        ->assertSee('aria-describedby="account-help-fields-shop_opt"', false);

    $this->from('/account/profile')->put('/account/profile', [
        'name' => 'Ana', 'email' => 'ana@example.com',
    ])->assertSessionHasErrors('fields.shop_company');
    $this->get('/account/profile')->assertOk()
        ->assertSee('aria-describedby="account-help-fields-shop_company account-error-fields-shop_company"', false)
        ->assertSee('id="account-help-fields-shop_company"', false)
        ->assertSee('aria-describedby="account-help-current-password"', false)
        ->assertSee('id="account-help-current-password"', false);
});

it('only shows the verification hint for the saved address', function (string $attempt) {
    $this->actingAs(siteUser(['email_verified_at' => null]), 'account')
        ->from('/account/profile')->put('/account/profile', ['name' => '', 'email' => $attempt])
        ->assertSessionHasErrors('name');
    $this->get('/account/profile')->assertOk()->assertDontSee('account-help-email', false);
})->with(['', 'changed@example.com']);
