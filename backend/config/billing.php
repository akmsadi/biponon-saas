<?php

/*
|--------------------------------------------------------------------------
| Billing
|--------------------------------------------------------------------------
|
| Organizations that sign themselves up (REGISTRATION_ENABLED) pay for one month at a time through
| Stripe Checkout; nothing renews automatically. Stripe keys live in config/services.php.
|
*/

return [

    // Price of one month, in the currency's smallest unit (5000 = $50.00).
    'monthly_amount' => (int) env('BILLING_MONTHLY_AMOUNT', 5000),

    // Lower-case ISO 4217 code that Stripe charges in.
    'currency' => strtolower(env('BILLING_CURRENCY', 'usd')),

    // Days members keep access after the paid month ends, before they are sent to the payment page.
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 3),

    // Admins are emailed once this many days before the paid month ends (biponon:billing-reminders, daily).
    'reminder_days' => (int) env('BILLING_REMINDER_DAYS', 3),

];
