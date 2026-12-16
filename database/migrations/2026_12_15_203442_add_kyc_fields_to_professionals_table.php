<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            if (! Schema::hasColumn('professionals', 'verification_status')) {
                $table->string('verification_status', 30)->default('incomplete')->index();
            }
            if (! Schema::hasColumn('professionals', 'license_number')) {
                $table->string('license_number')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'issuing_body')) {
                $table->string('issuing_body')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'license_expiry_date')) {
                $table->date('license_expiry_date')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'license_document_path')) {
                $table->string('license_document_path')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'government_id_type')) {
                $table->string('government_id_type', 50)->nullable();
            }
            if (! Schema::hasColumn('professionals', 'government_id_number')) {
                $table->string('government_id_number')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'government_id_path')) {
                $table->string('government_id_path')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'selfie_path')) {
                $table->string('selfie_path')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'verified_at')) {
                $table->timestamp('verified_at')->nullable();
            }
            if (! Schema::hasColumn('professionals', 'verified_by')) {
                $table->foreignId('verified_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            if (Schema::hasColumn('professionals', 'verified_by')) {
                $table->dropForeign(['verified_by']);
            }

            $columns = array_filter([
                'verification_status',
                'license_number',
                'issuing_body',
                'license_expiry_date',
                'license_document_path',
                'government_id_type',
                'government_id_number',
                'government_id_path',
                'selfie_path',
                'rejection_reason',
                'submitted_at',
                'verified_at',
                'verified_by',
            ], fn (string $col) => Schema::hasColumn('professionals', $col));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};