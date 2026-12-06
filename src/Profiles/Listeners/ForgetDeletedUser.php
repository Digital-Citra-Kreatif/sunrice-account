<?php

declare(strict_types=1);

namespace Sunrice\Account\Profiles\Listeners;

use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password as Passwords;
use Sunrice\Account\Auth\Actions\SignInWithGoogle;
use Sunrice\Account\Profiles\Models\Profile;

/**
 * A user deleted outright (Administration → Users, `$user->delete()`, a
 * script) takes the account's own records with them: the profile (phone,
 * marketing consent, deletion request), Google sign-in links and any
 * password-reset token. Without this they stayed behind, pointing at a user
 * who is gone. Store data (orders for the books) is the store's to handle:
 * Sunrice Commerce anonymises its customer on the same event.
 *
 * @internal
 */
final class ForgetDeletedUser
{
    /** Listens to the app's user model (`auth.providers.users.model`). */
    public static function register(): void
    {
        $model = config('auth.providers.users.model');
        if (is_string($model) && is_subclass_of($model, Model::class)) {
            Event::listen("eloquent.deleting: {$model}", [self::class, 'handle']);
        }
    }

    public static function handle(Model $user): void
    {
        // A soft-deleting user model keeps its row (and can come back): only a real delete forgets.
        if (method_exists($user, 'isForceDeleting') && ! $user->isForceDeleting()) {
            return;
        }
        $broker = Passwords::broker();
        if ($broker instanceof PasswordBroker && $user instanceof CanResetPassword) {
            $broker->deleteToken($user);
        }
        DB::table(SignInWithGoogle::TABLE)->where('user_id', $user->getKey())->delete();
        Profile::query()->where('user_id', $user->getKey())->delete();
    }
}
