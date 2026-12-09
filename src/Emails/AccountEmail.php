<?php

declare(strict_types=1);

namespace Sunrice\Account\Emails;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use LogicException;
use Sunrice\Account\Mail\MailFrames;
use Sunrice\Admin\Panel;

/**
 * The base of every account email: queued, in one language, sent while
 * its switch is on (Settings → Accounts → Emails; locked ones always),
 * with its subject from the settings for that language or its default
 * text, in the shared frame (Account::mail(): the brand, accent and footer). An app replaces an email's body with
 * resources/views/vendor/account/emails/{key}.blade.php (a markdown mail view;
 * it gets `$lang`, `$site` and what the email passes as data).
 *
 * Plugins build their own account emails on it, after registering their
 * definition with Account::emails()->register().
 *
 * @api
 */
abstract class AccountEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $lang) {}

    /** The email's key in Account::emails(). */
    abstract public static function key(): string;

    /** The lines, button… of the default body. */
    abstract protected function build(MailMessage $mail, mixed $notifiable): MailMessage;

    /**
     * Placeholders of the subject (`:site` is always there) and data of a replacement view.
     *
     * @return array<string, string|int>
     */
    protected function data(mixed $notifiable): array
    {
        return [];
    }

    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return app(EmailSettings::class)->enabled(static::key()) ? ['mail'] : [];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $data = ['site' => self::site(), ...$this->data($notifiable)];
        $mail = $this->build((new MailMessage)->subject($this->subject($data)), $notifiable);
        $replacement = 'account::emails.'.static::key();
        $frame = app(MailFrames::class)->frame($this->lang);

        if (view()->exists($replacement)) {
            return $mail->markdown($replacement, [...$data, 'lang' => $this->lang, 'mailFrame' => $frame]);
        }

        return $mail->markdown('account::mail.notification', ['hello' => $this->hello($notifiable), ...$this->view($notifiable), 'lang' => $this->lang, 'mailFrame' => $frame])
            ->theme('account::mail.theme');
    }

    /**
     * What the default body shows besides the lines and the button: `heading`
     * (the title; default the greeting), `preheader` (the inbox preview; default
     * the first line), `code` (a code in a panel, after the first line, with
     * `codeLabel`), `details` (label => value rows, after the first line).
     *
     * @return array<string, mixed>
     */
    protected function view(mixed $notifiable): array
    {
        return [];
    }

    /**
     * "Hi Budi," above the first line of a customer's email (0.3.10), from the account's name: its first word, never
     * a name that is only the email's first part ("budi.santoso" for budi.santoso@…); "Hi there," without one. Staff
     * emails have none.
     */
    protected function hello(mixed $notifiable): ?string
    {
        if ($this->definition()->audience === 'staff') {
            return null;
        }
        $name = $notifiable instanceof Model ? $notifiable->getAttribute('name') : null;
        $email = $notifiable instanceof Model ? $notifiable->getAttribute('email') : null;
        $name = is_string($name) ? trim((string) preg_replace('/\s+/u', ' ', $name)) : '';
        // An account made by sign-in code is named after its address ("rina.wijaya"); a typed "Rina" for rina@ is a real name.
        $local = is_string($email) ? (strstr($email, '@', true) ?: '') : '';
        if ($name === '' || str_contains($name, '@') || $name === $local) {
            $text = __('account::emails.hello_anonymous', [], $this->lang);

            return is_string($text) ? $text : null;
        }
        // Only the characters that could make a link or formatting are escaped (a plain-text part shows the rest as typed).
        $first = (string) preg_replace('/([\\\\`*_\[\]()#<>|~])/', '\\\\$1', explode(' ', $name)[0]);
        $text = __('account::emails.hello', ['name' => $first], $this->lang);

        return is_string($text) ? $text : null;
    }

    /**
     * A text of the email in its language: `$this->text('intro')` reads `{lang}.intro`; `:site` is always there.
     *
     * @param  array<string, string|int>  $replace
     */
    protected function text(string $part, array $replace = []): string
    {
        $text = __($this->definition()->lang.'.'.$part, [...['site' => self::site()], ...$replace], $this->lang);

        return is_string($text) ? $text : '';
    }

    /**
     * A visitor's text (a name, an address) as plain text in an email's
     * Markdown: `[Approve](https://…)` stays those characters, never a link.
     */
    public static function plain(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', $text);
    }

    /** A moment (ISO 8601; null: now) as people read it: "8 December 2026, 14:05", in the frame's time zone (a store's) and the language. */
    public static function when(?string $at, string $lang): string
    {
        $moment = ($at !== null && $at !== '' ? Carbon::parse($at) : Carbon::now())->setTimezone(app(MailFrames::class)->frame($lang)->zone());
        $moment->locale($lang);

        return $moment->translatedFormat('j F Y, H:i');
    }

    /** The site's name, as the emails show it (the panel's mail brand). */
    public static function site(): string
    {
        return app(Panel::class)->mailBrand()->name;
    }

    /** @param  array<string, string|int>  $data */
    private function subject(array $data): string
    {
        $stored = app(EmailSettings::class)->subject(static::key(), $this->lang);
        if ($stored === null) {
            return $this->text('subject', $data);
        }
        foreach ($data as $name => $value) {
            $stored = str_replace([':'.$name, '{'.$name.'}'], (string) $value, $stored);
        }

        return $stored;
    }

    private function definition(): EmailDefinition
    {
        return app(Emails::class)->get(static::key()) ?? throw new LogicException('The account email "'.static::key().'" isn\'t registered.');
    }
}
