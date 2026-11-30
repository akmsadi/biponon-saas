<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\OrganizationPayment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<OrganizationPayment>
 */
class OrganizationPaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->subDays(10);

        return [
            'organization_id' => Organization::factory()->requiresPayment(),
            'stripe_checkout_session_id' => 'cs_test_'.Str::random(24),
            'stripe_payment_intent_id' => 'pi_'.Str::random(24),
            'amount' => 5000,
            'currency' => 'usd',
            'period_starts_at' => $start,
            'period_ends_at' => $start->copy()->addMonthNoOverflow(),
            'paid_at' => $start,
            'receipt_url' => null,
        ];
    }
}
