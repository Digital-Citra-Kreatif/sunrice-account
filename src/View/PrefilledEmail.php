<?php

declare(strict_types=1);

namespace Sunrice\Account\View;

use Illuminate\Http\Request;

/**
 * An email address given in a page's query (`?email=`) to fill in its form: the sign-in tab and the
 * forgot-password page read it, and the links of "This email already has an account"
 * (partials.email-taken) carry it there.
 *
 * @api
 */
final class PrefilledEmail
{
    /** The query's email, trimmed; '' when there is none or it isn't an email address. */
    public static function from(Request $request): string
    {
        $email = $request->query('email');
        if (! is_string($email)) {
            return '';
        }
        $email = trim($email);

        return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '';
    }
}
