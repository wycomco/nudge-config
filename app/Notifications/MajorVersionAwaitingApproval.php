<?php

namespace App\Notifications;

use App\Filament\Resources\MajorOperatingSystemResource;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to all admins when the SOFA sync added a major version. It stays inactive
 * (never targeted) until an admin approves it in the panel.
 */
class MajorVersionAwaitingApproval extends Notification
{
    /**
     * @param  list<string>  $majors
     */
    public function __construct(public readonly array $majors) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $names = implode(', ', $this->majors);

        return (new MailMessage)
            ->subject("Nudge Config: {$names} waits for approval")
            ->line("The SOFA sync added {$names}. It is inactive, so no Mac is asked to upgrade to it yet.")
            ->line('Before you approve it, check the installer app path and the "about update" URL. After approval, configurations without a maximum major version target it once its first release is older than their deferral days.')
            ->action('Review major versions', MajorOperatingSystemResource::getUrl('index'));
    }
}
