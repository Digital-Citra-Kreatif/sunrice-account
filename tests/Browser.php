<?php

declare(strict_types=1);

namespace Sunrice\Account\Tests;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;

/**
 * One browser: only its cookies live on between requests, so the session is
 * read from its driver every time and each guard finds its user again, as in
 * real requests (the tests' own client keeps both in memory).
 */
final class Browser
{
    /** @var array<string, string> as sent: encrypted */
    private array $cookies = [];

    /** @param array<string, mixed> $data */
    public function send(string $method, string $uri, array $data = []): TestResponse
    {
        self::forgetRequest();
        $response = test()->call($method, $uri, $data, $this->cookies);
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        return $response;
    }

    public function get(string $uri): TestResponse
    {
        return $this->send('GET', $uri);
    }

    /** @param array<string, mixed> $data */
    public function post(string $uri, array $data = []): TestResponse
    {
        return $this->send('POST', $uri, $data);
    }

    /** The session is over (it expired); "Keep me signed in" cookies stay. */
    public function loseSession(): void
    {
        unset($this->cookies[config('session.cookie')]);
    }

    /** Something that happens outside any browser's request (another person's, a command). */
    public static function elsewhere(Closure $callback): mixed
    {
        self::forgetRequest();
        app()->instance('request', Request::create('/'));
        app()->forgetScopedInstances();

        return $callback();
    }

    private static function forgetRequest(): void
    {
        auth()->forgetGuards();
        app('session')->forgetDrivers();
        app('cookie')->flushQueuedCookies();
        app()->forgetInstance('session.store');
        app()->forgetInstance('redirect');
    }
}
