<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Notifications\PaymentDueSoonNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Emails the admins of every paying organization whose month ends within BILLING_REMINDER_DAYS. Each paid month
 * gets one reminder: payment_reminder_sent_at is compared with the start of that month's reminder window, so a
 * new payment (which moves paid_until) makes the organization due for a reminder again next time.
 */
#[Signature('biponon:billing-reminders')]
#[Description('Email admins whose paid month ends soon')]
class BillingRemindersCommand extends Command
{
    public function handle(): int
    {
        $days = (int) config('billing.reminder_days');
        $sent = 0;

        Organization::query()
            ->where('requires_payment', true)
            ->where('status', 'active')
            ->whereBetween('paid_until', [now(), now()->addDays($days)])
            ->each(function (Organization $organization) use ($days, &$sent): void {
                $windowStart = $organization->paid_until->copy()->subDays($days);

                if ($organization->payment_reminder_sent_at?->greaterThanOrEqualTo($windowStart)) {
                    return;
                }

                $admins = $organization->admins()->get();

                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new PaymentDueSoonNotification($organization));
                    $sent++;
                }

                $organization->forceFill(['payment_reminder_sent_at' => now()])->save();
            });

        $this->components->info("Reminders sent for {$sent} organization(s).");

        return self::SUCCESS;
    }
}
