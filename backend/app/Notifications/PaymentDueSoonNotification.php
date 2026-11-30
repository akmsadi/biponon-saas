<?php

namespace App\Notifications;

use App\Models\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an organization's admins that its paid month ends soon. Nothing renews automatically, so without a new
 * payment members are locked out once the grace days are over.
 */
class PaymentDueSoonNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Organization $organization) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $timezone = $this->organization->setting('timezone');

        return (new MailMessage)
            ->subject(__(':organization: your paid month ends on :date', [
                'organization' => $this->organization->name,
                'date' => $this->organization->paid_until->timezone($timezone)->format('j M Y'),
            ]))
            ->line(__(':organization is paid until :date. Payments do not renew automatically.', [
                'organization' => $this->organization->name,
                'date' => $this->organization->paid_until->timezone($timezone)->format('j M Y, H:i'),
            ]))
            ->line(__('Pay for another month before :date to keep your team working without interruption.', [
                'date' => $this->organization->graceEndsAt()->timezone($timezone)->format('j M Y'),
            ]))
            ->action(__('Pay for another month'), route('organization.settings.billing.edit'))
            ->line(__('Paying early adds the new month after the one already paid.'));
    }
}
