<?php

namespace App\Actions\Billing;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Talks to Stripe Checkout through its HTTP API: one-time payments, each buying one month.
 */
class StripeCheckout
{
    private const API = 'https://api.stripe.com/v1';

    /**
     * Start a Checkout session for one month of the organization and return the Stripe page to send the
     * payer to. The organization and payer travel in the session's metadata, so the webhook can find them.
     */
    public function createSession(Organization $organization, User $payer): string
    {
        $response = $this->client()->post(self::API.'/checkout/sessions', [
            'mode' => 'payment',
            'customer_email' => $payer->email,
            'client_reference_id' => (string) $organization->id,
            'metadata' => [
                'organization_id' => (string) $organization->id,
                'user_id' => (string) $payer->id,
            ],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => config('billing.currency'),
                    'unit_amount' => config('billing.monthly_amount'),
                    ...$this->product(),
                ],
            ]],
            // Stripe swaps the placeholder for the real session id; it must not be URL-encoded.
            'success_url' => route('billing.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('billing.show'),
        ])->throw();

        return $response->json('url');
    }

    /**
     * A Checkout session as Stripe holds it, with its payment intent and charge expanded for the receipt link.
     *
     * @return array<string, mixed>
     */
    public function retrieveSession(string $sessionId): array
    {
        return $this->client()
            ->get(self::API.'/checkout/sessions/'.rawurlencode($sessionId), ['expand' => ['payment_intent.latest_charge']])
            ->throw()
            ->json();
    }

    /**
     * The configured Stripe product, or an inline one when none is set.
     *
     * @return array{product: string}|array{product_data: array{name: string}}
     */
    private function product(): array
    {
        $productId = config('services.stripe.monthly_product');

        return filled($productId)
            ? ['product' => $productId]
            : ['product_data' => ['name' => config('app.name').' — one month']];
    }

    private function client(): PendingRequest
    {
        return Http::asForm()->withToken((string) config('services.stripe.secret'))->timeout(20);
    }
}
