<?php

namespace App\Actions\Billing;

use App\Models\Organization;
use App\Models\OrganizationPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Turns a paid Stripe Checkout session into one more month for its organization. Both the success page and
 * the webhook call it; the session id is recorded once, so the same payment never adds two months.
 */
class RecordOrganizationPayment
{
    /**
     * @param  array<string, mixed>  $session  A Checkout session from StripeCheckout::retrieveSession().
     * @return OrganizationPayment|null The payment, or null when the session is not a paid one-month payment.
     */
    public function handle(array $session): ?OrganizationPayment
    {
        if (($session['mode'] ?? null) !== 'payment' || ($session['payment_status'] ?? null) !== 'paid') {
            return null;
        }

        $organizationId = $session['metadata']['organization_id'] ?? null;

        if ($organizationId === null || ! Organization::whereKey($organizationId)->exists()) {
            return null;
        }

        return DB::transaction(function () use ($session, $organizationId): OrganizationPayment {
            // Locked so the success page and the webhook, arriving together, cannot both add a month.
            $organization = Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();

            $existing = OrganizationPayment::firstWhere('stripe_checkout_session_id', $session['id']);

            if ($existing !== null) {
                return $existing;
            }

            // Paying early adds the month after the one already paid; otherwise the month starts now.
            $startsAt = $organization->paid_until?->isFuture() ? $organization->paid_until->copy() : now();
            $endsAt = $startsAt->copy()->addMonthNoOverflow();
            $paymentIntent = $session['payment_intent'] ?? null;

            $payment = $organization->payments()->create([
                'paid_by' => User::whereKey($session['metadata']['user_id'] ?? null)->value('id'),
                'stripe_checkout_session_id' => $session['id'],
                'stripe_payment_intent_id' => is_array($paymentIntent) ? $paymentIntent['id'] : $paymentIntent,
                'amount' => (int) $session['amount_total'],
                'currency' => $session['currency'],
                'period_starts_at' => $startsAt,
                'period_ends_at' => $endsAt,
                'paid_at' => now(),
                'receipt_url' => is_array($paymentIntent) ? ($paymentIntent['latest_charge']['receipt_url'] ?? null) : null,
            ]);

            $organization->forceFill(['paid_until' => $endsAt])->save();

            return $payment;
        });
    }
}
