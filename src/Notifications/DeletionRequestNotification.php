<?php

declare(strict_types=1);

namespace Sunrice\Account\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Sunrice\Account\Emails\AccountEmail;
use Sunrice\Account\Emails\Emails;
use Sunrice\Account\Mail\MailFrames;

/** To staff: an account asked to be deleted (in the site's main language): who, when, and a button to the account. */
final class DeletionRequestNotification extends AccountEmail
{
    public function __construct(
        public readonly string $name,
        public readonly string $email,
        string $lang,
        public readonly ?int $userId = null,
        public readonly ?string $at = null,
    ) {
        parent::__construct($lang);
    }

    public static function key(): string
    {
        return Emails::STAFF_DELETION;
    }

    protected function data(mixed $notifiable): array
    {
        return ['name' => $this->name, 'email' => $this->email];
    }

    protected function view(mixed $notifiable): array
    {
        return [
            'heading' => $this->text('heading'),
            'details' => [
                $this->text('name') => $this->name,
                $this->text('email') => $this->email,
                $this->text('when') => self::when($this->at, $this->lang),
            ],
        ];
    }

    protected function build(MailMessage $mail, mixed $notifiable): MailMessage
    {
        $mail->line($this->text('intro', ['site' => self::site(), 'name' => self::plain($this->name)]))->line($this->text('next'));
        $url = $this->userId !== null ? app(MailFrames::class)->accountUrl($this->userId) : null;

        return $url !== null ? $mail->action($this->text('action'), $url) : $mail;
    }
}
