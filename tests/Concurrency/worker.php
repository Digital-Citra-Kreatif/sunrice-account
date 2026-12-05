<?php

declare(strict_types=1);

/*
 * One browser request of a concurrency test (ConcurrencyTestCase::race()):
 * boots the workbench app on the test's database and shared file sessions
 * and cache, waits for the shared start time, sends the request through
 * the HTTP kernel with the test's session cookie and prints the outcome as
 * JSON.
 *
 *   php tests/Concurrency/worker.php <start microtime> <shared dir> '<json request>'
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use Orchestra\Testbench\Foundation\Application;
use Sunrice\Account\Events\PasswordReset;
use Sunrice\Account\Events\SignedIn;
use Sunrice\Account\Events\Verified;
use Sunrice\Account\Tests\Concurrency\ConcurrencyTestCase;

require __DIR__.'/../../vendor/autoload.php';

[, $start, $shared, $json] = $argv;
$input = (array) json_decode($json, true, flags: JSON_THROW_ON_ERROR);

$app = (new class extends Application
{
    public static string $shared = '';

    protected function defineEnvironment($app)
    {
        ConcurrencyTestCase::configure($app['config'], self::$shared);
    }
});
$app::$shared = $shared;
$app = $app->configure(['extra' => ['providers' => ConcurrencyTestCase::PROVIDERS]])->createApplication();
if (($input['noblock'] ?? false) === true) {
    // The route as it would be without its session lock: only the database keeps the counts.
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $route->block(null, null);
    }
}
$signedIn = false;
$events = [];
Event::listen(SignedIn::class, function () use (&$signedIn): void {
    $signedIn = true;
});
Event::listen([Verified::class, PasswordReset::class], function (object $event) use (&$events): void {
    $events[] = (new ReflectionClass($event))->getShortName();
});
DB::connection()->getPdo(); // connected before the start line

$cookie = (string) config('session.cookie');
$value = Crypt::encrypt(CookieValuePrefix::create($cookie, Crypt::getKey()).$input['session'], false);
$request = Request::create((string) $input['uri'], (string) $input['method'], (array) ($input['data'] ?? []), [$cookie => $value], [], [
    'HTTP_HOST' => 'localhost',
    'HTTP_SEC_FETCH_SITE' => 'same-origin',
    'HTTP_ACCEPT' => 'text/html',
]);

$late = microtime(true) > (float) $start;
while (microtime(true) < (float) $start) {
    usleep(100);
}

$out = ['late' => $late];
try {
    $kernel = $app->make(Kernel::class);
    $response = $kernel->handle($request);
    $session = null;
    foreach ($response->headers->getCookies() as $set) {
        if ($set->getName() === $cookie) {
            $session = CookieValuePrefix::remove(Crypt::decrypt((string) $set->getValue(), false));
        }
    }
    $errors = $app['session.store']->get('errors');
    $out += [
        'status' => $response->getStatusCode(),
        'location' => $response->headers->get('Location'),
        'session' => $session,
        'signed_in' => $signedIn,
        'events' => $events,
        'errors' => $errors instanceof ViewErrorBag ? $errors->getBag('default')->keys() : [],
        'message' => $response->getStatusCode() >= 500 ? mb_substr((string) $response->getContent(), 0, 500) : null,
    ];
    $kernel->terminate($request, $response);
} catch (Throwable $e) {
    $out += ['status' => 0, 'error' => (new ReflectionClass($e))->getShortName(), 'message' => mb_substr($e->getMessage(), 0, 500)];
}
$out['finished'] = microtime(true);

echo json_encode($out), "\n";
