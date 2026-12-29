<?php

declare(strict_types=1);

namespace Sunrice\Account\Http\Controllers\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Sunrice\Account\Auth\Google;
use Sunrice\Account\Auth\LoginCodes;
use Sunrice\Account\Auth\SiteGuard;
use Sunrice\Account\MyAccount\Fields;
use Sunrice\Account\Routing\AuthPortal;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Account\View\FormErrors;
use Sunrice\Account\View\Layout;
use Sunrice\Account\View\PrefilledEmail;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Security\Captcha;

/**
 * The sign-in page: signing in, and creating an account in a second tab while the portal has the
 * registration form. /login opens the first tab, /register the second; after a form came back with
 * errors, that form's tab (FormErrors::tab).
 */
final class AuthPage
{
    /** @param 'login'|'register' $tab */
    public static function view(Request $request, string $tab): View
    {
        $portal = AuthPortal::current($request);
        $settings = app(AccountSettings::class);
        $captcha = app(Captcha::class);
        $registration = AuthPortal::allows('registrationForm', $portal);
        $errors = $request->hasSession() ? $request->session()->get('errors') : null;
        // The tab of the form that came back with errors, whichever address it came back to.
        $errors = $errors instanceof ViewErrorBag ? $errors : new ViewErrorBag;
        $tab = $registration ? FormErrors::tab($errors, $tab) : 'login';
        // ?email= ("Sign in" under "This email already has an account"), or the email a registration
        // just found taken, so switching to the sign-in tab in place has it too.
        $loginEmail = PrefilledEmail::from($request);
        if ($loginEmail === '' && FormErrors::emailTaken($errors)) {
            $old = $request->old('email');
            $loginEmail = is_string($old) ? $old : '';
        }

        $emailFirst = EmailFirst::enabled();
        if ($emailFirst) {
            $loginEmail = $request->session()->get(EmailFirst::key($request, 'login'));
        }

        return view(Layout::view($emailFirst ? 'auth.email-first' : 'auth.login'), [
            'checkEmail' => EmailFirst::canDisclose($request),
            'registerEmail' => $emailFirst ? $request->session()->get(EmailFirst::key($request, 'register')) : null,
            'seoTitle' => __($tab === 'register' ? 'account::auth.register.title' : 'account::auth.login.title'),
            'tab' => $tab,
            'loginEmail' => $loginEmail === '' ? null : $loginEmail,
            // A widget for each form: the provider's script is added once.
            'captcha' => $captcha->widget(app()->getLocale()),
            'registerCaptcha' => $registration ? $captcha->widget(app()->getLocale()) : '',
            'registration' => $registration,
            'codeRegistration' => AuthPortal::allows('registrationByCode', $portal),
            'codes' => app(LoginCodes::class)->available(),
            'google' => Google::available(),
            'googleRegistration' => Google::available() && AuthPortal::allows('registrationByGoogle', $portal),
            'verifyEmail' => $settings->verifyEmail,
            // For staff told to use the admin's sign-in, while the site shares its guard.
            'adminLogin' => SiteGuard::sharesPanelGuard() ? url(app(Panel::class)->getPath().'/login') : null,
            'phone' => $settings->phone,
            'marketing' => $settings->marketingConsent,
            'termsUrl' => $settings->termsUrl,
            'fields' => $registration ? app(Fields::class)->registration() : [],
        ]);
    }
}
