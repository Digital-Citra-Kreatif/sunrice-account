<?php

declare(strict_types=1);

namespace Sunrice\Account\View;

use Illuminate\Contracts\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * How the account forms show their errors. A field's message shows under the field
 * (partials.field-error), tied to its input (partials.aria). A problem that isn't one field's is
 * reported under the `auth` key (a wrong password, too many attempts, an unverified email, Google
 * refusing) or `captcha`, and shows once above the form (partials.messages), without marking any
 * field. From `sunrice-account.errors.summary_from` failing fields (3) a short summary shows there
 * too; with fewer, the fields' own messages are enough.
 *
 * @api
 */
final class FormErrors
{
    /** The error key of a problem with the whole form rather than one field. */
    public const string FORM = 'auth';

    /**
     * The error bag of the registration form. The sign-in page holds two forms with the same field
     * names (email, password): the registration form's errors go to this bag, so they never show
     * in the sign-in form (whose errors stay in the default bag), and the page opens its tab.
     */
    public const string REGISTER = 'register';

    /** The keys shown above the form, in this order. */
    public const array FORM_KEYS = [self::FORM, 'captcha'];

    /** The id of a field's message, for its input's aria-describedby: `account-error-email`, `account-error-fields-size-`. */
    public static function id(string $name): string
    {
        return 'account-error-'.str_replace(['[', ']', '.'], '-', $name);
    }

    /** The field's message to show under it, or null. */
    public static function field(ViewErrorBag $errors, string $name, string $bag = 'default'): ?string
    {
        if (in_array($name, self::FORM_KEYS, true)) {
            return null;
        }
        $message = $errors->getBag($bag)->first($name);

        return $message === '' ? null : $message;
    }

    /**
     * What to show above the form: a form-level problem, else a summary from enough failing fields,
     * else null.
     *
     * @return array{message: string, summary: bool}|null
     */
    public static function banner(ViewErrorBag $errors): ?array
    {
        $bags = $errors->getBags();
        foreach (self::FORM_KEYS as $key) {
            foreach ($bags as $bag) {
                if ($bag->has($key)) {
                    return ['message' => $bag->first($key), 'summary' => false];
                }
            }
        }

        $from = self::summaryFrom();
        $failing = array_sum(array_map(fn (MessageBag $bag): int => count($bag->keys()), $bags));

        return $from !== null && $failing >= $from
            ? ['message' => self::line('account::auth.check_fields'), 'summary' => true]
            : null;
    }

    /**
     * The sign-in page's tab to open: the one whose form came back with errors, else `$tab` (the
     * address's: /login or /register). A redirect back can land on either address (the tabs switch
     * in place), so the errors, not the address, say which form was sent.
     *
     * @param  'login'|'register'  $tab
     * @return 'login'|'register'
     */
    public static function tab(ViewErrorBag $errors, string $tab): string
    {
        if ($errors->getBag(self::REGISTER)->isNotEmpty()) {
            return 'register';
        }

        return $errors->getBag('default')->isNotEmpty() ? 'login' : $tab;
    }

    /**
     * The value a field of the sign-in page's form `$form` ('login' or 'register') had when it came
     * back with errors: the input kept belongs to the form that was sent, so an email typed to
     * register never fills the sign-in form, and the other way round. Never use it for passwords.
     *
     * @param  'login'|'register'  $form
     */
    public static function old(ViewErrorBag $errors, string $form, string $key, ?string $default = null): mixed
    {
        $sent = $errors->getBag(self::REGISTER)->isNotEmpty() ? 'register' : 'login';

        return $sent === $form ? old($key, $default) : $default;
    }

    /**
     * Whether the registration came back because its email already has an account
     * (`revealExistingEmail`): the form then shows partials.email-taken, with its links, under the email.
     */
    public static function emailTaken(ViewErrorBag $errors): bool
    {
        return $errors->getBag(self::REGISTER)->first('email') === self::line('account::auth.register.taken');
    }

    /** Whether the page has any error to focus. */
    public static function any(ViewErrorBag $errors): bool
    {
        foreach ($errors->getBags() as $bag) {
            if ($bag->isNotEmpty()) {
                return true;
            }
        }

        return false;
    }

    /** From how many failing fields the summary shows (config sunrice-account.errors.summary_from); null: never. */
    public static function summaryFrom(): ?int
    {
        $from = config('sunrice-account.errors.summary_from', 3);

        return is_int($from) && $from > 0 ? $from : null;
    }

    private static function line(string $key): string
    {
        $line = __($key);

        return is_string($line) ? $line : $key;
    }
}
