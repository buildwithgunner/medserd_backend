<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('professional_profiles', function (Blueprint $table) {
            $table->string('verification_status', 30)
                ->default('incomplete')
                ->index(); // incomplete | pending_review | approved | rejected | suspended

            $table->string('license_number')->nullable();
            $table->string('issuing_body')->nullable();
            $table->date('license_expiry_date')->nullable();
            $table->string('license_document_path')->nullable();

            $table->string('government_id_type', 50)->nullable();
            $table->string('government_id_number')->nullable();
            $table->string('government_id_path')->nullable();
            $table->string('selfie_path')->nullable();

            $table->text('rejection_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('professional_profiles', function (Blueprint $table) {
            $table->dropForeign(['verified_by']);
            $table->dropColumn([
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
            ]);
        });
    }
};