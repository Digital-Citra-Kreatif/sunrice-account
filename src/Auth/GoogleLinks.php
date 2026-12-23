<?php

declare(strict_types=1);

namespace Sunrice\Account\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Sunrice\Account\Auth\Actions\SignInWithGoogle;

/**
 * The Google sign-ins of an account made with another address than the one
 * it has now. When that address is proven without the account's password (a
 * code, a new password, Google), they end together with the password.
 *
 * @internal
 */
final class GoogleLinks
{
    public static function hasOthers(Model&Authenticatable $user): bool
    {
        return self::others($user)->exists();
    }

    /** @return bool whether there were any */
    public static function endOthers(Model&Authenticatable $user): bool
    {
        return self::others($user)->delete() > 0;
    }

    private static function others(Model&Authenticatable $user): Builder
    {
        $email = $user->getAttribute('email');

        return DB::table(SignInWithGoogle::TABLE)->where('user_id', $user->getAuthIdentifier())
            ->where(fn (Builder $query) => $query->whereNull('email')->orWhere('email', '!=', Users::normalizeEmail(is_string($email) ? $email : '')));
    }
}
