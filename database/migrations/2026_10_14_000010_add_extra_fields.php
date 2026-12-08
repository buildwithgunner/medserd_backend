<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add rejection_reason and avatar columns to professionals if not present
        Schema::table('professionals', function (Blueprint $table) {
            if (!Schema::hasColumn('professionals', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('is_approved');
            }
            if (!Schema::hasColumn('professionals', 'avatar_url')) {
                $table->string('avatar_url')->nullable()->after('rejection_reason');
            }
        });

        // Add address column to users if not present
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'address')) {
                $table->string('address')->nullable()->after('phone');
            }
            if (!Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('address');
            }
        });

        // Add accepted/rejected/en_route/in_progress statuses to bookings
        // We'll also add a rejection_reason and professional notes
        Schema::table('bookings', function (Blueprint $table) {
            if (!Schema::hasColumn('bookings', 'professional_notes')) {
                $table->text('professional_notes')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            $table->dropColumn(['rejection_reason', 'avatar_url']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['address', 'is_active']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('professional_notes');
        });
    }
};
