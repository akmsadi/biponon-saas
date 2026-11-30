<?php

namespace Tests\Feature\Billing;

use App\Models\Organization;
use App\Models\User;
use App\Notifications\PaymentDueSoonNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BillingRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['billing.reminder_days' => 3]);
    }

    public function test_admins_are_reminded_once_when_the_paid_month_ends_within_three_days(): void
    {
        $this->freezeSecond();
        $organization = Organization::factory()->requiresPayment(now()->addDays(2))->create();
        $admin = User::factory()->withOrganization($organization, 'admin')->create();
        $manager = User::factory()->withOrganization($organization, 'manager')->create();
        Notification::fake();

        $this->artisan('biponon:billing-reminders')->assertSuccessful();
        $this->artisan('biponon:billing-reminders')->assertSuccessful();

        Notification::assertSentToTimes($admin, PaymentDueSoonNotification::class, 1);
        Notification::assertNotSentTo($manager, PaymentDueSoonNotification::class);
        $this->assertTrue($organization->refresh()->payment_reminder_sent_at->equalTo(now()));
    }

    public function test_the_reminder_mail_links_to_billing(): void
    {
        $organization = Organization::factory()->requiresPayment(now()->addDays(2))->create();
        $admin = User::factory()->withOrganization($organization, 'admin')->create();

        $mail = (new PaymentDueSoonNotification($organization))->toMail($admin);

        $this->assertSame(route('organization.settings.billing.edit'), $mail->actionUrl);
        $this->assertStringContainsString($organization->name, $mail->subject);
    }

    public function test_nobody_is_reminded_too_early_or_when_they_never_pay(): void
    {
        $later = Organization::factory()->requiresPayment(now()->addDays(5))->create();
        $free = Organization::factory()->create();
        $expired = Organization::factory()->requiresPayment(now()->subDay())->create();
        $suspended = Organization::factory()->requiresPayment(now()->addDay())->create(['status' => 'suspended']);
        $admins = collect([$later, $free, $expired, $suspended])
            ->map(fn (Organization $organization) => User::factory()->withOrganization($organization, 'admin')->create());
        Notification::fake();

        $this->artisan('biponon:billing-reminders')->assertSuccessful();

        Notification::assertNothingSentTo($admins);
    }

    public function test_the_next_paid_month_gets_its_own_reminder(): void
    {
        $this->freezeSecond();
        $organization = Organization::factory()->requiresPayment(now()->addDays(2))->create();
        $admin = User::factory()->withOrganization($organization, 'admin')->create();
        Notification::fake();

        $this->artisan('biponon:billing-reminders');

        // Paid for another month; a month later that one is about to end too.
        $organization->forceFill(['paid_until' => $organization->paid_until->addMonthNoOverflow()])->save();
        $this->travel(1)->months();
        $this->artisan('biponon:billing-reminders');

        Notification::assertSentToTimes($admin, PaymentDueSoonNotification::class, 2);
    }
}
