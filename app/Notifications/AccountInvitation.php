<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email with a link for a new user to set their own password (the administrator never sees it). */
class AccountInvitation extends Notification
{
    public function __construct(public string $token, public string $invitedBy) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = intdiv((int) config('auth.passwords.invitations.expire'), 1440);

        return (new MailMessage)
            ->subject('Your ML Doctors CMS login')
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->invitedBy.' has created a login for you on the ML Doctors case management system.')
            ->action('Set your password', url('/invitation/'.$this->token.'?email='.urlencode($notifiable->email)))
            ->line('The link works for '.$days.' days. Once you have set your password, you can sign in as soon as your account is approved.')
            ->line('If you were not expecting this, you can ignore this email.');
    }
}
