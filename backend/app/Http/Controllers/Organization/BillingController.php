<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Billing\RecordOrganizationPayment;
use App\Actions\Billing\StripeCheckout;
use App\Concerns\ScopesToOrganization;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Monthly payment for organizations that signed themselves up. Members land here while the organization
 * has no paid month left; only admins pay.
 */
class BillingController extends Controller
{
    use ScopesToOrganization;

    public function show(Request $request): Response|RedirectResponse
    {
        $organization = $this->organization($request);

        if (! $organization->requires_payment) {
            return to_route('dashboard');
        }

        return Inertia::render('auth/payment', [
            'organization' => ['name' => $organization->name],
            'status' => $this->status($organization),
            'paidUntil' => $organization->paid_until?->toIso8601String(),
            'graceEndsAt' => $organization->paid_until?->copy()->addDays((int) config('billing.grace_days'))->toIso8601String(),
            'price' => Organization::monthlyPrice(),
            'canPay' => $this->roleIncludes($request, 'admin'),
        ]);
    }

    /**
     * Send an admin to Stripe Checkout to pay for one month.
     */
    public function checkout(Request $request, StripeCheckout $checkout): HttpResponse
    {
        $organization = $this->organization($request);

        abort_unless($organization->requires_payment, 404);

        try {
            $url = $checkout->createSession($organization, $request->user());
        } catch (RequestException $exception) {
            report($exception);

            Inertia::flash('toast', ['type' => 'error', 'message' => __('Payment could not be started. Please try again in a moment.')]);

            return back();
        }

        return Inertia::location($url);
    }

    /**
     * Stripe sends the payer back here. The payment is checked with Stripe directly, so the month is added
     * straight away even if the webhook has not arrived yet.
     */
    public function success(Request $request, StripeCheckout $checkout, RecordOrganizationPayment $recordPayment): RedirectResponse
    {
        $organization = $this->organization($request);
        $sessionId = $request->query('session_id');

        if (! is_string($sessionId) || $sessionId === '') {
            return to_route('billing.show');
        }

        try {
            $session = $checkout->retrieveSession($sessionId);
        } catch (RequestException $exception) {
            report($exception);

            Inertia::flash('toast', ['type' => 'error', 'message' => __('We could not confirm the payment yet. Refresh this page in a minute.')]);

            return to_route('billing.show');
        }

        abort_unless(($session['metadata']['organization_id'] ?? null) === (string) $organization->id, 404);

        if ($recordPayment->handle($session) === null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('Your payment is still being processed. This page updates once Stripe confirms it.')]);

            return to_route('billing.show');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Thank you! Your organization is paid until :date.', [
            'date' => $organization->refresh()->paid_until->timezone($organization->setting('timezone'))->format('j M Y'),
        ])]);

        return to_route('dashboard');
    }

    /**
     * awaiting_first_payment = signed up, never paid; active = inside a paid month; grace = month over but still
     * usable for a few days; expired = locked until the next payment.
     */
    private function status(Organization $organization): string
    {
        return match (true) {
            $organization->isAwaitingFirstPayment() => 'awaiting_first_payment',
            $organization->paid_until->isFuture() => 'active',
            $organization->hasPaidAccess() => 'grace',
            default => 'expired',
        };
    }
}
