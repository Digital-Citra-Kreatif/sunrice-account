<?php

declare(strict_types=1);

namespace Sunrice\Account\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sunrice\Account\Routing\AuthPortal;
use Symfony\Component\HttpFoundation\Response;

/** Resolve the portal from the matched Accounts route before dispatching an auth action. */
final class SetAuthPortal
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->route(AuthPortal::PARAMETER);
        abort_unless(is_string($id) && AuthPortal::exists($id), 404);
        $request->attributes->set(AuthPortal::PARAMETER, $id);
        $request->route()?->forgetParameter(AuthPortal::PARAMETER);

        return $next($request);
    }
}
