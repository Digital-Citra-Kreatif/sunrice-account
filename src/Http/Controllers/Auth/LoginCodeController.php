<?php

declare(strict_types=1);

namespace Sunrice\Account\Http\Controllers\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sunrice\Account\Auth\Actions\CreateProvenAccount;
use Sunrice\Account\Auth\Actions\VerifyEmail;
use Sunrice\Account\Auth\GoogleLinks;
use Sunrice\Account\Auth\LoginCodes;
use Sunrice\Account\Auth\SignInHandoff;
use Sunrice\Account\Auth\SiteGuard;
use Sunrice\Account\Auth\Throttle;
use Sunrice\Account\Auth\Users;
use Sunrice\Account\Events\SignedIn;
use Sunrice\Account\Routing\AccountRoutes;
use Sunrice\Account\Routing\AuthPortal;
use Sunrice\Account\Support\FieldNames;
use Sunrice\Account\View\Layout;
use Sunrice\Admin\Security\AccountGuard;
use Sunrice\Admin\Security\Captcha;

/**
 * Signing in with an emailed code: ask for one, then enter it. The code
 * proves the email, so it verifies an unverified one.
 *
 * Checking a code is safe against parallel requests of one session: the
 * route blocks on the session (one check at a time, `->block()`), the
 * code's tries and its use are counted atomically (LoginCodes), and a
 * double tap's second request, finding its sibling signed in with the same
 * code, follows it into the signed-in session (SignInHandoff) instead of
 * answering "incorrect" with the old session's cookie.
 */
final class LoginCodeController
{
    private const SESSION = 'account.code_email';

    /** Whether "Keep me signed in" was ticked when the code was asked for. */
    private const REMEMBER = 'account.code_remember';

    private const PORTAL = 'account.code_portal';

    public function send(Request $request, LoginCodes $codes): RedirectResponse
    {
        abort_unless($codes->available(), 404);
        $request->validate(['email' => ['required', 'string', 'email', 'max:190']], FieldNames::messages());
        $email = Users::normalizeEmail($request->string('email')->toString());
        // 1 a minute per email (and IP), 10 per 10 minutes per IP.
        Throttle::check('code', $request, $email, 1, 10);
        // And 5 an hour for one email from any IP: nobody can flood an inbox, or keep replacing its code.
        Throttle::account('code-mail', $email, 5, 3600);
        Throttle::hit('code', $request, $email, 60, 600);
        Throttle::account('code-mail', $email, 5, 3600, hit: true);
        if (! app(Captcha::class)->passes($request)) {
            return back()->withInput($request->only('email', 'remember'))->withErrors(['captcha' => __('account::auth.captcha')]);
        }

        $portal = AuthPortal::current($request);
        $open = AuthPortal::allows('registrationByCode', $portal);

        // A code for every address that may come in: an account's (staff aside, while the site shares
        // the admin's guard), and while visitors can register, any other, whose account the right code makes.
        $user = Users::findByEmail($email);
        if ($user !== null ? ! SiteGuard::refusesStaff($user) : $open) {
            $codes->send($email, $request, app()->getLocale(), ['portal' => $portal]);
        } else {
            $codes->forget($request);
        }
        $request->session()->put(self::SESSION, $email);
        $request->session()->put(self::PORTAL, $portal);
        $request->session()->put(self::REMEMBER, $request->boolean('remember'));

        // The same answer for every email.
        return redirect()->to(AccountRoutes::url('sunrice.account.code'))->with('account.status', __($open ? 'account::auth.code.sent_open' : 'account::auth.code.sent', ['email' => $email]));
    }

    public function show(Request $request, LoginCodes $codes): View|RedirectResponse
    {
        abort_unless($codes->available(), 404);
        $email = $request->session()->get(self::SESSION);
        $portal = AuthPortal::current($request);
        if (! is_string($email) || $request->session()->get(self::PORTAL) !== $portal) {
            return redirect()->to(AccountRoutes::url('sunrice.account.login'));
        }

        return view(Layout::view('auth.code'), [
            'email' => $email,
            // While visitors can register, every address gets a code: say so plainly.
            'open' => AuthPortal::allows('registrationByCode', $portal),
            'remember' => (bool) $request->session()->get(self::REMEMBER, false),
            'seoTitle' => __('account::auth.code.title'),
        ]);
    }

    public function consume(Request $request, LoginCodes $codes, VerifyEmail $verify, CreateProvenAccount $create, AccountGuard $accounts): RedirectResponse
    {
        abort_unless($codes->available(), 404);
        $request->validate(['code' => ['required', 'string', 'max:20']], FieldNames::messages());
        $email = $request->session()->get(self::SESSION);
        // On top of the codes' own limits: 10 tries per 10 minutes per email + IP, 30 per IP.
        Throttle::check('code-check', $request, is_string($email) ? $email : '', 10, 30);
        Throttle::hit('code-check', $request, is_string($email) ? $email : '', 600);

        // One answer for every failure (wrong, expired, used up, too many tries, no code sent): an
        // address that got no code can't be told apart from a mistyped one.
        $incorrect = ValidationException::withMessages(['code' => __('account::auth.code.incorrect')]);
        $typed = $request->string('code')->toString();
        $proof = 'code|'.(preg_replace('/\D/', '', $typed) ?? '');
        $pending = $codes->pending($request);
        $portal = AuthPortal::current($request);
        if ($pending === null || $pending['email'] !== $email || ($pending['data']['portal'] ?? null) !== $portal) {
            // A double tap's second request: its sibling signed in with this code and ended the code.
            return SignInHandoff::follow($request, $proof) ?? throw $incorrect;
        }
        $refused = $codes->consume($typed, $request);
        if ($refused === 'used') {
            return SignInHandoff::follow($request, $proof) ?? throw $incorrect;
        }
        if ($refused !== null) {
            throw $incorrect;
        }
        $user = Users::findByEmail($pending['email']);
        $googleEnded = false;
        if ($user !== null && (SiteGuard::refusesStaff($user) || $accounts->isLocked($user))) {
            throw $incorrect;
        }
        if ($user === null) {
            // A new address, proven: its account is made here, with nothing more to fill in.
            if (! AuthPortal::allows('registrationByCode', $portal)) {
                throw $incorrect;
            }
            $user = $create->handle($pending['email'], null, app()->getLocale());
            $method = 'registration';
        } else {
            // The code proves the address: an unverified account with it loses what someone else may have set.
            $googleEnded = GoogleLinks::hasOthers($user);
            $googleEnded = $verify->claim($user, app()->getLocale()) && $googleEnded;
            $method = 'code';
        }

        $remember = $request->boolean('remember');
        $from = $request->session()->getId();
        SignInHandoff::start($from, $proof);
        SiteGuard::get()->login($user, $remember);
        $request->session()->forget([self::SESSION, self::REMEMBER, self::PORTAL]);
        $request->session()->regenerate();
        event(new SignedIn($user, $method, $remember));

        $target = Redirects::afterSignIn($request);
        $status = match (true) {
            $method === 'registration' => __('account::auth.register.welcome'),
            $googleEnded => __('account::auth.verify.google_ended'),
            default => null,
        };
        SignInHandoff::finish($from, $proof, $user, $request->session()->getId(), $target, is_string($status) ? $status : null);
        $to = redirect()->to($target);

        return is_string($status) ? $to->with('account.status', $status) : $to;
    }
}
