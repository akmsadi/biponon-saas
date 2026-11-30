<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'status', 'settings', 'created_by'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    /**
     * Every organization setting and the value used while it is not set.
     *
     * @var array{contact_email: ?string, phone: ?string, address: ?string, timezone: string, currency: string, default_warehouse_id: ?int, default_reorder_level: ?int}
     */
    public const SETTING_DEFAULTS = [
        'contact_email' => null,
        'phone' => null,
        'address' => null,
        'timezone' => 'Asia/Dhaka',
        'currency' => 'BDT',
        'default_warehouse_id' => null,
        'default_reorder_level' => null,
        'shop_enabled' => false,
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'requires_payment' => 'boolean',
            'paid_until' => 'datetime',
            'payment_reminder_sent_at' => 'datetime',
        ];
    }

    /**
     * Whether members may use the organization. Organizations that pay monthly keep access until their paid
     * month ends plus a few grace days; organizations created by a super-admin never pay.
     */
    public function hasPaidAccess(): bool
    {
        if (! $this->requires_payment) {
            return true;
        }

        return $this->paid_until !== null && now()->lessThan($this->graceEndsAt());
    }

    /**
     * The price of one month, for pages: a decimal string and an upper-case currency code.
     *
     * @return array{amount: string, currency: string}
     */
    public static function monthlyPrice(): array
    {
        return [
            'amount' => number_format(config('billing.monthly_amount') / 100, 2, '.', ''),
            'currency' => strtoupper(config('billing.currency')),
        ];
    }

    /**
     * free = never pays (created by a super-admin); awaiting_first_payment = signed up, never paid; active =
     * inside a paid month; grace = month over but still usable for a few days; expired = locked until paid.
     */
    public function billingStatus(): string
    {
        return match (true) {
            ! $this->requires_payment => 'free',
            $this->paid_until === null => 'awaiting_first_payment',
            $this->paid_until->isFuture() => 'active',
            $this->hasPaidAccess() => 'grace',
            default => 'expired',
        };
    }

    /**
     * When access stops if nobody pays: the end of the paid month plus the grace days.
     */
    public function graceEndsAt(): ?CarbonInterface
    {
        return $this->paid_until?->copy()->addDays((int) config('billing.grace_days'));
    }

    /**
     * Signed up but never paid: the first month is still waiting for payment.
     */
    public function isAwaitingFirstPayment(): bool
    {
        return $this->requires_payment && $this->paid_until === null;
    }

    /**
     * A slug for a new organization: the name's slug, with -2, -3… added while it is taken.
     */
    public static function uniqueSlugFor(string $name): string
    {
        $base = Str::slug($name) ?: 'organization';
        $slug = $base;

        for ($suffix = 2; self::where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }

    /**
     * A setting's value, or its default while unset.
     */
    public function setting(string $key): mixed
    {
        return ($this->settings ?? [])[$key] ?? self::SETTING_DEFAULTS[$key];
    }

    /**
     * Store some settings, keeping the others.
     *
     * @param  array<string, mixed>  $values
     */
    public function putSettings(array $values): void
    {
        $this->settings = [...($this->settings ?? []), ...array_intersect_key($values, self::SETTING_DEFAULTS)];
    }

    /**
     * The default warehouse for operations, while it still exists and is active.
     */
    public function defaultWarehouseId(): ?int
    {
        $warehouseId = $this->setting('default_warehouse_id');

        if ($warehouseId === null) {
            return null;
        }

        return $this->warehouses()->whereKey($warehouseId)->where('is_active', true)->exists() ? (int) $warehouseId : null;
    }

    /**
     * Whether the online shop lists products and takes orders: the organization is active and paid up, its
     * admin opened the shop, and the default warehouse that web orders ship from is still active.
     */
    public function shopIsOpen(): bool
    {
        return $this->status === 'active'
            && $this->hasPaidAccess()
            && (bool) $this->setting('shop_enabled')
            && $this->defaultWarehouseId() !== null;
    }

    /**
     * The organization's page on the public shop (SHOP_URL + slug), or null when no shop address is configured.
     */
    public function shopLink(): ?string
    {
        $shopUrl = config('app.shop_url');

        return $shopUrl ? rtrim($shopUrl, '/').'/'.$this->slug : null;
    }

    /**
     * The next sales order sequence number. Call inside a transaction: it locks the organization row so two
     * orders created at once cannot take the same number.
     */
    public function nextSalesOrderSequence(): int
    {
        self::whereKey($this->id)->lockForUpdate()->first();

        return ($this->salesOrders()->max('sequence') ?? 0) + 1;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role', 'status', 'joined_at')->withTimestamps();
    }

    /**
     * Roles a member can hold, from most to least privileged.
     */
    public const ROLES = ['admin', 'manager', 'member'];

    /**
     * A suspended organization is hidden from all its members until a super-admin reactivates it.
     */
    public const STATUSES = ['active', 'suspended'];

    /**
     * Whether a role includes everything the minimum role may do (admin > manager > member).
     */
    public static function roleIncludes(?string $role, string $minimum): bool
    {
        $rank = array_search($role, self::ROLES, true);

        return $rank !== false && $rank <= array_search($minimum, self::ROLES, true);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrganizationPayment::class);
    }

    /**
     * Whether the user is an active admin of this organization.
     */
    public function hasAdmin(User $user): bool
    {
        return $this->admins()->whereKey($user->id)->exists();
    }

    /**
     * Active members with the admin role.
     */
    public function admins(): BelongsToMany
    {
        return $this->users()->wherePivot('role', 'admin')->wherePivot('status', 'active');
    }

    public function colors(): HasMany
    {
        return $this->hasMany(Color::class);
    }

    public function sizes(): HasMany
    {
        return $this->hasMany(Size::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function productVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function serialNumbers(): HasMany
    {
        return $this->hasMany(SerialNumber::class);
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }
}
