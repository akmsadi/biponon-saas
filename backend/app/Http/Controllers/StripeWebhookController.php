<?php

namespace App\Http\Controllers;

use App\Actions\Billing\RecordOrganizationPayment;
use App\Actions\Billing\StripeCheckout;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Stripe's backup report of a finished Checkout, for payers who close the browser before returning to the
 * success page. Only requests signed with the webhook secret are trusted, and the session is fetched from
 * Stripe again before anything is recorded.
 */
class StripeWebhookController extends Controller
{
    /** Events that mean a Checkout session may now be paid. */
    private const PAID_EVENTS = ['checkout.session.completed', 'checkout.session.async_payment_succeeded'];

    public function __invoke(Request $request, StripeCheckout $checkout, RecordOrganizationPayment $recordPayment): Response
    {
        $secret = config('services.stripe.webhook_secret');

        abort_if(blank($secret), 404);

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (UnexpectedValueException|SignatureVerificationException) {
            return response('Invalid payload or signature.', 400);
        }

        $session = $event->data->object;

        // Sessions without an organization were not started by billing (e.g. made in the Stripe dashboard).
        if (in_array($event->type, self::PAID_EVENTS, true) && isset($session->metadata->organization_id)) {
            $recordPayment->handle($checkout->retrieveSession($session->id));
        }

        return response('OK');
    }
}
