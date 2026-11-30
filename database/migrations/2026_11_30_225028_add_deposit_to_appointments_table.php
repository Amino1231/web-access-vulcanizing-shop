<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->decimal('deposit_amount', 12, 2)->default(0)->after('status');
            $table->boolean('deposit_paid')->default(false)->after('deposit_amount');
            $table->timestamp('deposit_paid_at')->nullable()->after('deposit_paid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['deposit_amount', 'deposit_paid', 'deposit_paid_at']);
        });
    }
};
