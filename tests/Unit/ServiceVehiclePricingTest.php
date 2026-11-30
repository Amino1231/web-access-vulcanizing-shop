<?php

namespace Tests\Unit;

use App\Models\Service;
use Tests\TestCase;

class ServiceVehiclePricingTest extends TestCase
{
    public function test_vehicle_prices_are_selected_by_vehicle_type(): void
    {
        $service = new Service([
            'price' => 200,
            'price_motorcycle' => 150,
            'price_suv' => 200,
            'price_truck' => 300,
            'is_vehicle_service' => true,
        ]);

        $this->assertSame(150.0, $service->priceForVehicleType('motorcycle'));
        $this->assertSame(150.0, $service->priceForVehicleType('bicycle'));
        $this->assertSame(200.0, $service->priceForVehicleType('sedan'));
        $this->assertSame(200.0, $service->priceForVehicleType('suv'));
        $this->assertSame(300.0, $service->priceForVehicleType('pickup'));
        $this->assertSame(200.0, $service->priceForVehicleType());
        $this->assertSame(150.0, $service->startingPrice());
        $this->assertTrue($service->hasVehicleTypePrices());
    }

    public function test_non_vehicle_services_use_the_single_price(): void
    {
        $service = new Service([
            'price' => 800,
            'is_vehicle_service' => false,
        ]);

        $this->assertSame(800.0, $service->priceForVehicleType('truck'));
        $this->assertSame(800.0, $service->startingPrice());
        $this->assertFalse($service->hasVehicleTypePrices());
    }

    public function test_vehicle_services_fall_back_to_the_base_price_when_a_rate_is_missing(): void
    {
        $service = new Service([
            'price' => 250,
            'price_motorcycle' => 200,
            'is_vehicle_service' => true,
        ]);

        $this->assertSame(250.0, $service->priceForVehicleType('truck'));
        $this->assertSame(200.0, $service->startingPrice());
        $this->assertFalse($service->hasVehicleTypePrices());
    }
}
