<?php

declare(strict_types=1);

namespace Sunrice\Account\Notifications;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use LogicException;
use Sunrice\Account\Auth\Verification;
use Sunrice\Account\Emails\AccountEmail;
use Sunrice\Account\Emails\Emails;

/** The link that verifies an account's email address, in the language it was sent in. Encrypted in the queue: `$return` can hold a token (an invitation). */
final class VerifyEmailNotification extends AccountEmail implements ShouldBeEncrypted
{
    /** @param  string|null  $return  where the link leads on to once it has signed the account in (an address of this site) */
    public function __construct(string $lang, public readonly ?string $return = null, public readonly ?string $portal = null)
    {
        parent::__construct($lang);
    }

    public static function key(): string
    {
        return Emails::VERIFY;
    }

    protected function build(MailMessage $mail, mixed $notifiable): MailMessage
    {
        if (! $notifiable instanceof Model || ! $notifiable instanceof Authenticatable) {
            throw new LogicException('Only users verify their email.');
        }

        return $mail
            ->line($this->text('intro'))
            ->action($this->text('action'), Verification::url($notifiable, $this->lang, $this->return, $this->portal ?? null))
            ->line($this->text('ignore'));
    }

    protected function view(mixed $notifiable): array
    {
        return ['heading' => $this->text('heading')];
    }
}
