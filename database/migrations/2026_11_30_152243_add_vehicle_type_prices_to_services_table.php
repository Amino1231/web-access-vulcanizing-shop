<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('price_motorcycle', 12, 2)->nullable()->after('price');
            $table->decimal('price_suv', 12, 2)->nullable()->after('price_motorcycle');
            $table->decimal('price_truck', 12, 2)->nullable()->after('price_suv');
        });

        DB::table('services')
            ->where('is_vehicle_service', true)
            ->update([
                'price_motorcycle' => DB::raw('ROUND(price * 0.80, 2)'),
                'price_suv' => DB::raw('price'),
                'price_truck' => DB::raw('ROUND(price * 1.30, 2)'),
            ]);
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['price_motorcycle', 'price_suv', 'price_truck']);
        });
    }
};
