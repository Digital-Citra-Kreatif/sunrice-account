<?php

declare(strict_types=1);

namespace Sunrice\Account\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sunrice\Account\Auth\Throttle;
use Sunrice\Account\Auth\Users;
use Sunrice\Account\Routing\AccountRoutes;
use Sunrice\Account\Routing\AuthPortal;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Account\Support\FieldNames;

/** Optional guest email lookup. The result selects a form, never a signed-in identity. */
final class EmailFirst
{
    public static function enabled(): bool
    {
        return config('sunrice-account.email_first_login') === true;
    }

    public static function canDisclose(Request $request): bool
    {
        return self::enabled() && app(AccountSettings::class)->revealExistingEmail
            && AuthPortal::allows('registrationForm', AuthPortal::current($request));
    }

    public static function key(Request $request, string $form): string
    {
        return 'account.email_first.'.(AuthPortal::current($request) ?? '_').'.'.$form;
    }

    public static function login(Request $request): RedirectResponse
    {
        try {
            $email = self::email($request);
        } catch (ValidationException $e) {
            throw $e->errorBag('continue')->redirectTo(AccountRoutes::url('sunrice.account.login'));
        }

        if (self::canDisclose($request) && Users::findByEmail($email) === null) {
            return redirect()->to(AccountRoutes::url('sunrice.account.register'))
                ->with(self::key($request, 'register'), $email)
                ->with('account.status', __('account::auth.login.unknown'));
        }

        return redirect()->to(AccountRoutes::url('sunrice.account.login'))->with(self::key($request, 'login'), $email);
    }

    /** Both the live check and a direct form submission use the same limit and redirect. */
    public static function registration(Request $request): ?RedirectResponse
    {
        $email = self::email($request);
        if (Users::findByEmail($email) === null) {
            return null;
        }

        return redirect()->to(AccountRoutes::url('sunrice.account.login'))
            ->with(self::key($request, 'login'), $email)
            ->with('account.status', __('account::auth.register.existing_login'));
    }

    private static function email(Request $request): string
    {
        $request->validate(['email' => ['bail', 'required', 'string', 'max:190', 'email']], FieldNames::messages());
        $email = Users::normalizeEmail($request->string('email')->toString());
        Throttle::check('email-first', $request, $email, 6, 20);
        Throttle::hit('email-first', $request, $email);

        return $email;
    }
}
