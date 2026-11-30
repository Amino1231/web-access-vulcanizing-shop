<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Service extends Model
{
    /** @var array<string, string> */
    public const VEHICLE_PRICE_TIERS = [
        'motorcycle' => 'Motorcycle',
        'bicycle' => 'Bicycle',
        'ebike' => 'E-bike',
        'sedan' => 'Sedan',
        'suv' => 'SUV',
        'van' => 'Van',
        'pickup' => 'Pickup',
        'truck' => 'Truck',
        'tricycle' => 'Tricycle',
        'bus' => 'Bus',
        'other' => 'Other',
    ];

    protected $fillable = [
        'tenant_id',
        'service_category_id',
        'name',
        'description',
        'duration_minutes',
        'price',
        'price_motorcycle',
        'price_suv',
        'price_truck',
        'vehicle_type_prices',
        'is_vehicle_service',
        'is_active',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'price' => 'decimal:2',
        'price_motorcycle' => 'decimal:2',
        'price_suv' => 'decimal:2',
        'price_truck' => 'decimal:2',
        'vehicle_type_prices' => 'array',
        'is_vehicle_service' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /** The single public marketplace listing for this service. */
    public function post(): HasOne
    {
        return $this->hasOne(Post::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function roadSideServices(): HasMany
    {
        return $this->hasMany(RoadSideService::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function averageRating(): ?float
    {
        $avg = $this->reviews()->avg('rating');

        return $avg !== null ? round((float) $avg, 1) : null;
    }

    public function reviewsCount(): int
    {
        return $this->reviews()->count();
    }

    public static function vehiclePriceTier(?string $vehicleType): string
    {
        $vehicleType = strtolower(trim((string) $vehicleType));

        return match ($vehicleType) {
            'motorcycle', 'bicycle', 'ebike', 'tricycle' => 'motorcycle',
            'pickup', 'truck', 'bus' => 'truck',
            default => 'suv',
        };
    }

    public function priceForVehicleType(?string $vehicleType = null): float
    {
        if (! $this->is_vehicle_service) {
            return (float) $this->price;
        }

        $vehicleType = strtolower(trim((string) $vehicleType));
        $explicit = $this->vehicle_type_prices ?? [];

        // 1. Per-vehicle-type explicit price (all vehicle types supported).
        if ($vehicleType !== '' && isset($explicit[$vehicleType]) && $explicit[$vehicleType] !== '' && $explicit[$vehicleType] !== null) {
            return round((float) $explicit[$vehicleType], 2);
        }

        // 2. Backwards-compatible tier mapping (motorcycle/suv/truck columns).
        $tier = self::vehiclePriceTier($vehicleType);
        $price = $this->{'price_'.$tier};

        return round((float) ($price ?? $this->price), 2);
    }

    /** @return array<string, float|string> */
    public function vehicleTypePrices(): array
    {
        return collect(self::VEHICLE_PRICE_TIERS)
            ->map(fn (string $label, string $tier) => [
                'tier' => $tier,
                'label' => $label,
                'price' => $this->priceForVehicleType($tier),
            ])
            ->all();
    }

    public function hasVehicleTypePrices(): bool
    {
        if (! $this->is_vehicle_service) {
            return false;
        }

        $explicit = array_filter((array) ($this->vehicle_type_prices ?? []), fn ($p) => $p !== null && $p !== '');
        if ($explicit !== []) {
            return true;
        }

        return $this->price_motorcycle !== null
            && $this->price_suv !== null
            && $this->price_truck !== null;
    }

    public function startingPrice(): float
    {
        if (! $this->is_vehicle_service) {
            return (float) $this->price;
        }

        $prices = [];

        foreach (array_keys(self::VEHICLE_PRICE_TIERS) as $tier) {
            $prices[] = $this->priceForVehicleType($tier);
        }

        $prices = array_filter($prices, fn ($price) => $price !== null);

        return $prices !== [] ? round((float) min($prices), 2) : round((float) $this->price, 2);
    }
}
