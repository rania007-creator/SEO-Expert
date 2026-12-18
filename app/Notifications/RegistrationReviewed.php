<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a new user the outcome of the administrator's review of their registration. */
class RegistrationReviewed extends Notification
{
    public function __construct(private bool $approved) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject(config('app.name').': your registration was '.($this->approved ? 'approved' : 'not approved'));

        return $this->approved
            ? $mail->line('Your registration was approved. You can now sign in.')->action('Sign in', route('login'))
            : $mail->line('Your registration was not approved. If you think this is a mistake, contact the platform administrator.');
    }
}
