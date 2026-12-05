<?php

declare(strict_types=1);

namespace Sunrice\Account\Tests\Concurrency;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Session\FileSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Socialite\SocialiteServiceProvider;
use Spatie\Honeypot\HoneypotServiceProvider;
use Sunrice\Account\AccountServiceProvider;
use Sunrice\Account\Auth\LoginCodes;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Sunrice\Account\Tests\TestCase;
use Sunrice\Admin\AdminServiceProvider;
use Sunrice\Cms\CmsServiceProvider;
use Symfony\Component\Process\Process;
use Workbench\App\Models\User;
use Workbench\App\Providers\AdminPanelProvider;

/**
 * Real concurrency against MySQL/MariaDB (docs/index.md#testing-concurrency):
 * the test commits its fixtures, writes a browser session to a file
 * session store shared with its workers, then starts several PHP processes
 * (tests/Concurrency/worker.php) that boot the same app on the same
 * database, file sessions and file cache, and send one HTTP request each
 * through the kernel, with the same session cookie, at the same instant:
 * a double tap, or guesses fired at once. The usual suite (SQLite, array
 * sessions, one process) can't show these races; these tests are skipped
 * unless ACCOUNT_CONCURRENCY_TESTS=1 and the connection is MySQL/MariaDB.
 */
abstract class ConcurrencyTestCase extends TestCase
{
    public const PROVIDERS = [
        AdminServiceProvider::class,
        CmsServiceProvider::class,
        HoneypotServiceProvider::class,
        SocialiteServiceProvider::class,
        AccountServiceProvider::class,
        AdminPanelProvider::class,
    ];

    /** Seconds between starting the workers and the moment they all send (time to boot). */
    protected float $lead = 2.5;

    /** The sessions and cache the workers share. */
    protected string $shared = '';

    public static function enabled(): bool
    {
        $connection = (string) (getenv('DB_CONNECTION') ?: '');

        return filter_var(getenv('ACCOUNT_CONCURRENCY_TESTS') ?: false, FILTER_VALIDATE_BOOL)
            && in_array($connection, ['mysql', 'mariadb'], true);
    }

    protected function setUp(): void
    {
        if (! static::enabled()) {
            $this->markTestSkipped('Concurrency tests need ACCOUNT_CONCURRENCY_TESTS=1 and DB_CONNECTION=mysql or mariadb (docs/index.md#testing-concurrency).');
        }
        $this->shared = sys_get_temp_dir().'/sunrice-account-race-'.Str::random(8);
        mkdir($this->shared.'/sessions', 0o777, true);
        mkdir($this->shared.'/cache', 0o777, true);

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        (new Filesystem)->deleteDirectory($this->shared);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        self::configure($app['config'], $this->shared);
    }

    /** The workers' settings on top of TestCase's: file sessions and cache in the shared folder. */
    public static function configure(Repository $config, string $shared): void
    {
        $config->set('sunrice-cms.locales', ['id', 'en']);
        $config->set('sunrice-cms.locale_names', ['id' => 'Bahasa Indonesia', 'en' => 'English']);
        $config->set('sunrice-admin.auth.password_uncompromised', false);
        $config->set('sunrice-account.passwords.uncompromised', false);
        $config->set('auth.providers.users.model', User::class);
        $config->set('app.key', 'base64:2fl+Ktvkfl+Fve4Qp/sF3rJf2fDR2lHo4SY9mZhJb+s=');
        $config->set('app.url', 'http://localhost');
        $config->set('honeypot.enabled', false);
        $config->set('session.driver', 'file');
        $config->set('session.files', $shared.'/sessions');
        $config->set('cache.default', 'file');
        $config->set('cache.stores.file.path', $shared.'/cache');
        $config->set('cache.stores.file.lock_path', $shared.'/cache');
    }

    /**
     * Fresh tables for every test, committed: the workers can't see rows
     * inside this process's transaction.
     */
    protected function refreshTestDatabase()
    {
        $this->migrateDatabases();
        $this->app[Kernel::class]->setArtisan(null);
    }

    /**
     * A browser session (in the shared file store) that asked for a
     * sign-in code for the email, as the sign-in page leaves it.
     *
     * @return array{session: string, token: string, code: string}
     */
    protected function sessionWithCode(string $email): array
    {
        Notification::fake();
        $store = new Store((string) config('session.cookie'), new FileSessionHandler(new Filesystem, $this->shared.'/sessions', 120));
        $store->start();
        $request = Request::create('/account/login/code', 'POST');
        $request->setLaravelSession($store);
        app(LoginCodes::class)->send($email, $request, 'id', ['portal' => null]);
        $store->put(['account.code_email' => $email, 'account.code_portal' => null, 'account.code_remember' => false]);
        $store->save();
        $code = '';
        Notification::assertSentTo(User::query()->where('email', $email)->firstOrFail(), LoginCodeNotification::class, function (LoginCodeNotification $n) use (&$code) {
            $code = $n->code;

            return true;
        });

        return ['session' => $store->getId(), 'token' => (string) $store->token(), 'code' => $code];
    }

    /**
     * A browser session (in the shared file store) with nothing in it yet.
     *
     * @return array{session: string, token: string}
     */
    protected function browserSession(): array
    {
        $store = new Store((string) config('session.cookie'), new FileSessionHandler(new Filesystem, $this->shared.'/sessions', 120));
        $store->start();
        $store->save();

        return ['session' => $store->getId(), 'token' => (string) $store->token()];
    }

    /** @return array<string, mixed> what a session file holds (empty when there is none) */
    protected function sessionData(string $id): array
    {
        $file = $this->shared.'/sessions/'.$id;
        $data = is_file($file) ? unserialize((string) file_get_contents($file)) : [];

        return is_array($data) ? $data : [];
    }

    /**
     * Sends the requests at the same instant, one process each.
     *
     * @param  list<array{method: string, uri: string, data?: array<string, mixed>, session: string, noblock?: bool}>  $requests
     * @return list<array<string, mixed>> per request: status, location, session (the id its cookie carries), signed_in (it signed someone in), errors, finished
     */
    protected function race(array $requests): array
    {
        $connection = (string) config('database.default');
        $db = (array) config("database.connections.{$connection}");
        $env = [
            'DB_CONNECTION' => $connection,
            'DB_HOST' => (string) ($db['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($db['port'] ?? '3306'),
            'DB_DATABASE' => (string) ($db['database'] ?? ''),
            'DB_USERNAME' => (string) ($db['username'] ?? ''),
            'DB_PASSWORD' => (string) ($db['password'] ?? ''),
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ];
        $start = microtime(true) + $this->lead;
        $processes = [];
        foreach ($requests as $request) {
            $process = new Process([PHP_BINARY, '-d', 'memory_limit=512M', __DIR__.'/worker.php', sprintf('%.6F', $start), $this->shared, json_encode($request, JSON_THROW_ON_ERROR)], dirname(__DIR__, 2), $env, null, 120);
            $process->start();
            $processes[] = $process;
        }
        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));
            $decoded = $lines === [] ? null : json_decode((string) end($lines), true);
            $results[] = is_array($decoded) ? $decoded : ['status' => 0, 'error' => 'crash', 'message' => mb_substr($process->getErrorOutput().$process->getOutput(), -2000)];
        }

        return $results;
    }

    /**
     * The response a browser keeps after a double tap: the one that came
     * last.
     *
     * @param  list<array<string, mixed>>  $results
     * @return array<string, mixed>
     */
    protected function last(array $results): array
    {
        usort($results, fn (array $a, array $b) => ($a['finished'] ?? 0) <=> ($b['finished'] ?? 0));

        return end($results) ?: [];
    }
}
