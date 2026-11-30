<?php

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts.shop_owner')] class extends Component
{
    public int $serviceId;

    public string $name = '';
    public string $description = '';
    public string $category_id = '';
    public ?int $duration_minutes = 30;
    public float $price = 0;
    public float $price_motorcycle = 0;
    public float $price_suv = 0;
    public float $price_truck = 0;
    public array $vehicle_type_prices = [];
    public bool $is_vehicle_service = true;
    public bool $is_active = true;
    public string $status = 'published';

    public string $newCategoryName = '';
    public string $newCategoryDescription = '';

    public function mount(int $service): void
    {
        $tenantId = $this->tenantId;

        if (! $tenantId) {
            abort(403, 'No tenant account linked to this owner.');
        }

        $serviceModel = Service::query()
            ->where('tenant_id', $tenantId)
            ->with('post:id,service_id,status')
            ->findOrFail($service);

        $this->serviceId          = $serviceModel->id;
        $this->name               = $serviceModel->name;
        $this->description        = (string) $serviceModel->description;
        $this->category_id        = (string) $serviceModel->service_category_id;
        $this->duration_minutes   = (int) $serviceModel->duration_minutes;
        $this->price              = (float) $serviceModel->price;
        $this->price_motorcycle   = (float) ($serviceModel->price_motorcycle ?? $serviceModel->price);
        $this->price_suv          = (float) ($serviceModel->price_suv ?? $serviceModel->price);
        $this->price_truck        = (float) ($serviceModel->price_truck ?? $serviceModel->price);

        // Seed per-vehicle-type prices for all vehicle types, accurate to current model values.
        $explicit = (array) ($serviceModel->vehicle_type_prices ?? []);
        foreach (array_keys(Service::VEHICLE_PRICE_TIERS) as $vehicleType) {
            $this->vehicle_type_prices[$vehicleType] = isset($explicit[$vehicleType]) && $explicit[$vehicleType] !== null && $explicit[$vehicleType] !== ''
                ? (string) round((float) $explicit[$vehicleType], 2)
                : '';
        }
        // Backwards compatibility: populate tiers from dedicated columns if no JSON present.
        if (! $explicit) {
            $this->vehicle_type_prices['motorcycle'] = (string) round($this->price_motorcycle, 2);
            $this->vehicle_type_prices['suv']        = (string) round($this->price_suv, 2);
            $this->vehicle_type_prices['truck']      = (string) round($this->price_truck, 2);
        }

        $this->is_vehicle_service = (bool) $serviceModel->is_vehicle_service;
        $this->is_active          = (bool) $serviceModel->is_active;

        $this->status = $serviceModel->post?->status?->value
            ?? PostStatus::Published->value;
    }

    #[Computed]
    public function tenantId(): ?int
    {
        return Auth::user()?->currentTenant()?->id;
    }

    #[Computed]
    public function categories(): array
    {
        if (! $this->tenantId) {
            return [];
        }

        return ServiceCategory::query()
            ->where('tenant_id', $this->tenantId)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])
            ->toArray();
    }

    public function createInlineCategory(): void
    {
        $tenantId = $this->tenantId;
        if (! $tenantId) return;

        $this->validate([
            'newCategoryName'        => ['required', 'string', 'min:2', 'max:255'],
            'newCategoryDescription' => ['nullable', 'string', 'max:500'],
        ]);

        $categoryName = trim($this->newCategoryName);
        $slug = Str::slug($categoryName) ?: 'category';

        if (ServiceCategory::where('tenant_id', $tenantId)->where('slug', $slug)->exists()) {
            $this->addError('newCategoryName', 'This category already exists.');
            return;
        }

        $category = ServiceCategory::create([
            'tenant_id'   => $tenantId,
            'name'        => $categoryName,
            'slug'        => $slug,
            'description' => trim($this->newCategoryDescription) ?: null,
        ]);

        $this->category_id            = (string) $category->id;
        $this->newCategoryName        = '';
        $this->newCategoryDescription = '';
        unset($this->categories);
    }

    public function save(): void
    {
        $tenantId = $this->tenantId;
        if (! $tenantId) {
            session()->flash('error', 'No tenant account linked.');
            return;
        }

        $service = Service::where('tenant_id', $tenantId)->findOrFail($this->serviceId);

        $rules = [
            'name'               => ['required', 'string', 'max:255'],
            'description'        => ['nullable', 'string'],
            'category_id'        => [
                'required',
                Rule::exists('service_categories', 'id')->where('tenant_id', $tenantId),
            ],
            'duration_minutes'   => ['nullable', 'integer', 'min:0', 'max:1440'],
            'is_vehicle_service' => ['boolean'],
            'is_active'          => ['boolean'],
            'status'             => ['required', Rule::in(array_column(PostStatus::cases(), 'value'))],
        ];

        if ($this->is_vehicle_service) {
            foreach (array_keys(Service::VEHICLE_PRICE_TIERS) as $vehicleType) {
                $rules['vehicle_type_prices.'.$vehicleType] = ['nullable', 'numeric', 'min:0'];
            }
            $rules['vehicle_type_prices.suv'] = ['required', 'numeric', 'min:0'];
        } else {
            $rules['price'] = ['required', 'numeric', 'min:0'];
        }

        $this->validate($rules);

        DB::transaction(function () use ($tenantId, $service) {
            $slug = Str::slug($this->name) ?: $service->slug ?? 'service';
            $original = $slug;
            $i = 1;

            while (
                Post::where('tenant_id', $tenantId)
                    ->where('slug', $slug)
                    ->where('service_id', '!=', $service->id)
                    ->exists()
            ) {
                $slug = $original . '-' . $i++;
            }

            $vehicleTypePrices = $this->cleanVehicleTypePrices();
            $suvPrice = $vehicleTypePrices['suv'] ?? $this->price_suv;

            $service->update([
                'service_category_id' => $this->category_id,
                'name'                => $this->name,
                'description'         => $this->description,
                'duration_minutes'    => $this->duration_minutes,
                'price'               => $this->is_vehicle_service ? round((float) $suvPrice, 2) : round((float) $this->price, 2),
                'price_motorcycle'    => $this->is_vehicle_service ? ($vehicleTypePrices['motorcycle'] ?? $this->price_motorcycle) : null,
                'price_suv'           => $this->is_vehicle_service ? $suvPrice : null,
                'price_truck'         => $this->is_vehicle_service ? ($vehicleTypePrices['truck'] ?? $this->price_truck) : null,
                'vehicle_type_prices' => $this->is_vehicle_service && $vehicleTypePrices !== [] ? $vehicleTypePrices : null,
                'is_vehicle_service'  => $this->is_vehicle_service,
                'is_active'           => $this->is_active,
            ]);

            $post = Post::firstOrNew([
                'tenant_id'  => $tenantId,
                'service_id' => $service->id,
            ]);

            $post->fill([
                'product_id'  => null,
                'name'        => $service->name,
                'slug'        => $slug,
                'attachment'  => null,
                'image'       => null,
                'price'       => $service->price,
                'description' => $service->description,
                'status'      => $this->status,
            ]);

            if ($this->status === PostStatus::Published->value) {
                $post->archived_at = null;
            }

            $post->save();
        });

        session()->flash('success', 'Service updated successfully.');
        $this->redirectRoute('owner.services', navigate: true);
    }

    /** Clean numeric per-vehicle-type prices (2dp); drop blanks. */
    protected function cleanVehicleTypePrices(): array
    {
        $clean = [];

        foreach (array_keys(Service::VEHICLE_PRICE_TIERS) as $vehicleType) {
            $value = $this->vehicle_type_prices[$vehicleType] ?? null;
            if ($value === '' || $value === null) {
                continue;
            }
            if (is_numeric($value)) {
                $clean[$vehicleType] = round((float) $value, 2);
            }
        }

        return $clean;
    }

    /** @return array<string, string> */
    #[Computed]
    public function vehicleTypes(): array
    {
        return Service::VEHICLE_PRICE_TIERS;
    }
};