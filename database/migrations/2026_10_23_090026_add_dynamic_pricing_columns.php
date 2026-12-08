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
        // 1. Add base_price to the services table
        Schema::table('services', function (Blueprint $table) {
            if (!Schema::hasColumn('services', 'base_price')) {
                $table->decimal('base_price', 10, 2)->default(15000.00)->after('description');
            }
        });

        // 2. Add rate_multiplier to the professionals table
        Schema::table('professionals', function (Blueprint $table) {
            if (!Schema::hasColumn('professionals', 'rate_multiplier')) {
                $table->decimal('rate_multiplier', 4, 2)->default(1.00);
            }
        });

        // 3. Add financial itemized breakdown to the bookings table
        Schema::table('bookings', function (Blueprint $table) {
            if (!Schema::hasColumn('bookings', 'service_amount')) {
                $table->decimal('service_amount', 10, 2)->nullable();
            }
            if (!Schema::hasColumn('bookings', 'travel_fee')) {
                $table->decimal('travel_fee', 10, 2)->nullable();
            }
            if (!Schema::hasColumn('bookings', 'total_amount')) {
                $table->decimal('total_amount', 10, 2)->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['base_price']);
        });

        Schema::table('professionals', function (Blueprint $table) {
            $table->dropColumn(['rate_multiplier']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['service_amount', 'travel_fee', 'total_amount']);
        });
    }
};