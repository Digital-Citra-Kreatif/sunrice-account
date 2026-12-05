<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Sleep;

/**
 * A double tap on a sign-in (the emailed code's "Sign in", a verification
 * link opened twice) sends two requests with the same session cookie. Only
 * one may sign in, and it moves the session to a new id; the other then
 * finds a session without the code (or a link already used) and would
 * answer with an error and the OLD session's cookie, and as the browser
 * keeps the last answer, the person who just signed in would see an error
 * and be signed out.
 *
 * So the request that signs in leaves a note for its sibling, in the cache
 * for HANDOFF_SECONDS and keyed by the session it started from: the new
 * session's id (encrypted), the account and where it went, with a hash of
 * what proved it (the code typed, the link). A later request from that
 * same session with the same proof follows it: it continues in the new
 * session (already signed in) and goes to the same page. Nobody else can:
 * it needs both the old session's cookie and the same proof.
 *
 * @internal
 */
final class SignInHandoff
{
    public const HANDOFF_SECONDS = 60;

    /** How long a sibling waits for a sign-in still under way. */
    private const WAIT_MS = 5000;

    /** Notes that a sign-in from this session, with this proof, is under way (call before signing in). */
    public static function start(string $sessionId, string $proof): void
    {
        Cache::put(self::key($sessionId), ['proof' => self::hash($proof), 'done' => false], self::HANDOFF_SECONDS);
    }

    /** The sign-in is done: `$newSessionId` is signed in as `$user`, sent to `$to`. */
    public static function finish(string $sessionId, string $proof, Authenticatable $user, string $newSessionId, string $to, ?string $status = null): void
    {
        Cache::put(self::key($sessionId), [
            'proof' => self::hash($proof),
            'done' => true,
            'user' => self::id($user->getAuthIdentifier()),
            'session' => Crypt::encryptString($newSessionId),
            'to' => $to,
            'status' => $status,
        ], self::HANDOFF_SECONDS);
    }

    /** Forgets a note (the sign-in didn't happen). */
    public static function cancel(string $sessionId): void
    {
        Cache::forget(self::key($sessionId));
    }

    /**
     * When this request's session just signed in with the same proof
     * (in a parallel request), continues in that signed-in session and
     * returns where it went; null otherwise. Waits a moment for a sign-in
     * still under way.
     */
    public static function follow(Request $request, string $proof): ?RedirectResponse
    {
        if (! $request->hasSession()) {
            return null;
        }
        $session = $request->session();
        $from = $session->getId();
        $deadline = microtime(true) + self::WAIT_MS / 1000;
        do {
            $note = Cache::get(self::key($from));
            if (! is_array($note) || ! is_string($note['proof'] ?? null) || ! hash_equals($note['proof'], self::hash($proof))) {
                return null;
            }
            if (($note['done'] ?? false) === true) {
                break;
            }
            Sleep::usleep(100_000);
        } while (microtime(true) < $deadline);
        if (($note['done'] ?? false) !== true || ! is_string($note['session'] ?? null) || ! is_string($note['to'] ?? null) || ! is_string($note['user'] ?? null)) {
            return null;
        }
        try {
            $to = Crypt::decryptString($note['session']);
        } catch (DecryptException) {
            return null;
        }

        // Continue in the signed-in session, only if it is still signed in as that account.
        $guard = SiteGuard::get();
        $name = method_exists($guard, 'getName') ? $guard->getName() : null;
        $session->flush();
        $session->setId($to);
        $session->start();
        if (! is_string($name) || self::id($session->get($name)) !== $note['user']) {
            $session->flush();
            $session->setId($from);
            $session->start();

            return null;
        }

        $redirect = redirect()->to($note['to']);

        return is_string($note['status'] ?? null) ? $redirect->with('account.status', $note['status']) : $redirect;
    }

    private static function id(mixed $id): string
    {
        return is_int($id) || is_string($id) ? (string) $id : '';
    }

    private static function key(string $sessionId): string
    {
        return 'sunrice-account-handoff:'.self::hash('session|'.$sessionId);
    }

    private static function hash(string $value): string
    {
        $key = config('app.key');

        return hash_hmac('sha256', $value, is_string($key) ? $key : '');
    }
}
