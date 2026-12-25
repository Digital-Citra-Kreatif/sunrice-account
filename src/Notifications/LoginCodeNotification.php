<?php

declare(strict_types=1);

namespace Sunrice\Account\Notifications;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Notifications\Messages\MailMessage;
use Sunrice\Account\Emails\AccountEmail;
use Sunrice\Account\Emails\Emails;

/** An emailed sign-in code, encrypted in the queue. */
final class LoginCodeNotification extends AccountEmail implements ShouldBeEncrypted
{
    public function __construct(#[\SensitiveParameter] public readonly string $code, public readonly int $minutes, string $lang)
    {
        parent::__construct($lang);
    }

    public static function key(): string
    {
        return Emails::LOGIN_CODE;
    }

    protected function data(mixed $notifiable): array
    {
        return ['code' => $this->code, 'minutes' => $this->minutes];
    }

    protected function build(MailMessage $mail, mixed $notifiable): MailMessage
    {
        return $mail->line($this->text('intro'));
    }

    /** The code in a panel, how long it works under it, and "if you didn't ask" in small print. */
    protected function view(mixed $notifiable): array
    {
        return [
            'heading' => $this->text('heading'),
            'preheader' => $this->text('expires', ['minutes' => $this->minutes]),
            'code' => $this->code,
            'codeNote' => $this->text('expires', ['minutes' => $this->minutes]),
            'notes' => [$this->text('ignore')],
        ];
    }
}
