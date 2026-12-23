<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Sunrice\Admin\Security\AccountGuard;

/**
 * What this browser has shown towards verifying an address. The link proves
 * the inbox, not who set the account's password, so it verifies only
 * together with that password, given in the same browser in either order:
 *
 * - the password first (registering, or a sign-in refused only because the
 *   address isn't verified): a note, so the link then verifies in one click;
 * - the link first: kept while the password is asked for.
 *
 * Neither is a sign-in. Both are kept in the session, last no longer than a
 * link does, and end once used and at signing out.
 *
 * @internal
 */
final class VerificationProof
{
    private const PASSWORD = 'account.verify_password';

    private const LINK = 'account.verify_link';

    public function __construct(private AccountGuard $accounts) {}

    /**
     * The password of `$user` was just given here. Null (registering an
     * address that has an account) leaves a note that fits no account: a
     * session kept in a cookie is as long either way.
     */
    public function passwordGiven(?Authenticatable $user): void
    {
        self::session()?->put(self::PASSWORD, [
            'key' => $user instanceof Model ? self::key($user) : hash('sha256', Str::random(40)),
            'at' => now()->getTimestamp(),
        ]);
    }

    /** Whether the current password of `$user`, with its current address, was given here, and it wasn't locked or signed out everywhere since. */
    public function hasPassword(Model&Authenticatable $user): bool
    {
        $note = self::session()?->get(self::PASSWORD);
        if (! is_array($note) || ! is_string($note['key'] ?? null) || ! is_int($note['at'] ?? null)) {
            return false;
        }

        return hash_equals(self::key($user), $note['key'])
            && now()->getTimestamp() < $note['at'] + Verification::minutes() * 60
            // Times are whole seconds: signed out in the same second counts as since.
            && $this->accounts->signInStands($user, $note['at'] - 1);
    }

    /** The valid link of `$user` was opened here; it works until `$until` (a Unix time). */
    public function linkOpened(Model&Authenticatable $user, int $until): void
    {
        self::session()?->put(self::LINK, ['id' => $user->getAuthIdentifier(), 'hash' => Verification::hash($user), 'until' => $until]);
    }

    /** The account whose link was opened here, while that link still works and has something to verify. */
    public function linked(): (Model&Authenticatable)|null
    {
        $link = self::session()?->get(self::LINK);
        if (! is_array($link) || ! is_string($link['hash'] ?? null) || ! is_int($link['until'] ?? null) || $link['until'] <= now()->getTimestamp()) {
            return null;
        }
        $user = Users::model()::query()->whereKey($link['id'] ?? null)->first();

        return $user instanceof Authenticatable && ! Verification::verified($user) && hash_equals(Verification::hash($user), $link['hash']) ? $user : null;
    }

    public function forget(): void
    {
        self::session()?->forget([self::PASSWORD, self::LINK]);
    }

    /** The account, its address and its password as they are now: a change of any ends the note. */
    private static function key(Model&Authenticatable $user): string
    {
        $id = $user->getAuthIdentifier();
        $secret = config('app.key');

        return hash_hmac('sha256', implode('|', [is_scalar($id) ? (string) $id : '', Verification::hash($user), $user->getAuthPassword()]), is_string($secret) ? $secret : '');
    }

    private static function session(): ?Session
    {
        return request()->hasSession() ? request()->session() : null;
    }
}
