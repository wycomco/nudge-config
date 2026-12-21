<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to all admins when the scheduled SOFA sync fails (at most once a day).
 */
class SofaSyncFailed extends Notification
{
    public function __construct(public readonly string $error) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->error()
            ->subject('Nudge Config: SOFA sync failed')
            ->line('The scheduled sync with the SOFA feed failed. Nothing was changed.')
            ->line($this->error)
            ->line('macOS versions and hardware models stay as they are until the next successful sync.');
    }
}
