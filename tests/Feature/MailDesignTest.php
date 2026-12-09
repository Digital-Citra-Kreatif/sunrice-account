<?php

declare(strict_types=1);

use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Facades\Account;
use Sunrice\Account\Mail\MailFrame;
use Sunrice\Account\Notifications\DeletionRequestNotification;
use Sunrice\Account\Notifications\LoginCodeNotification;
use Sunrice\Account\Notifications\NewRegistrationNotification;
use Sunrice\Account\Notifications\ResetPasswordNotification;
use Sunrice\Account\Notifications\VerifyEmailNotification;

/** @return array{0: string, 1: string} the email's HTML and plain text, as Laravel sends them */
function mailParts(MailMessage $mail): array
{
    $markdown = app(Markdown::class);
    $html = (string) $mail->render();
    $text = (string) $markdown->renderText($mail->markdown, $mail->data());

    return [$html, $text];
}

function dumpMail(string $name, string $html): void
{
    if (is_string($dir = getenv('SUNRICE_MAIL_DUMP')) && $dir !== '' && is_dir($dir)) {
        file_put_contents($dir.'/'.$name.'.html', $html);
    }
}

it('centres a 600px card with the brand bar, the name and the footer', function () {
    Account::mail()->extend(fn (MailFrame $frame) => $frame->with(color: '#6D6059', lines: ['Jl. Juanda 108, Bandung', 'WhatsApp +62 812 0000 · hello@shop.test']));

    [$html, $text] = mailParts((new LoginCodeNotification('482913', 10, 'en'))->toMail(new AnonymousNotifiable));
    dumpMail('account-login-code', $html);

    expect($html)
        ->toContain('max-width:600px;margin:0 auto')
        ->toContain('align="center"')
        ->toContain('width="600"') // Outlook's ghost table
        ->toContain('border-top:4px solid #6d6059')
        ->toContain('prefers-color-scheme: dark')
        ->toContain('© '.date('Y').' '.Account::mail()->frame('en')->name.' · Jl. Juanda 108, Bandung')
        ->toContain('WhatsApp +62 812 0000 · hello@shop.test')
        ->toContain('>My account</a>')
        ->not->toContain('position: relative')
        ->not->toContain('100vw')
        ->not->toContain('Unsubscribe');
});

it('shows a sign-in code in a large monospace panel, with a preview line and clean text', function () {
    [$html, $text] = mailParts((new LoginCodeNotification('482913', 10, 'en'))->toMail(new AnonymousNotifiable));

    expect($html)->toContain('Your sign-in code</h1>')
        ->toMatch('/class="sm-code[^"]*" style="font-family: ?ui-monospace[^"]*font-size: ?32px[^"]*letter-spacing: ?8px[^"]*">482913</')
        ->toContain('It works for 10 minutes, and only once.')
        ->toContain('display:none;max-height:0')
        ->toMatch('/display:\s?none;[^>]*>It works for 10 minutes, and only once./')
        ->toContain('Here\'s your code to sign in to')
        ->toContain('nobody can sign in without the code')
        ->toContain('Hi there,');

    expect($text)->toContain("Your sign-in code\n")
        ->toContain('482913')
        ->toContain('It works for 10 minutes, and only once.')
        ->not->toContain('<')
        ->not->toContain('**')
        ->not->toContain('# Your');
});

it('gives a password reset a 44px button in the accent, with the address as a fallback and in the text', function () {
    Account::mail()->extend(fn (MailFrame $frame) => $frame->with(color: '#6d6059'));
    $user = siteUser(['email' => 'ana@example.com']);

    [$html, $text] = mailParts((new ResetPasswordNotification('token-1', 'en'))->toMail($user));
    dumpMail('account-password-reset', $html);

    expect($html)->toContain('Choose a new password</h1>')
        ->toMatch('/<td align="center" bgcolor="#6d6059"[^>]*>\s*<a class="sm-btn" href="[^"]*token-1[^"]*"[^>]*padding: ?13px 28px[^>]*line-height: ?18px[^>]*color: ?#ffffff/')
        ->toContain('If the "Choose a new password" button');
    expect($text)->toMatch('/Choose a new password: http\S*token-1/')->not->toContain('<table')
        // The fallback address as plain text, not Markdown's [url](url).
        ->toMatch('/copy this address into your browser: http\S*token-1/')->not->toContain('](');
});

it('lists a new account for staff: name, email, when, how, and a button to the account', function () {
    $user = siteUser(['name' => 'Rina [x](https://evil.test)', 'email' => 'rina@example.com']);
    $at = '2026-12-08T03:05:00+00:00';
    config(['app.timezone' => 'Asia/Jakarta']);

    $mail = (new NewRegistrationNotification('Rina [x](https://evil.test)', 'rina@example.com', 'en', $user->id, 'code', $at))->toMail(new AnonymousNotifiable);
    [$html, $text] = mailParts($mail);
    dumpMail('account-staff-registration', $html);

    expect($html)->toContain('New customer account</h1>')
        ->toContain('Rina [x](https://evil.test) just created an account on')
        ->not->toContain('Hi there,')
        ->toContain('>Name</td>')
        ->toContain('Rina [x](https://evil.test)</td>')
        ->not->toContain('href="https://evil.test"')
        ->toContain('8 December 2026, 10:05')
        ->toContain('Sign-in code</td>')
        ->toContain('>View customer</a>')
        ->toContain('/admin/account/accounts/'.$user->id.'/edit');
    expect($mail->subject)->toContain('New customer on');
    expect($text)->toContain('Name: Rina [x](https://evil.test)')
        ->toContain('Email: rina@example.com')
        ->toContain('How: Sign-in code')
        ->toContain('View customer: http');

    // No signature line repeating the site's name under the content.
    expect(substr_count(strip_tags(explode('sm-footer', $html)[0]), Account::mail()->frame('en')->name))->toBeLessThanOrEqual(2);
});

it('lets a plugin send the staff button to its own page', function () {
    Account::mail()->accountUrlUsing(fn (int $id) => 'https://shop.test/admin/customers/for-user/'.$id);

    $mail = (new NewRegistrationNotification('Rina', 'rina@example.com', 'id', 7, 'google'))->toMail(new AnonymousNotifiable);

    expect($mail->actionUrl)->toBe('https://shop.test/admin/customers/for-user/7')
        ->and($mail->actionText)->toBe('Lihat pelanggan')
        ->and((string) $mail->render())->toContain('Akun pelanggan baru</h1>')->toContain('Google</td>');
});

it('says how an account was made in the staff email', function () {
    Notification::fake();
    $super = siteUser(['email' => 'boss@example.com']);
    $super->assignRole(Role::findOrCreate((string) config('sunrice-admin.super_admin_role', 'super-admin'), 'web'));

    test()->post('/account/register', ['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9']);

    Notification::assertSentTo($super, NewRegistrationNotification::class, fn (NewRegistrationNotification $n) => $n->via === 'form' && $n->userId !== null && $n->at !== null);
});

it('frames a deletion request with details and a button', function () {
    $mail = (new DeletionRequestNotification('Rina', 'rina@example.com', 'en', 5))->toMail(new AnonymousNotifiable);
    [$html, $text] = mailParts($mail);

    expect($html)->toContain('Account deletion request</h1>')->toContain('rina@example.com</td>')->toContain('/admin/account/accounts/5/edit');
    expect($text)->toContain('Email: rina@example.com');
});

it('shows the logo with a light pad in dark mode, else the name', function () {
    Account::mail()->extend(fn (MailFrame $frame) => $frame->with(logo: 'https://shop.test/logo.png', logoWidth: 120, logoHeight: 40));

    $html = (string) (new VerifyEmailNotification('en'))->toMail(siteUser())->render();
    dumpMail('account-verify', $html);

    expect($html)->toContain('<img class="sm-logo" src="https://shop.test/logo.png"')
        ->toContain('width="120"')
        ->toContain('.sm-logo { background-color: #ffffff !important;')
        ->toContain('Verify your email address</h1>');
});

it('turns a dark accent light on dark backgrounds and keeps a light accent\'s label readable', function () {
    expect((new MailFrame('S', 'https://s.test'))->isDark())->toBeTrue()
        ->and((new MailFrame('S', 'https://s.test', color: '#f5d000'))->onColor())->toBe(MailFrame::INK)
        ->and((new MailFrame('S', 'https://s.test', color: '#6d6059'))->onColor())->toBe('#ffffff')
        ->and((new MailFrame('S', 'https://s.test'))->with(color: 'red')->color)->toBe(MailFrame::INK);
});

it('renders the blocks on their own, with plain text in the text part', function () {
    $view = <<<'BLADE'
<x-sunrice-mail::layout preheader="Preview here" unsubscribe="https://s.test/unsub">
# Title

<x-sunrice-mail::button url="https://s.test/go">Go there</x-sunrice-mail::button>

<x-sunrice-mail::details :rows="['Order' => '#1001', 'Total' => 'Rp1.000', 'Empty' => '']" />

<x-sunrice-mail::panel>
**Transfer** to BCA
</x-sunrice-mail::panel>

<x-sunrice-mail::divider />

<x-sunrice-mail::muted>Small print</x-sunrice-mail::muted>
</x-sunrice-mail::layout>
BLADE;
    $path = sys_get_temp_dir().'/sunrice-mail-blocks-'.getmypid().'.blade.php';
    file_put_contents($path, $view);
    view()->addLocation(dirname($path));
    $name = basename($path, '.blade.php');

    $markdown = app(Markdown::class);
    $html = (string) $markdown->theme('account::mail.theme')->render($name, ['lang' => 'en']);
    $text = (string) $markdown->renderText($name, ['lang' => 'en']);
    @unlink($path);

    expect($html)->toContain('Title</h1>')
        ->toContain('>Go there</a>')
        ->toContain('>#1001</td>')
        ->not->toContain('Empty')
        ->toContain('<strong')
        ->toContain('sm-rule')
        ->toContain('Small print')
        ->toContain('href="https://s.test/unsub"')
        ->toContain('Preview here')
        ->not->toContain('<pre>')
        ->not->toContain('<code>');
    expect($text)->toContain('Go there: https://s.test/go')
        ->toContain('Order: #1001')
        ->toContain('Transfer to BCA')
        ->toContain('Unsubscribe: https://s.test/unsub')
        ->not->toContain('<div')
        ->not->toContain('Preview here');
});

it('greets the customer by first name, never by the email\'s first part (0.3.10)', function () {
    $named = (string) (new ResetPasswordNotification(str_repeat('t', 40), 'en'))->toMail(siteUser(['name' => 'Budi Santoso', 'email' => 'budi@example.com']))->render();
    $fromEmail = (string) (new ResetPasswordNotification(str_repeat('t', 40), 'id'))->toMail(siteUser(['name' => 'rina.wijaya', 'email' => 'rina.wijaya@example.com']))->render();

    expect($named)->toContain('Hi Budi,')->not->toContain('Santoso,')
        ->toContain('We got a request to choose a new password for your')
        ->toContain('Didn\'t ask for this? You can ignore this email: your password stays the same.');
    expect($fromEmail)->toContain('Halo,')->not->toContain('rina.wijaya,')
        ->toContain('Kami menerima permintaan untuk mengganti kata sandi akun');
});
