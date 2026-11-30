<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'tenant_id',
        'customer_id',
        'customer_name',
        'appointment_id',
        'roadside_request_id',
        'served_by',
        'invoice_number',
        'subtotal',
        'discount',
        'tax',
        'final_amount',
        'platform_commission',
        'shop_net_revenue',
        'commission_rate_applied',
        'payment_method',
        'status',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax' => 'decimal:2',
        'final_amount' => 'decimal:2',
        'platform_commission' => 'decimal:2',
        'shop_net_revenue' => 'decimal:2',
        'commission_rate_applied' => 'decimal:2',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function roadSideRequest(): BelongsTo
    {
        return $this->belongsTo(RoadSideRequest::class, 'roadside_request_id');
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'served_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    // ─────────────────────────────────────────
    // Commission helpers
    // ─────────────────────────────────────────

    /**
     * Calculate and apply platform commission on this sale.
     * Call BEFORE save() on a new Sale instance.
     *
     * @param  float  $rate  Commission % (0-100). e.g. 10.00 for 10%.
     */
    public function applyCommission(float $rate): self
    {
        // Clamp rate to a valid 0–100 range
        $rate = max(0.0, min(100.0, $rate));

        $finalAmount = round((float) $this->final_amount, 2);

        $this->commission_rate_applied = round($rate, 2);
        $this->platform_commission = round($finalAmount * ($rate / 100), 2);
        $this->shop_net_revenue = round($finalAmount - $this->platform_commission, 2);

        return $this;
    }

    /**
     * Recalculate accurate money totals (2dp) from subtotal, discount and tax.
     * final_amount = subtotal - discount + tax. Returns $this.
     */
    public function recalculateTotals(): self
    {
        $subtotal = round((float) $this->subtotal, 2);
        $discount = round((float) $this->discount, 2);
        $tax = round((float) $this->tax, 2);

        $this->subtotal = $subtotal;
        $this->discount = $discount;
        $this->tax = $tax;
        $this->final_amount = round($subtotal - $discount + $tax, 2);

        return $this;
    }

    /**
     * Create a paid Sale automatically from a completed appointment.
     * Records the service price as a single SaleItem (item_type = 'service').
     */
    public static function createFromAppointment(Appointment $appointment, ?Employee $employee = null): ?self
    {
        if (! $appointment->service) {
            return null;
        }

        // Avoid duplicate sales for the same appointment.
        if (self::where('appointment_id', $appointment->id)->exists()) {
            return self::where('appointment_id', $appointment->id)->first();
        }

        $tenant = $appointment->tenant;
        $service = $appointment->service;
        $vehicleType = $appointment->vehicle?->vehicle_type;

        $price = round((float) $service->priceForVehicleType($vehicleType), 2);
        $subtotal = $price;
        $discount = 0.0;
        $tax = 0.0;
        $finalAmount = round($subtotal - $discount + $tax, 2);

        $rate = $tenant?->commissionRate() ?? 10.00;

        $sale = new self([
            'tenant_id' => $appointment->tenant_id,
            'customer_id' => $appointment->customer_id,
            'appointment_id' => $appointment->id,
            'roadside_request_id' => null,
            'served_by' => $employee?->id ?? $appointment->employee_id,
            'invoice_number' => 'INV-'.now()->format('Ymd').'-'.strtoupper(substr(uniqid(), -6)),
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'final_amount' => $finalAmount,
            'payment_method' => 'cash',
            'status' => 'paid',
        ]);

        $sale->applyCommission($rate);
        $sale->recalculateTotals();
        $sale->save();

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => null,
            'service_id' => $service->id,
            'item_type' => 'service',
            'quantity' => 1,
            'price' => $price,
            'subtotal' => $subtotal,
        ]);

        return $sale;
    }

    /**
     * Convenience: does this sale have a commission applied?
     */
    public function hasCommission(): bool
    {
        return (float) $this->platform_commission > 0;
    }
}
