<?php

declare(strict_types=1);

namespace Sunrice\Account\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Sunrice\Account\Emails\AccountEmail;
use Sunrice\Account\Emails\Emails;
use Sunrice\Account\Mail\MailFrames;

/**
 * To staff: someone created an account (in the site's main language): the name, email, when and how,
 * and a button to the account in the admin (a plugin's customer page, Account::mail()->accountUrlUsing()).
 */
final class NewRegistrationNotification extends AccountEmail
{
    /**
     * @param  string  $via  form, code or google (Registered::$via)
     * @param  string|null  $at  when (ISO 8601); null: when the email is drawn
     */
    public function __construct(
        public readonly string $name,
        public readonly string $email,
        string $lang,
        public readonly ?int $userId = null,
        public readonly string $via = 'form',
        public readonly ?string $at = null,
    ) {
        parent::__construct($lang);
    }

    public static function key(): string
    {
        return Emails::STAFF_REGISTRATION;
    }

    protected function data(mixed $notifiable): array
    {
        return ['name' => $this->name, 'email' => $this->email];
    }

    protected function view(mixed $notifiable): array
    {
        $how = in_array($this->via, ['form', 'code', 'google'], true) ? $this->text('via.'.$this->via) : $this->via;

        return [
            'heading' => $this->text('heading'),
            'details' => [
                $this->text('name') => $this->name,
                $this->text('email') => $this->email,
                $this->text('when') => self::when($this->at, $this->lang),
                $this->text('how') => $how,
            ],
        ];
    }

    protected function build(MailMessage $mail, mixed $notifiable): MailMessage
    {
        $mail->line($this->text('intro', ['site' => self::site(), 'name' => self::plain($this->name)]));
        $url = $this->userId !== null ? app(MailFrames::class)->accountUrl($this->userId) : null;

        return $url !== null ? $mail->action($this->text('action'), $url) : $mail;
    }
}
