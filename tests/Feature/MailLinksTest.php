<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\Job;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Mail\MailFrame;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Sunrice\Account\Notifications\ResetPasswordNotification;
use Sunrice\Account\Notifications\VerifyEmailNotification;

/*
 * Links in emails are on APP_URL, also when the email is made during a
 * request that came in on another host (QUEUE_CONNECTION=sync, as here).
 */

const ELSEWHERE = 'http://other.example';

beforeEach(function () {
    $this->mails = [];
    Event::listen(MessageSent::class, function (MessageSent $event): void {
        $this->mails[] = $event->message->getHtmlBody()."\n".$event->message->getTextBody();
    });
});

/** @return list<string> */
function linksIn(string $mail): array
{
    preg_match_all('~https?://[^\s"<)]+~', $mail, $links);

    return array_values(array_unique(array_map(html_entity_decode(...), array_filter($links[0], fn (string $link): bool => ! str_starts_with($link, 'http://www.w3.org/')))));
}

/** The verification link of the emails sent. */
function verificationLink(): string
{
    return collect(test()->mails)->flatMap(fn (string $mail): array => linksIn($mail))->first(fn (string $link): bool => str_contains($link, '/account/verify/'));
}

it('puts every link of every email on APP_URL', function (string $root) {
    config(['app.url' => $root]);
    siteUser(['name' => 'Admin', 'email' => 'admin@example.com'])->assignRole(Role::findOrCreate('super-admin', 'web'));
    Account::mail()->extend(fn (MailFrame $frame): MailFrame => $frame->with(links: [...$frame->links, ['label' => 'Shop', 'url' => url('/shop')], ['label' => 'Instagram', 'url' => 'https://social.example/us']]));
    $password = ['password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9'];
    $ana = siteUser();

    $this->post(ELSEWHERE.'/en/account/forgot-password', ['email' => 'ana@example.com']);
    $this->post(ELSEWHERE.'/en/account/portal/store/forgot-password', ['email' => 'admin@example.com']);
    $this->post(ELSEWHERE.'/en/account/login/code', ['email' => 'ana@example.com']);
    $this->post(ELSEWHERE.'/en/account/register', ['name' => 'Ana', 'email' => 'ana@example.com', ...$password]);
    $this->post(ELSEWHERE.'/en/account/register', ['name' => 'Budi', 'email' => 'budi@example.com', ...$password]);
    accountSettings(['verifyEmail' => false]);
    $this->post(ELSEWHERE.'/en/account/register', ['name' => 'Cici', 'email' => 'cici@example.com', ...$password]);
    $this->actingAs($ana)->post(ELSEWHERE.'/en/account/profile/delete', ['current_password' => 'secret-pass']);

    // Reset, reset in a portal, code, existing account, verify, new account, welcome, deletion request.
    expect($this->mails)->toHaveCount(8);
    foreach ($this->mails as $mail) {
        $links = array_diff(linksIn($mail), ['https://social.example/us']);
        expect($links)->toContain($root.'/shop')->each->toStartWith($root);
    }
})->with(['a domain' => 'https://good.example', 'a subfolder' => 'https://good.example/app']);

it('verifies by a link asked for on another host, and goes on to where it was leading', function () {
    config(['app.url' => 'https://good.example']);
    $this->get(ELSEWHERE.'/account/register?return=/checkout');
    $this->post(ELSEWHERE.'/account/register', ['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9']);

    $this->get(verificationLink())->assertRedirect('https://good.example/checkout');
    $this->assertAuthenticated(Account::guard());
});

it('verifies in an app in a subfolder', function () {
    config(['app.url' => 'https://good.example/app']);
    $folder = ['SCRIPT_NAME' => '/app/index.php', 'SCRIPT_FILENAME' => '/srv/app/index.php'];
    siteUser(['email_verified_at' => null]);
    $this->call('POST', 'https://good.example/app/account/verify', ['email' => 'ana@example.com'], server: $folder);

    $link = verificationLink();
    expect($link)->toStartWith('https://good.example/app/account/verify/');
    $this->call('GET', $link, server: $folder)->assertRedirect('https://good.example/app/account/verify?opened=1');
    $this->call('GET', $link.'0', server: $folder)->assertSessionHas('account.error');
});

it('keeps links signed with their host working, there only', function () {
    $user = siteUser(['email_verified_at' => null]);
    $link = URL::temporarySignedRoute('sunrice.account.verify', now()->addHour(), ['id' => $user->id, 'hash' => Verification::hash($user), 'lang' => 'en']);

    $this->get($link)->assertRedirect('/en/account/verify?opened=1');
    $this->get(str_replace('http://localhost', ELSEWHERE, $link))->assertSessionHas('account.error');
    $this->travel(2)->hours();
    $this->get($link)->assertSessionHas('account.error');
});

it('encrypts emails with a token or a code in the queue, and sends those queued as plain text', function (Closure $make, string $secret) {
    $user = siteUser(['email_verified_at' => null]);
    $commands = [];
    Event::listen(JobProcessing::class, function (JobProcessing $event) use (&$commands): void {
        $commands[] = $event->job->payload()['data']['command'];
    });
    $user->notify($make());

    expect($commands)->toHaveCount(1)->and($commands[0])->not->toContain($secret)
        ->and(decrypt($commands[0], false))->toContain($secret)
        ->and($this->mails)->toHaveCount(1);

    // As version 0.3.16 put them in the queue.
    $this->mails = [];
    $job = Mockery::mock(Job::class)->shouldIgnoreMissing();
    app(CallQueuedHandler::class)->call($job, ['command' => serialize(new SendQueuedNotifications($user, $make(), ['mail']))]);
    expect($this->mails)->toHaveCount(1);
})->with([
    'reset' => [fn () => new ResetPasswordNotification('the-token', 'en'), 'the-token'],
    'code' => [fn () => new LoginCodeNotification('482915', 10, 'en'), '482915'],
    'verify, with where it leads' => [fn () => new VerifyEmailNotification('en', 'http://localhost/invitations/the-token'), 'the-token'],
]);

it('shows a plugin\'s line above the form a guest is sent to', function () {
    Route::middleware('web')->get('/invitation', fn () => Account::redirectToSignIn()->with('account.status', 'Sign in or register to accept the invitation.'));

    $this->followingRedirects()->get('/invitation')->assertOk()->assertSee('Sign in or register to accept the invitation.');
});
