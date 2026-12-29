<?php

declare(strict_types=1);

namespace Sunrice\Account\Http\Controllers\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sunrice\Account\Auth\Actions\RegisterAccount;
use Sunrice\Account\Auth\Actions\SendVerificationLink;
use Sunrice\Account\Auth\SiteGuard;
use Sunrice\Account\Auth\Throttle;
use Sunrice\Account\Auth\VerificationProof;
use Sunrice\Account\Events\SignedIn;
use Sunrice\Account\Routing\AccountRoutes;
use Sunrice\Account\Routing\AuthPortal;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Account\View\FormErrors;
use Sunrice\Admin\Security\Captcha;

/** Creating an account with the form (the sign-in page's second tab), while the portal allows it. */
final class RegisterController
{
    public function show(Request $request): View|RedirectResponse
    {
        if (! AuthPortal::allows('registrationForm', AuthPortal::current($request))) {
            return redirect()->to(AccountRoutes::url('sunrice.account.login'))->with('account.status', __('account::auth.register.closed'));
        }

        return AuthPage::view($request, 'register');
    }

    public function check(Request $request): JsonResponse
    {
        abort_unless(EmailFirst::enabled() && AuthPortal::allows('registrationForm', AuthPortal::current($request)), 404);
        $redirect = EmailFirst::registration($request);

        return response()->json(['redirect' => $redirect?->getTargetUrl()]);
    }

    public function store(Request $request, AccountSettings $settings, RegisterAccount $register, SendVerificationLink $verification, VerificationProof $proof): RedirectResponse
    {
        abort_unless(AuthPortal::allows('registrationForm', AuthPortal::current($request)), 404);
        try {
            if (EmailFirst::enabled() && ($redirect = EmailFirst::registration($request)) !== null) {
                return $redirect;
            }

            // 5 accounts an hour from one address.
            Throttle::check('register', $request, '', 1000, 5);
            if (! app(Captcha::class)->passes($request)) {
                throw ValidationException::withMessages(['captcha' => __('account::auth.captcha')]);
            }
            Throttle::hit('register', $request, '', 3600);

            $user = $register->handle($request->only(['name', 'email', 'phone', 'password', 'password_confirmation', 'accepts_marketing', 'terms', 'fields']), app()->getLocale());
        } catch (ValidationException $e) {
            // Back to the registration tab, its errors in its own bag: the sign-in form beside it has
            // the same field names, and "back" is often the sign-in address (the tabs switch in place).
            throw $e->errorBag(FormErrors::REGISTER)->redirectTo(self::formUrl($request));
        }
        if ($user === null || $settings->verifyEmail) {
            // This browser knows the new account's password: its link, opened here, verifies in one click.
            $proof->passwordGiven($user);
        }
        if ($user === null) {
            return redirect()->to(AccountRoutes::url('sunrice.account.login'))->with('account.status', __('account::auth.register.check_email'));
        }

        if ($settings->verifyEmail) {
            // The same answer as for a taken email: the link signs the account in.
            $verification->handle($user, app()->getLocale());

            return redirect()->to(AccountRoutes::url('sunrice.account.login'))->with('account.status', __('account::auth.register.check_email'));
        }
        SiteGuard::get()->login($user);
        $request->session()->regenerate();
        event(new SignedIn($user, 'registration'));

        // Where they were going (a checkout), else the "after signing in" page, else My Account.
        return redirect()->to(Redirects::afterSignIn($request))->with('account.status', __('account::auth.register.welcome'));
    }

    /**
     * The registration tab's address, with the query of the sign-in page the form was sent from
     * (`?return=/checkout`), so its links keep it.
     */
    private static function formUrl(Request $request): string
    {
        $url = AccountRoutes::url('sunrice.account.register');
        $previous = (string) url()->previous();
        $path = parse_url($previous, PHP_URL_PATH);
        $query = parse_url($previous, PHP_URL_QUERY);
        $pages = array_map(fn (string $name): mixed => parse_url(AccountRoutes::url($name), PHP_URL_PATH), ['sunrice.account.login', 'sunrice.account.register']);

        return is_string($query) && $query !== '' && Redirects::onThisSite($request, $previous) && in_array($path, $pages, true) ? $url.'?'.$query : $url;
    }
}
