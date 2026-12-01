<?php

declare(strict_types=1);

namespace Sunrice\Account\Http\Controllers\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sunrice\Account\Auth\Actions\AuthenticateAccount;
use Sunrice\Account\Auth\Actions\SignOut;
use Sunrice\Account\Auth\Google;
use Sunrice\Account\Auth\LoginCodes;
use Sunrice\Account\Auth\SiteGuard;
use Sunrice\Account\Auth\Throttle;
use Sunrice\Account\Auth\Users;
use Sunrice\Account\Routing\AuthPortal;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Account\View\Layout;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Security\Captcha;

/** Signing in with a password, and signing out. */
final class LoginController
{
    public function show(Request $request): View
    {
        $portal = AuthPortal::current($request);

        return view(Layout::view('auth.login'), [
            'seoTitle' => __('account::auth.login.title'),
            'captcha' => app(Captcha::class)->widget(app()->getLocale()),
            'registration' => AuthPortal::allows('registrationForm', $portal),
            'codeRegistration' => AuthPortal::allows('registrationByCode', $portal),
            'codes' => app(LoginCodes::class)->available(),
            'google' => Google::available(),
            'verifyEmail' => app(AccountSettings::class)->verifyEmail,
            // For staff told to use the admin's sign-in, while the site shares its guard.
            'adminLogin' => SiteGuard::sharesPanelGuard() ? url(app(Panel::class)->getPath().'/login') : null,
        ]);
    }

    public function store(Request $request, AuthenticateAccount $authenticate): RedirectResponse
    {
        // Enter with only the email typed: that is asking for a code, while codes are on.
        if (! $request->filled('password') && app(LoginCodes::class)->available()) {
            return app(LoginCodeController::class)->send($request, app(LoginCodes::class));
        }
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $email = $request->string('email')->toString();
        Throttle::check('login', $request, $email, 5, 30);
        // And 20 wrong passwords an hour for one email from any IP, so many IPs can't guess on.
        Throttle::account('login', Users::normalizeEmail($email), 'email', 20, 3600);
        if (! app(Captcha::class)->passes($request)) {
            Throttle::hit('login', $request, $email);

            return back()->withInput($request->only('email', 'remember'))->withErrors(['captcha' => __('account::auth.captcha')]);
        }
        try {
            $authenticate->handle($email, $request->string('password')->toString(), $request->boolean('remember'));
        } catch (ValidationException $e) {
            Throttle::hit('login', $request, $email);
            Throttle::account('login', Users::normalizeEmail($email), 'email', 20, 3600, hit: true);

            throw $e;
        }
        Throttle::clear('login', $request, $email);
        $request->session()->regenerate();

        return redirect()->to(Redirects::afterSignIn($request));
    }

    /** Signs out of the site (and of the admin too while the site shares its guard: see SignOut). */
    public function destroy(Request $request, SignOut $signOut): RedirectResponse
    {
        $signOut->handle();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->to(Redirects::home());
    }
}
