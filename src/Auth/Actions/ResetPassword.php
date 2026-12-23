<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth\Actions;

use Illuminate\Auth\Passwords\PasswordBroker as LaravelPasswordBroker;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Sunrice\Account\Auth\GoogleLinks;
use Sunrice\Account\Auth\PasswordRules;
use Sunrice\Account\Auth\Passwords;
use Sunrice\Account\Auth\SignInTime;
use Sunrice\Account\Auth\Users;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Events\PasswordReset;
use Sunrice\Account\Profiles\Models\Profile;
use Sunrice\Account\Support\FieldNames;
use Sunrice\Account\Support\Input;

/**
 * Sets a new password with a reset link's token. The link proves the
 * email address, and a new remember token signs out "remember me" on
 * other devices.
 *
 * The link proves the email address too: an account not yet verified is
 * verified by it (VerifyEmail, so `Verified` fires).
 *
 * The link is checked before the password, so the password's rules (a site
 * account's, or the panel's policy for staff: PasswordRules) never tell
 * anyone without a working link which kind of account an address has.
 *
 * A link works once, even submitted twice at the same time: the reset runs
 * with the account's row locked, so the second request sees the token
 * already gone. That second request (a double tap) still answers as done
 * when the same link set the same password a moment ago, instead of
 * "this link is invalid" over a reset that worked.
 */
final class ResetPassword
{
    /** How long a used link still answers "done" to the same form sent again. */
    private const DONE_SECONDS = 120;

    /**
     * @param  array<array-key, mixed>  $input  token, email, password, password_confirmation
     * @return bool whether Google sign-ins of another address ended with the old password
     *
     * @throws ValidationException
     */
    public function handle(array $input): bool
    {
        $data = PasswordRules::mismatchUnderConfirmation(Validator::make($input, [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:255', 'confirmed'],
        ], FieldNames::messages(newPassword: true), FieldNames::all(newPassword: true)))->validate();

        // Whose password it is, by a link that works: else the same answer as a used or expired link.
        // Takes as long whether or not the address has an account.
        $account = (new Timebox)->call(function (Timebox $timebox) use ($data): ?CanResetPassword {
            $user = Users::findByEmail(Users::normalizeEmail(Input::string($data, 'email')));
            $broker = Passwords::broker();
            // Laravel's broker checks the token here; another broker checks it when resetting, below.
            $valid = $user instanceof CanResetPassword && (! $broker instanceof LaravelPasswordBroker || $broker->tokenExists($user, Input::string($data, 'token')));

            return $valid ? $user : null;
        }, 200_000);
        if (! $account instanceof Authenticatable) {
            if (self::justDone($input)) {
                return false;
            }
            throw ValidationException::withMessages(['token' => __('account::auth.reset.invalid')]);
        }
        Validator::make($input, [
            'password' => PasswordRules::rules($account),
        ], FieldNames::messages(newPassword: true), FieldNames::all(newPassword: true))->validate();

        $email = Users::normalizeEmail(Input::string($data, 'email'));
        $token = Input::string($data, 'token');
        $password = Input::string($data, 'password');
        $googleEnded = false;
        $status = DB::connection($account->getConnectionName())->transaction(function () use ($account, $email, $token, $password, &$googleEnded): mixed {
            // One reset at a time per account: the token is read (and deleted) after this lock.
            $account->newQuery()->whereKey($account->getKey())->lockForUpdate()->first();

            return Passwords::broker()->reset(
                ['email' => $email, 'token' => $token, 'password' => $password],
                function (mixed $user, string $password) use (&$googleEnded): void {
                    if (! $user instanceof Model || ! $user instanceof Authenticatable) {
                        return;
                    }
                    $user->forceFill([
                        'password' => Hash::make($password),
                        'remember_token' => Str::random(60),
                    ])->save();
                    Profile::forUser($user)->forceFill(['password_set' => true])->save();
                    if (! Verification::verified($user)) {
                        // The address is proven just now: the Google sign-ins of another one end too.
                        $googleEnded = GoogleLinks::endOthers($user);
                    }
                    // Every session ends: one someone else holds, who may be why the password was reset.
                    app(SignInTime::class)->signOutEverywhere($user);
                    event(new PasswordReset($user));
                },
            );
        });

        if ($status === Password::PASSWORD_RESET) {
            Cache::put(self::doneKey($email, $token), true, self::DONE_SECONDS);
            // The link proved the address: verified like by its own link, so `Verified` (the welcome email, a
            // store's sign-up bonus) fires once for an account that hadn't been.
            app(VerifyEmail::class)->handle($account, Profile::forUser($account)->locale ?? app()->getLocale());

            return $googleEnded;
        }
        if (self::justDone($input)) {
            return false;
        }

        throw ValidationException::withMessages(['token' => __('account::auth.reset.invalid')]);
    }

    /**
     * A double submit's later request: the same link set this same
     * password a moment ago (the link is used up by then).
     *
     * @param  array<array-key, mixed>  $input
     */
    private static function justDone(array $input): bool
    {
        $email = Users::normalizeEmail(Input::string($input, 'email'));
        if (! Cache::has(self::doneKey($email, Input::string($input, 'token')))) {
            return false;
        }
        $user = Users::findByEmail($email);

        $hash = $user?->getAttribute('password');

        return is_string($hash) && Hash::check(Input::string($input, 'password'), $hash);
    }

    private static function doneKey(string $email, string $token): string
    {
        $key = config('app.key');

        return 'sunrice-account-reset:'.hash_hmac('sha256', $email.'|'.$token, is_string($key) ? $key : '');
    }
}
