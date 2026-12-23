<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\User as SocialUser;
use Laravel\Socialite\Two\User as OAuthUser;
use Sunrice\Account\Auth\SiteGuard;
use Sunrice\Account\Auth\Users;
use Sunrice\Account\Events\SignedIn;
use Sunrice\Admin\Security\AccountGuard;

/**
 * Signs in the account a Google user is: the one already linked to it, or
 * the account of the same (Google-verified) email, which is then linked;
 * otherwise a new account, while registration is open. Google's word
 * verifies the email it vouches for, and no other: an account whose email
 * was changed signs in, and stays to be verified.
 */
final class SignInWithGoogle
{
    public const TABLE = 'account_social_accounts';

    public function __construct(
        private CreateProvenAccount $create,
        private VerifyEmail $verify,
        private AccountGuard $accounts,
    ) {}

    /** @return Authenticatable|string the signed-in account, or why not (no_account, staff, locked) */
    public function handle(SocialUser $google, string $locale, bool $allowCreation): Authenticatable|string
    {
        $id = (string) $google->getId();
        $email = Users::normalizeEmail((string) $google->getEmail());
        $verified = $google instanceof OAuthUser && ($google->getRaw()['email_verified'] ?? false) === true;

        $linked = DB::table(self::TABLE)->where('provider', 'google')->where('provider_id', $id)->value('user_id');
        $user = $linked !== null ? Users::model()::query()->whereKey($linked)->first() : null;
        if (! $user instanceof Authenticatable && $email !== '' && $verified) {
            $user = Users::findByEmail($email);
        }
        if (! $user instanceof Authenticatable) {
            if (! $allowCreation || $email === '' || ! $verified) {
                return 'no_account';
            }
            $user = $this->create->handle($email, (string) $google->getName(), $locale, 'google');
        }
        if (SiteGuard::refusesStaff($user)) {
            return 'staff';
        }
        if ($this->accounts->isLocked($user)) {
            return 'locked';
        }
        if ($linked === null) {
            DB::table(self::TABLE)->insert(['user_id' => $user->getAuthIdentifier(), 'provider' => 'google', 'provider_id' => $id,
                'email' => $email !== '' ? $email : null, 'avatar' => $google->getAvatar(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $own = $user->getAttribute('email');
        if ($verified && is_string($own) && Users::normalizeEmail($own) === $email) {
            // The account's address, proven by Google: an unverified account with it loses what someone else may have set.
            if ($linked !== null) {
                // Changed at Google too: the link is this address's now.
                DB::table(self::TABLE)->where('provider', 'google')->where('provider_id', $id)->update(['email' => $email, 'updated_at' => now()]);
            }
            $this->verify->claim($user, $locale);
        }

        SiteGuard::get()->login($user, true);
        event(new SignedIn($user, 'google', true));

        return $user;
    }
}
