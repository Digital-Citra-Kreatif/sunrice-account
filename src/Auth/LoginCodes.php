<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Admin\Auth\EmailCodes;

/**
 * Emailed sign-in codes (Settings → Accounts → Sign-in), with the panel's
 * EmailCodes: a code is 6 digits, for one address, valid for
 * `codeMinutes`, usable once, in the browser session that asked for it; a
 * new code replaces the previous one; 5 wrong tries end a code, and 10 for
 * one address lock it for 15 minutes whatever codes it asks for.
 *
 * A code is for an address, not an account: the right code proves the
 * address, and the controller then signs in its account or, for a new
 * address while registration is open, creates it.
 *
 * Parallel requests of one session (a double tap on "Sign in", a script
 * firing guesses at once) each read the session as it was when they
 * started, so its counts can't be trusted alone: every code also has a row
 * in `account_login_codes`, and each check first takes one of its
 * MAX_ATTEMPTS tries with a conditional UPDATE (`attempts < max`), and
 * the right code is used with another (`used_at IS NULL`). Only one
 * request ever uses a code, and no code is compared more than
 * MAX_ATTEMPTS times, however many arrive at once.
 *
 * @api
 */
final class LoginCodes
{
    /** The purpose of these codes among the panel's EmailCodes. */
    public const PURPOSE = 'account-login';

    /** Tries per code (as the panel's EmailCodes::MAX_ATTEMPTS). */
    public const MAX_ATTEMPTS = EmailCodes::MAX_ATTEMPTS;

    /** Where a code's row id is kept in its data. */
    private const KEY = '_code';

    private const TABLE = 'account_login_codes';

    public function __construct(private AccountSettings $settings, private EmailCodes $codes) {}

    public function available(): bool
    {
        return $this->settings->loginCode;
    }

    /**
     * Starts a code for the address in this session (replacing an earlier
     * one) and emails it there.
     *
     * @param  array<string, mixed>  $data  kept with it, given back by pending()
     */
    public function send(string $email, Request $request, string $locale, array $data = []): void
    {
        $email = Users::normalizeEmail($email);
        $minutes = $this->minutes();
        $key = Str::random(40);
        $code = $this->codes->issue($request, self::PURPOSE, $email, [...$data, self::KEY => $key], $minutes);
        // Rows of codes long over go when new ones start.
        DB::table(self::TABLE)->where('expires_at', '<', now()->subDay())->delete();
        DB::table(self::TABLE)->insert(['id' => $key, 'attempts' => 0, 'expires_at' => now()->addMinutes($minutes), 'created_at' => now()]);
        $notification = new LoginCodeNotification($code, $minutes, $locale);
        // To the account when there is one (its own notification channels), else to the address.
        $user = Users::findByEmail($email);
        $user !== null ? Notification::send($user, $notification) : Notification::route('mail', $email)->notify($notification);
    }

    /** Ends the session's pending code: nothing typed afterwards is right. */
    public function forget(Request $request): void
    {
        $this->codes->forget($request, self::PURPOSE);
    }

    /**
     * The address this session's pending code was sent to, and what was kept with it.
     *
     * @return array{email: string, data: array<string, mixed>}|null
     */
    public function pending(Request $request): ?array
    {
        $pending = $this->codes->pending($request, self::PURPOSE);

        if ($pending === null) {
            return null;
        }
        $data = $pending['data'];
        unset($data[self::KEY]);

        return ['email' => (string) $pending['user_id'], 'data' => $data];
    }

    /**
     * Checks a code and uses it up when it's right. Read pending() first:
     * the right code ends it.
     *
     * Atomic across parallel requests of the session: each takes one of
     * the code's tries in the database before comparing, and only the
     * first right one uses it; a later one with the same right code gets
     * 'used' (the caller may treat it as the same sign-in, see
     * SignInHandoff). At MAX_ATTEMPTS tries the code ends.
     *
     * @return string|null why it was refused ('wrong', 'expired', 'locked', 'missing', or 'used' by a parallel request), or null when it's right
     */
    public function consume(string $code, Request $request): ?string
    {
        $pending = $this->codes->pending($request, self::PURPOSE);
        if ($pending === null) {
            return 'missing';
        }
        $key = $this->key($request, $pending);
        if ($pending['expires_at'] >= now()->getTimestamp()) {
            // A code from before this table (or its row pruned): its row now, with the tries it has had.
            DB::table(self::TABLE)->insertOrIgnore([
                'id' => $key,
                'attempts' => min(self::MAX_ATTEMPTS, $pending['attempts']),
                'expires_at' => now()->setTimestamp($pending['expires_at']),
                'created_at' => now(),
            ]);
            // One try, if any is left: the count other requests of this session see at once.
            $tried = DB::table(self::TABLE)->where('id', $key)->whereNull('used_at')
                ->where('attempts', '<', self::MAX_ATTEMPTS)->increment('attempts');
            if ($tried === 0) {
                $this->codes->forget($request, self::PURPOSE);

                return $this->used($key) ? 'used' : 'locked';
            }
        }

        $result = $this->codes->check($request, self::PURPOSE, $code);
        if ($result === 'ok') {
            // Used once: of parallel requests with the right code, one wins.
            $won = DB::table(self::TABLE)->where('id', $key)->whereNull('used_at')->update(['used_at' => now()]);

            return $won === 1 ? null : 'used';
        }
        if ($result === 'wrong' && ! $this->triesLeft($key)) {
            // The last try was wrong: the code ends here, whatever this session's copy still counts.
            $this->codes->forget($request, self::PURPOSE);

            return 'locked';
        }

        return $result;
    }

    public function minutes(): int
    {
        return max(1, min(60, $this->settings->codeMinutes));
    }

    /**
     * The row of a pending code: kept with it since 0.3.2; for one sent
     * before, derived from the session and when it was sent.
     *
     * @param  array{user_id: int|string, data: array<string, mixed>, expires_at: int, sent_at: int, attempts: int}  $pending
     */
    private function key(Request $request, array $pending): string
    {
        $key = $pending['data'][self::KEY] ?? null;

        return is_string($key) && $key !== '' ? $key
            : hash('sha256', $request->session()->getId().'|'.$pending['user_id'].'|'.$pending['sent_at']);
    }

    private function triesLeft(string $key): bool
    {
        return DB::table(self::TABLE)->where('id', $key)->where('attempts', '<', self::MAX_ATTEMPTS)->exists();
    }

    private function used(string $key): bool
    {
        return DB::table(self::TABLE)->where('id', $key)->whereNotNull('used_at')->exists();
    }
}
