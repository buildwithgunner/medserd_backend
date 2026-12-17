<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_areas', function (Blueprint $table) {
            if (! Schema::hasColumn('service_areas', 'city')) {
                $table->string('city', 150)->nullable()->after('region');
            }
            if (! Schema::hasColumn('service_areas', 'state')) {
                $table->string('state', 150)->nullable()->after('city');
            }
            if (! Schema::hasColumn('service_areas', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('state');
            }
            if (! Schema::hasColumn('service_areas', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
            if (! Schema::hasColumn('service_areas', 'radius_km')) {
                $table->decimal('radius_km', 6, 2)->default(8.00)->after('longitude');
            }
        });
    }

    public function down(): void
    {
        Schema::table('service_areas', function (Blueprint $table) {
            $columns = array_filter([
                'city',
                'state',
                'latitude',
                'longitude',
                'radius_km',
            ], fn (string $col) => Schema::hasColumn('service_areas', $col));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
