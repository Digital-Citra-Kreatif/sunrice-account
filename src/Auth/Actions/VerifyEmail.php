<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth\Actions;

use Illuminate\Auth\Events\Verified as LaravelVerified;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Sunrice\Account\Auth\GoogleLinks;
use Sunrice\Account\Auth\SignInTime;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Events\Verified;
use Sunrice\Account\Profiles\Models\Profile;

/** Marks an account's email verified (from its link, an emailed code or Google). */
final class VerifyEmail
{
    public function __construct(private SignInTime $signIn) {}

    /**
     * Verifies an email proven by someone signing in with it (an emailed
     * code, Google), without the account's password. An unverified
     * account may have been made by someone else with that address and a
     * password of their choosing, before its owner came: its password,
     * the Google sign-ins of another address and every other session end
     * first, so they can't keep a way in.
     *
     * @return bool whether it was verified just now
     */
    public function claim(Model&Authenticatable $user, string $locale): bool
    {
        if (Verification::verified($user)) {
            return false;
        }
        $user->forceFill(['password' => Hash::make(Str::random(64)), 'remember_token' => Str::random(60)])->save();
        Profile::forUser($user)->forceFill(['password_set' => false])->save();
        GoogleLinks::endOthers($user);
        $this->signIn->signOutEverywhere($user);

        return $this->handle($user, $locale);
    }

    /**
     * Verified once, even when the link is opened twice at the same time:
     * a conditional UPDATE (`email_verified_at IS NULL`) decides which
     * request verified it, and only that one fires the events (the welcome
     * email). Only the address `$user` was loaded with is verified: one
     * changed meanwhile isn't the one that was proven.
     *
     * @return bool whether it was verified just now (false when it already was)
     */
    public function handle(Model&Authenticatable $user, string $locale): bool
    {
        if (Verification::verified($user)) {
            return false;
        }
        $now = $user->freshTimestamp();
        $verified = $user->newQuery()->whereKey($user->getKey())->where('email', $user->getRawOriginal('email'))->whereNull('email_verified_at')
            ->update(['email_verified_at' => $now]);
        if ($verified === 0) {
            // Verified meanwhile, by a parallel request (or its address changed: then it isn't).
            $user->setAttribute('email_verified_at', $user->newQuery()->whereKey($user->getKey())->value('email_verified_at'));
            $user->syncOriginalAttribute('email_verified_at');

            return false;
        }
        $user->setAttribute('email_verified_at', $now);
        $user->syncOriginalAttribute('email_verified_at');
        if ($user instanceof MustVerifyEmail) {
            event(new LaravelVerified($user));
        }
        event(new Verified($user, $locale));

        return true;
    }
}
