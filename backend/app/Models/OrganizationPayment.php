<?php

namespace App\Models;

use Database\Factories\OrganizationPaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One month of access, paid through Stripe Checkout.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $paid_by
 * @property string $stripe_checkout_session_id
 * @property string|null $stripe_payment_intent_id
 * @property int $amount Smallest currency unit, e.g. cents.
 * @property string $currency Lower-case ISO 4217 code, as Stripe sends it.
 * @property Carbon $period_starts_at
 * @property Carbon $period_ends_at
 * @property Carbon $paid_at
 * @property string|null $receipt_url
 */
class OrganizationPayment extends Model
{
    /** @use HasFactory<OrganizationPaymentFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'paid_by',
        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'amount',
        'currency',
        'period_starts_at',
        'period_ends_at',
        'paid_at',
        'receipt_url',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'period_starts_at' => 'datetime',
            'period_ends_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
