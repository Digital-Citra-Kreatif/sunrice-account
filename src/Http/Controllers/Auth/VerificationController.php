<?php

declare(strict_types=1);

namespace Sunrice\Account\Http\Controllers\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Sunrice\Account\Auth\Actions\SendVerificationLink;
use Sunrice\Account\Auth\Actions\VerifyEmail;
use Sunrice\Account\Auth\LoginCodes;
use Sunrice\Account\Auth\SignInHandoff;
use Sunrice\Account\Auth\SignInTime;
use Sunrice\Account\Auth\SiteGuard;
use Sunrice\Account\Auth\Throttle;
use Sunrice\Account\Auth\Users;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Auth\VerificationProof;
use Sunrice\Account\Events\SignedIn;
use Sunrice\Account\Profiles\Models\Profile;
use Sunrice\Account\Routing\AccountRoutes;
use Sunrice\Account\Routing\AuthPortal;
use Sunrice\Account\Support\FieldNames;
use Sunrice\Account\Support\Locales;
use Sunrice\Account\View\Layout;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Security\Captcha;

/** Email verification: the link, and asking for a new one. */
final class VerificationController
{
    /**
     * Ask for a new link: a guest enters their email; a signed-in account
     * still to verify its own sees where the link went and can send it
     * again (a verified one goes to My Account). `?opened=1`: a guest who
     * opened a working link here, asked for the account's password.
     */
    public function show(Request $request, VerificationProof $proof): View|RedirectResponse
    {
        $user = SiteGuard::get()->user();
        $linked = $user === null && $request->boolean('opened') ? $proof->linked() : null;
        if ($linked !== null) {
            return $this->askPassword($linked);
        }
        if ($user !== null && Verification::verified($user)) {
            return redirect()->to(AccountRoutes::url('sunrice.account.dashboard'));
        }
        $email = $user?->getAttribute('email');

        return view(Layout::view('auth.verify'), [
            'seoTitle' => __('account::auth.verify.title'),
            'captcha' => app(Captcha::class)->widget(app()->getLocale()),
            // Signed in: the address the link goes to.
            'email' => is_string($email) ? $email : null,
        ]);
    }

    /** Sends a new link to an unverified account; the answer is the same for any email. */
    public function send(Request $request, SendVerificationLink $send): RedirectResponse
    {
        $own = SiteGuard::get()->user()?->getAttribute('email');
        if (is_string($own)) {
            $request->merge(['email' => $own]);
        }
        $request->validate(['email' => ['required', 'string', 'email', 'max:190']], FieldNames::messages());
        $email = $request->string('email')->toString();
        Throttle::check('verify', $request, $email, 3, 10);
        Throttle::hit('verify', $request, $email, 600);
        if (! app(Captcha::class)->passes($request)) {
            return back()->withInput($request->only('email'))->withErrors(['captcha' => __('account::auth.captcha')]);
        }
        $user = Users::findByEmail($email);
        if ($user !== null) {
            $send->handle($user, app()->getLocale());
        }

        return back()->with('account.status', __('account::auth.verify.sent'));
    }

    /**
     * The link from the email, in the language it was sent in. It verifies
     * the address, and signs the account in, only where the account's
     * password was shown too: this browser is signed in as it, or was just
     * given its password (VerificationProof). Anywhere else (another
     * device, a mail scanner) it verifies nothing and asks for the password.
     * It never signs in over someone signed in, nor twice.
     */
    public function verify(Request $request, string $id, string $hash, VerifyEmail $verify, VerificationProof $proof, SignInTime $signIn): RedirectResponse
    {
        $lang = $request->string('lang')->toString();
        $locale = Locales::has($lang) ? $lang : Locales::default();
        app()->setLocale($locale);
        $signed = URL::hasValidSignature($request);
        $portal = $request->query('portal');
        if ($signed && is_string($portal) && AuthPortal::exists($portal)) {
            $request->attributes->set(AuthPortal::PARAMETER, $portal);
        }
        $user = $signed ? Users::model()::query()->find($id) : null;
        if (! $user instanceof Authenticatable || ! hash_equals(Verification::hash($user), $hash)) {
            // Expired, changed, or for an address the account no longer has: ask for a new one.
            return redirect()->to(AccountRoutes::url('sunrice.account.verification.notice', [], $locale))->with('account.error', __('account::auth.verify.invalid'));
        }

        $guard = SiteGuard::get();
        $current = $guard->user();
        if ($current !== null && ! $signIn->stands($request, $current)) {
            // Locked, or signed out everywhere since: over, as on every account page (Authenticate).
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $current = null;
        }
        $own = $current instanceof Model && $user->is($current);
        if ($current !== null && ! $own) {
            return redirect()->to(AccountRoutes::url('sunrice.account.dashboard', [], $locale))->with('account.error', __('account::auth.verify.other_account'));
        }

        $verifiedNow = ($own || $proof->hasPassword($user)) && $verify->handle($user, $locale);
        $key = 'verify|'.$id.'|'.$hash;
        if (! $verifiedNow && ($followed = SignInHandoff::follow($request, $key)) !== null) {
            // Opened twice at once in this browser: the other request signed in; go on with it.
            return $followed;
        }
        $done = __('account::auth.verify.done');
        if ($own) {
            $proof->forget();

            return redirect()->to(AccountRoutes::url('sunrice.account.dashboard', [], $locale))->with('account.status', $done);
        }

        // Where they were going when they registered: carried by the link (signed with it).
        $return = $request->query('return');
        $target = is_string($return) && $return !== '' ? Redirects::siteUrl($request, $return) : null;
        if (! Verification::verified($user)) {
            // However they sign in now, they go on there.
            if ($target !== null) {
                Redirects::setIntended($request, $target);
            }
            $proof->linkOpened($user, $request->integer('expires'));

            return redirect()->to(AccountRoutes::url('sunrice.account.verification.notice', ['opened' => 1], $locale));
        }
        $proof->forget();
        if (! $verifiedNow || SiteGuard::refusesStaff($user)) {
            // Opened again: verified already, and never a second way in.
            return redirect()->to(AccountRoutes::url('sunrice.account.login', [], $locale))->with('account.status', $done);
        }
        $from = $request->session()->getId();
        SignInHandoff::start($from, $key);
        $guard->login($user);
        $request->session()->regenerate();
        event(new SignedIn($user, 'verification'));

        // Else where this browser's session noted they were going, else My Account.
        $target ??= Redirects::intended($request) !== null ? Redirects::afterSignIn($request) : AccountRoutes::url('sunrice.account.dashboard', [], $locale);
        Redirects::clearIntended($request);
        SignInHandoff::finish($from, $key, $user, $request->session()->getId(), $target, is_string($done) ? $done : null);

        return redirect()->to($target)->with('account.status', $done);
    }

    /** The password, which the sign-in route checks; for who doesn't know it, a code or a new password. */
    private function askPassword(Model&Authenticatable $user): View
    {
        return view(Layout::view('auth.verify-password'), [
            'seoTitle' => __('account::auth.verify.password.title'),
            'email' => $user->getAttribute('email'),
            'hasPassword' => Profile::forUser($user)->password_set,
            'codes' => app(LoginCodes::class)->available(),
            'captcha' => app(Captcha::class)->widget(app()->getLocale()),
            // For staff told to use the admin's sign-in, while the site shares its guard.
            'adminLogin' => SiteGuard::sharesPanelGuard() ? url(app(Panel::class)->getPath().'/login') : null,
        ]);
    }
}
