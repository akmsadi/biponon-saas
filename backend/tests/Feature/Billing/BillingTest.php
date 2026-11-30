<?php

namespace Tests\Feature\Billing;

use App\Models\Organization;
use App\Models\OrganizationPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION_URL = 'api.stripe.com/v1/checkout/sessions*';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.stripe.secret' => 'sk_test_secret',
            'services.stripe.webhook_secret' => 'whsec_test',
            'services.stripe.monthly_product' => null,
            'billing.monthly_amount' => 5000,
            'billing.currency' => 'usd',
            'billing.grace_days' => 3,
        ]);
    }

    private function memberOf(Organization $organization, string $role = 'admin'): User
    {
        return User::factory()->withOrganization($organization, $role)->create();
    }

    /**
     * A Checkout session as Stripe returns it with the payment intent expanded.
     *
     * @return array<string, mixed>
     */
    private function paidSession(Organization $organization, array $overrides = []): array
    {
        return [
            'id' => 'cs_test_123',
            'mode' => 'payment',
            'payment_status' => 'paid',
            'amount_total' => 5000,
            'currency' => 'usd',
            'metadata' => ['organization_id' => (string) $organization->id, 'user_id' => null],
            'payment_intent' => [
                'id' => 'pi_123',
                'latest_charge' => ['receipt_url' => 'https://pay.stripe.com/receipts/abc'],
            ],
            ...$overrides,
        ];
    }

    /**
     * Sign a webhook body the way Stripe does.
     */
    private function postWebhook(array $event, string $secret = 'whsec_test')
    {
        $payload = json_encode($event);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        return $this->call('POST', route('stripe.webhook'), server: [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], content: $payload);
    }

    public function test_an_unpaid_organization_sends_members_to_the_payment_page(): void
    {
        $organization = Organization::factory()->requiresPayment()->create();

        $this->actingAs($this->memberOf($organization))
            ->get(route('dashboard'))
            ->assertRedirect(route('billing.show'));

        $this->actingAs($this->memberOf($organization))
            ->get(route('billing.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/payment')
                ->where('status', 'awaiting_first_payment')
                ->where('price', ['amount' => '50.00', 'currency' => 'USD'])
                ->where('canPay', true));
    }

    public function test_organizations_that_never_pay_are_not_affected(): void
    {
        $organization = Organization::factory()->create();
        $admin = $this->memberOf($organization);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('billing.show'))->assertRedirect(route('dashboard'));
    }

    public function test_access_continues_through_the_grace_days_and_stops_after(): void
    {
        $this->freezeSecond();
        $organization = Organization::factory()->requiresPayment(now()->subDays(2))->create();
        $admin = $this->memberOf($organization);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('billing.show'))->assertRedirect(route('organization.settings.billing.edit'));
        $this->actingAs($admin)->get(route('organization.settings.billing.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('status', 'grace'));

        $this->travel(2)->days();

        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('billing.show'));
        $this->actingAs($admin)->get(route('billing.show'))
            ->assertInertia(fn (Assert $page) => $page->where('status', 'expired'));
    }

    public function test_only_admins_can_pay(): void
    {
        Http::preventStrayRequests();
        $organization = Organization::factory()->requiresPayment()->create();
        $manager = $this->memberOf($organization, 'manager');

        $this->actingAs($manager)->get(route('billing.show'))
            ->assertInertia(fn (Assert $page) => $page->where('canPay', false));

        $this->actingAs($manager)->post(route('billing.checkout'))->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_checkout_sends_the_admin_to_stripe_for_one_month(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::SESSION_URL => Http::response(['id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123'])]);
        $organization = Organization::factory()->requiresPayment()->create();
        $admin = $this->memberOf($organization);

        $this->actingAs($admin)
            ->post(route('billing.checkout'))
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request->hasHeader('Authorization', 'Bearer sk_test_secret')
            && $request['mode'] === 'payment'
            && $request['customer_email'] === $admin->email
            && $request['metadata']['organization_id'] === (string) $organization->id
            && $request['metadata']['user_id'] === (string) $admin->id
            && $request['line_items'][0]['price_data']['unit_amount'] === 5000
            && $request['line_items'][0]['price_data']['currency'] === 'usd'
            && $request['success_url'] === route('billing.success').'?session_id={CHECKOUT_SESSION_ID}');
    }

    public function test_a_stripe_error_keeps_the_admin_on_the_payment_page(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::SESSION_URL => Http::response(['error' => ['message' => 'Invalid API key']], 401)]);
        $organization = Organization::factory()->requiresPayment()->create();

        $this->actingAs($this->memberOf($organization))
            ->from(route('billing.show'))
            ->post(route('billing.checkout'))
            ->assertRedirect(route('billing.show'))
            ->assertInertiaFlash('toast.type', 'error');
    }

    public function test_returning_from_stripe_adds_one_month_once(): void
    {
        $this->freezeSecond();
        Http::preventStrayRequests();
        $organization = Organization::factory()->requiresPayment()->create();
        $admin = $this->memberOf($organization);
        Http::fake([self::SESSION_URL => Http::response($this->paidSession($organization, [
            'metadata' => ['organization_id' => (string) $organization->id, 'user_id' => (string) $admin->id],
        ]))]);

        $this->actingAs($admin)
            ->get(route('billing.success', ['session_id' => 'cs_test_123']))
            ->assertRedirect(route('dashboard'))
            ->assertInertiaFlash('toast.type', 'success');

        // Coming back to the same link (or the webhook arriving later) does not add another month.
        $this->actingAs($admin)->get(route('billing.success', ['session_id' => 'cs_test_123']));

        $this->assertTrue($organization->refresh()->paid_until->equalTo(now()->addMonthNoOverflow()));
        $this->assertDatabaseCount('organization_payments', 1);
        $this->assertDatabaseHas('organization_payments', [
            'organization_id' => $organization->id,
            'paid_by' => $admin->id,
            'stripe_payment_intent_id' => 'pi_123',
            'amount' => 5000,
            'currency' => 'usd',
            'receipt_url' => 'https://pay.stripe.com/receipts/abc',
        ]);
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    }

    public function test_paying_early_adds_the_month_after_the_paid_one(): void
    {
        $this->freezeSecond();
        Http::preventStrayRequests();
        $paidUntil = now()->addDays(10);
        $organization = Organization::factory()->requiresPayment($paidUntil)->create();
        Http::fake([self::SESSION_URL => Http::response($this->paidSession($organization))]);

        $this->actingAs($this->memberOf($organization))
            ->get(route('billing.success', ['session_id' => 'cs_test_123']))
            ->assertRedirect(route('organization.settings.billing.edit'));

        $this->assertTrue($organization->refresh()->paid_until->equalTo($paidUntil->copy()->addMonthNoOverflow()));
    }

    public function test_an_unpaid_session_adds_nothing(): void
    {
        Http::preventStrayRequests();
        $organization = Organization::factory()->requiresPayment()->create();
        Http::fake([self::SESSION_URL => Http::response($this->paidSession($organization, ['payment_status' => 'unpaid']))]);

        $this->actingAs($this->memberOf($organization))
            ->get(route('billing.success', ['session_id' => 'cs_test_123']))
            ->assertRedirect(route('billing.show'));

        $this->assertNull($organization->refresh()->paid_until);
        $this->assertDatabaseCount('organization_payments', 0);
    }

    public function test_a_session_paid_for_another_organization_is_refused(): void
    {
        Http::preventStrayRequests();
        $organization = Organization::factory()->requiresPayment()->create();
        $other = Organization::factory()->requiresPayment()->create();
        Http::fake([self::SESSION_URL => Http::response($this->paidSession($other))]);

        $this->actingAs($this->memberOf($organization))
            ->get(route('billing.success', ['session_id' => 'cs_test_123']))
            ->assertNotFound();

        $this->assertDatabaseCount('organization_payments', 0);
    }

    public function test_the_webhook_records_a_payment_the_payer_never_returned_from(): void
    {
        Http::preventStrayRequests();
        $organization = Organization::factory()->requiresPayment()->create();
        Http::fake([self::SESSION_URL => Http::response($this->paidSession($organization))]);

        $this->postWebhook([
            'id' => 'evt_1',
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_123', 'object' => 'checkout.session', 'metadata' => ['organization_id' => (string) $organization->id]]],
        ])->assertOk();

        $this->assertTrue($organization->refresh()->hasPaidAccess());
        $this->assertSame(1, OrganizationPayment::count());
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.stripe.com/v1/checkout/sessions/cs_test_123'));
    }

    public function test_the_webhook_refuses_a_bad_signature(): void
    {
        Http::preventStrayRequests();
        $organization = Organization::factory()->requiresPayment()->create();

        $this->postWebhook([
            'id' => 'evt_1',
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_123', 'metadata' => ['organization_id' => (string) $organization->id]]],
        ], secret: 'whsec_wrong')->assertStatus(400);

        $this->assertNull($organization->refresh()->paid_until);
        Http::assertNothingSent();
    }

    public function test_the_webhook_ignores_sessions_not_started_by_billing(): void
    {
        Http::preventStrayRequests();

        $this->postWebhook([
            'id' => 'evt_1',
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_999', 'metadata' => []]],
        ])->assertOk();

        Http::assertNothingSent();
    }

    public function test_admins_see_billing_with_their_payment_history(): void
    {
        $organization = Organization::factory()->requiresPayment(now()->addDays(20))->create();
        $admin = $this->memberOf($organization);
        OrganizationPayment::factory()->for($organization)->create([
            'paid_by' => $admin->id,
            'paid_at' => now()->subDays(40),
            'receipt_url' => 'https://pay.stripe.com/receipts/old',
        ]);
        $latest = OrganizationPayment::factory()->for($organization)->create(['paid_at' => now()->subDays(10)]);
        OrganizationPayment::factory()->create();

        $this->actingAs($admin)
            ->get(route('organization.settings.billing.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('organization/settings/billing')
                ->where('status', 'active')
                ->where('auth.can.manageBilling', true)
                ->has('payments', 2)
                ->where('payments.0.id', $latest->id)
                ->where('payments.0.amount', '50.00')
                ->where('payments.0.currency', 'USD')
                ->where('payments.1.paid_by', $admin->name)
                ->where('payments.1.receipt_url', 'https://pay.stripe.com/receipts/old'));
    }

    public function test_billing_is_for_admins_of_paying_organizations_only(): void
    {
        $paying = Organization::factory()->requiresPayment(now()->addDays(20))->create();
        $manager = $this->memberOf($paying, 'manager');

        $this->actingAs($manager)->get(route('organization.settings.billing.edit'))->assertForbidden();
        $this->actingAs($manager)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manageBilling', false));

        $freeAdmin = $this->memberOf(Organization::factory()->create());

        $this->actingAs($freeAdmin)->get(route('organization.settings.billing.edit'))->assertNotFound();
        $this->actingAs($freeAdmin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manageBilling', false));
    }
}
