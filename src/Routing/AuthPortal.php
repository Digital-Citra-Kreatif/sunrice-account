<?php

declare(strict_types=1);

namespace Sunrice\Account\Routing;

use Illuminate\Http\Request;
use Sunrice\Account\Settings\AccountSettings;

/** @internal A named entry point into the shared Accounts guard. */
final class AuthPortal
{
    public const PARAMETER = 'accountPortal';

    /** @return list<string> */
    public static function ids(): array
    {
        $portals = config('sunrice-account.portals');

        return is_array($portals)
            ? array_keys(array_filter($portals, fn (mixed $policy, int|string $id): bool => is_string($id)
                && preg_match('/\A[a-z][a-z0-9-]*\z/', $id) === 1 && is_array($policy), ARRAY_FILTER_USE_BOTH))
            : [];
    }

    public static function exists(string $id): bool
    {
        return in_array($id, self::ids(), true);
    }

    public static function current(Request $request): ?string
    {
        $id = $request->attributes->get(self::PARAMETER);

        return is_string($id) ? $id : null;
    }

    public static function allows(string $method, ?string $portal): bool
    {
        return app(AccountSettings::class)->registration
            && ($portal === null || (self::exists($portal) && config("sunrice-account.portals.{$portal}.{$method}", true) === true));
    }
}
