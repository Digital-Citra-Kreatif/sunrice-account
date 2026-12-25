<?php

declare(strict_types=1);

namespace Sunrice\Account\Notifications;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Notifications\Messages\MailMessage;
use Sunrice\Account\Emails\AccountEmail;
use Sunrice\Account\Emails\Emails;
use Sunrice\Account\Routing\AccountRoutes;
use Sunrice\Account\Routing\AuthPortal;
use Sunrice\Admin\Support\AppUrl;

/** The site's password reset link (not the admin's), in the language it was asked in. Encrypted in the queue: it holds the token. */
final class ResetPasswordNotification extends AccountEmail implements ShouldBeEncrypted
{
    public function __construct(#[\SensitiveParameter] public readonly string $token, string $lang, public readonly ?string $portal = null)
    {
        parent::__construct($lang);
    }

    public static function key(): string
    {
        return Emails::RESET;
    }

    protected function build(MailMessage $mail, mixed $notifiable): MailMessage
    {
        $email = is_object($notifiable) && method_exists($notifiable, 'getEmailForPasswordReset') ? $notifiable->getEmailForPasswordReset() : '';
        $portal = ($this->portal ?? null) !== null && AuthPortal::exists($this->portal) ? $this->portal : null;
        $url = AppUrl::url(AccountRoutes::url('sunrice.account.password.reset', ['token' => $this->token, 'email' => is_string($email) ? $email : ''], $this->lang, portal: $portal));
        $broker = config('sunrice-account.auth.passwords') ?: config('auth.defaults.passwords', 'users');
        $minutes = config('auth.passwords.'.(is_string($broker) ? $broker : 'users').'.expire', 60);

        return $mail
            ->line($this->text('intro'))
            ->action($this->text('action'), $url)
            ->line($this->text('expires', ['minutes' => is_numeric($minutes) ? (int) $minutes : 60]))
            ->line($this->text('ignore'));
    }

    protected function view(mixed $notifiable): array
    {
        return ['heading' => $this->text('heading')];
    }
}
