<?php

declare(strict_types=1);

namespace Sunrice\Account\Http\Controllers\Auth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Sunrice\Account\Auth\Actions\SignInWithGoogle;
use Sunrice\Account\Auth\Google;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Routing\AccountRoutes;
use Sunrice\Account\Routing\AuthPortal;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Account\Support\Locales;
use Sunrice\Account\View\FormErrors;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/** Signing in with Google: off to Google, and back on one fixed callback URL. */
final class GoogleController
{
    private const SESSION = 'account.google';

    private const LEGACY_LOCALE = 'account.google_locale';

    public function redirect(Request $request): SymfonyRedirect
    {
        abort_unless(Google::available(), 404);
        $response = Google::driver()->redirect();
        $request->session()->forget(self::LEGACY_LOCALE);
        $request->session()->put(self::SESSION, [
            'locale' => app()->getLocale(),
            'portal' => AuthPortal::current($request),
            'state' => $request->session()->get('state'),
        ]);

        return $response;
    }

    public function callback(Request $request, SignInWithGoogle $signIn): RedirectResponse
    {
        abort_unless(Google::available(), 404);
        $stored = $request->session()->pull(self::SESSION);
        $legacyLocale = $request->session()->pull(self::LEGACY_LOCALE);
        $lang = is_array($stored) ? ($stored['locale'] ?? null) : $legacyLocale;
        $locale = is_string($lang) && Locales::has($lang) ? $lang : Locales::default();
        app()->setLocale($locale);

        $portal = is_array($stored) ? ($stored['portal'] ?? null) : null;
        $knownPortal = $portal === null || (is_string($portal) && AuthPortal::exists($portal));
        $portal = $knownPortal && is_string($portal) ? $portal : null;
        $login = AccountRoutes::url('sunrice.account.login', portal: $portal);
        // Bind the portal to the state issued by this Accounts redirect. Socialite
        // still validates its own session state when retrieving the Google user.
        $state = is_array($stored) ? ($stored['state'] ?? null) : (is_string($legacyLocale) ? $request->session()->get('state') : null);
        $provided = $request->query('state');
        if (! $knownPortal || ! is_string($state) || $state === '' || ! is_string($provided) || ! hash_equals($state, $provided)) {
            return redirect()->to($login)->withErrors([FormErrors::FORM => __('account::auth.google.failed')]);
        }

        try {
            $google = Google::driver()->user();
        } catch (Throwable) {
            return redirect()->to($login)->withErrors([FormErrors::FORM => __('account::auth.google.failed')]);
        }

        $result = $signIn->handle($google, $locale, AuthPortal::allows('registrationByGoogle', $portal));
        if (is_string($result)) {
            return redirect()->to($login)->withErrors([FormErrors::FORM => __('account::auth.google.'.$result)]);
        }
        if ($portal !== null) {
            $request->attributes->set(AuthPortal::PARAMETER, $portal);
        }
        $request->session()->regenerate();

        $to = redirect()->to(Redirects::afterSignIn($request));
        // Its address was changed to one Google doesn't vouch for: say what is left to do.
        $email = app(AccountSettings::class)->verifyEmail && $result instanceof Model && ! Verification::verified($result) ? $result->getAttribute('email') : null;

        return is_string($email) ? $to->with('account.status', __('account::auth.verify.unproven', ['email' => $email])) : $to;
    }
}
