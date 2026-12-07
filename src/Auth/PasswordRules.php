<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Sunrice\Account\Admin\Accounts;
use Sunrice\Admin\Auth\PasswordPolicy;

/**
 * The rules for a new password chosen on the site (registering, a reset
 * link, the profile page).
 *
 * Site accounts get a friendly policy: at least
 * `sunrice-account.passwords.min` characters (8, never fewer), not their
 * email address or name, and not in a known data leak (Have I Been Pwned,
 * by k-anonymity; `sunrice-account.passwords.uncompromised`). No upper or
 * lower case, number or symbol rules.
 *
 * Staff (users who open the admin, Accounts::isStaff) keep the panel's
 * PasswordPolicy (Settings → Security), whichever form they use.
 *
 *     'password' => ['required', 'string', 'max:255', 'confirmed', ...PasswordRules::rules($user)],
 *
 * @api
 */
final class PasswordRules
{
    /** Whether `$for` chooses a password by the panel's policy: it opens the admin. */
    public static function staff(?Authenticatable $for): bool
    {
        return $for !== null && Accounts::isStaff($for);
    }

    /**
     * The validation rules for a new password of `$for` (null: an account
     * that doesn't exist yet). On a form that also sends "email" and
     * "name", those are refused as the password too.
     *
     * @return list<ValidationRule|Rule>
     */
    public static function rules(?Authenticatable $for = null): array
    {
        return self::staff($for) ? PasswordPolicy::rules($for) : [new AccountPassword($for)];
    }

    /**
     * Shows the `confirmed` rule's message ("The two passwords don't match.") under the
     * password_confirmation field, where the typing went wrong, instead of under the password
     * (Laravel reports it on the field that carries the rule). Call before validate(); `confirmed`
     * must come before any rule object in the password's rules (they can add several messages).
     */
    public static function mismatchUnderConfirmation(ValidatorContract $validator): ValidatorContract
    {
        $validator->after(function (ValidatorContract $validator): void {
            $failed = $validator->failed()['password'] ?? null;
            if (! is_array($failed) || ! array_key_exists('Confirmed', $failed)) {
                return;
            }
            $errors = $validator->errors();
            $messages = $errors->get('password');
            // Each rule before `confirmed` added one message, in order.
            $mismatch = array_values($messages)[array_search('Confirmed', array_keys($failed), true)] ?? null;
            if (! is_string($mismatch)) {
                return;
            }
            $errors->forget('password');
            foreach ($messages as $message) {
                if ($message !== $mismatch && is_string($message)) {
                    $errors->add('password', $message);
                }
            }
            $errors->add('password_confirmation', $mismatch);
        });

        return $validator;
    }

    /** The shortest password of a site account: `passwords.min`, at least 8. */
    public static function minLength(): int
    {
        $min = config('sunrice-account.passwords.min', 8);

        return max(8, is_numeric($min) ? (int) $min : 8);
    }

    /** Whether site accounts' passwords are checked against known data leaks. */
    public static function checksLeaks(): bool
    {
        return config('sunrice-account.passwords.uncompromised', true) !== false;
    }

    /**
     * What a site account's password lacks, keyed by rule ("min",
     * "personal", "leaked"), each with its message; empty when it passes.
     * The leak check runs last, only when the rest passes.
     *
     * @param  array<mixed>  $form  the form's other input: its "email" and "name" are refused too
     * @return array<string, string>
     */
    public static function problems(string $password, ?Authenticatable $for = null, array $form = [], ?bool $leaks = null): array
    {
        $problems = [];
        $min = self::minLength();
        if (mb_strlen($password) < $min) {
            $problems['min'] = self::line('account::auth.password.min', ['min' => $min]);
        }
        $typed = mb_strtolower(trim($password));
        foreach ([data_get($for, 'email'), data_get($for, 'name'), $form['email'] ?? null, $form['name'] ?? null] as $personal) {
            if (is_string($personal) && trim($personal) !== '' && mb_strtolower(trim($personal)) === $typed) {
                $problems['personal'] = self::line('account::auth.password.personal');
                break;
            }
        }
        if ($problems === [] && ($leaks ?? self::checksLeaks()) && app(LeakedPasswords::class)->leaked($password)) {
            $problems['leaked'] = self::line('account::auth.password.leaked');
        }

        return $problems;
    }

    /**
     * The short line under a new password field: "At least 8 characters."
     * for site accounts; the panel's rules for staff when strong passwords
     * are on.
     */
    public static function hint(?Authenticatable $for = null): string
    {
        if (self::staff($for)) {
            if (PasswordPolicy::strong()) {
                return self::line('account::auth.password.hint_staff', ['min' => PasswordPolicy::minLength()]);
            }

            return self::line('account::auth.password.hint', ['min' => PasswordPolicy::checklist()['min']]);
        }

        return self::line('account::auth.password.hint', ['min' => self::minLength()]);
    }

    /** @param  array<string, int|string>  $replace */
    private static function line(string $key, array $replace = []): string
    {
        $line = __($key, $replace);

        return is_string($line) ? $line : $key;
    }
}
