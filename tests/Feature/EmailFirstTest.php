<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;

it('keeps the combined forms and disables email lookup by default', function () {
    expect(config('sunrice-account.email_first_login'))->toBeFalse();
    accountSettings(['revealExistingEmail' => true]);
    $this->get('/account/login')->assertSee('autocomplete="current-password"', false)->assertDontSee('data-check-email');
    $this->post('/account/register/email', ['email' => 'ana@example.com'])->assertNotFound();
});

describe('email-first sign-in', function () {
    beforeEach(function () {
        config(['sunrice-account.email_first_login' => true]);
        Notification::fake();
    });

    it('keeps both addresses private without disclosure consent', function () {
        siteUser();
        $this->get('/account/register')->assertDontSee('data-check-email');
        foreach (['ana@example.com', 'new@example.com'] as $email) {
            $this->post('/account/login', compact('email'))->assertRedirect('/account/login')->assertSessionMissing('account.status');
            $this->get('/account/login')->assertSee('autocomplete="current-password"', false);
            $this->postJson('/account/register/email', compact('email'))->assertNotFound();
            $this->post('/account/register/email', compact('email'))->assertNotFound();
            $this->post('/account/register', compact('email'))->assertRedirect('/account/register')
                ->assertSessionHasErrorsIn('register', 'password');
        }
        Notification::assertNothingSent();
    });

    it('asks only for email and keeps the locale, portal and destination through password sign-in', function () {
        $user = siteUser();
        $path = '/en/account/portal/store/login';
        $this->get($path.'?return=/checkout')->assertSee('Continue')->assertDontSee('type="password"', false);
        $this->post($path, ['email' => ' ANA@example.com '])->assertRedirect($path);
        $this->get($path)->assertSee('value="ana@example.com"', false)->assertSee('autocomplete="current-password"', false)
            ->assertSee($path.'/code');
        $this->assertGuest('account');
        Notification::assertNothingSent();
        $this->post($path, ['email' => $user->email, 'password' => 'secret-pass'])->assertRedirect('/checkout');
        $this->assertAuthenticatedAs($user, 'account');
        $this->assertGuest('web');
    });

    it('hands off an editable email once and allows correction before registration', function () {
        accountSettings(['revealExistingEmail' => true]);
        $this->post('/account/login', ['email' => 'NEW@example.com'])->assertRedirect('/account/register');
        $this->get('/account/register')->assertSee('Email ini belum terdaftar. Silakan buat akun.')
            ->assertSee('value="new@example.com"', false)->assertSee('data-check-email');
        $this->postJson('/account/register/email', ['email' => 'other@example.com'])->assertExactJson(['redirect' => null]);
        $this->post('/account/register', [
            'name' => 'Rina', 'email' => 'other@example.com',
            'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertRedirect('/account/login');
        $this->assertDatabaseHas('users', ['email' => 'other@example.com', 'email_verified_at' => null]);
        $this->assertGuest('account');
    });

    it('returns existing addresses to sign-in on live check and direct submission', function () {
        accountSettings(['revealExistingEmail' => true]);
        siteUser();
        $this->postJson('/account/register/email', ['email' => 'ANA@example.com'])
            ->assertExactJson(['redirect' => url('/account/login')]);
        $this->get('/account/login')->assertSee('Email ini sudah terdaftar. Silakan masuk.')->assertSee('ana@example.com');
        $this->post('/account/register', ['email' => 'ana@example.com', 'password' => 'wrong'])
            ->assertRedirect('/account/login')->assertSessionMissing('_old_input');
        $this->get('/account/login')->assertSee('Email ini sudah terdaftar. Silakan masuk.')
            ->assertSee('autocomplete="current-password"', false);
        $this->get('/account/login')->assertDontSee('ana@example.com')->assertSee('Lanjutkan');
        $this->assertGuest('account');
        Notification::assertNothingSent();
    });

    it('respects closed registration globally and per portal', function () {
        accountSettings(['revealExistingEmail' => true]);
        foreach (['/account/portal/members', '/account'] as $path) {
            if ($path === '/account') {
                accountSettings(['registration' => false]);
            }
            $this->post($path.'/register/email', ['email' => 'ana@example.com'])->assertNotFound();
            $this->post($path.'/login', ['email' => 'ana@example.com'])->assertRedirect($path.'/login');
            $this->get($path.'/login')->assertSee('autocomplete="current-password"', false)->assertDontSee('belum terdaftar');
        }
    });

    it('validates email and limits lookups across both forms', function () {
        accountSettings(['revealExistingEmail' => true]);
        foreach (['', 'invalid', ['x'], str_repeat('x', 190).'@example.com'] as $email) {
            $this->postJson('/account/login', compact('email'))->assertJsonValidationErrors('email');
        }
        foreach (range(1, 6) as $i) {
            $this->postJson('/account/register/email', ['email' => 'ana@example.com'])->assertOk();
        }
        $this->postJson('/account/login', ['email' => 'ANA@example.com'])->assertJsonValidationErrors('auth');
        $this->travel(61)->seconds();
        foreach (range(1, 20) as $i) {
            $this->postJson('/account/register/email', ['email' => "user$i@example.com"])->assertOk();
        }
        $this->postJson('/account/login', ['email' => 'new@example.com'])->assertJsonValidationErrors('auth');
    });
});
