<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('booking_id')->nullable()->index();
                $table->string('gateway', 32); // paystack, flutterwave, stripe
                $table->string('reference', 120)->unique();
                $table->string('idempotency_key', 120)->unique();
                $table->unsignedBigInteger('amount_minor'); // kobo / cents
                $table->string('currency', 3)->default('NGN');
                $table->string('status', 32)->default('pending')->index(); // pending, processing, paid, failed, expired, refunded
                $table->text('checkout_url')->nullable();
                $table->string('provider_reference', 120)->nullable()->index();
                $table->json('metadata')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();

                if (Schema::hasTable('bookings')) {
                    $table->foreign('booking_id')->references('id')->on('bookings')->nullOnDelete();
                }
            });
        }

        if (! Schema::hasTable('webhook_events')) {
            Schema::create('webhook_events', function (Blueprint $table) {
                $table->id();
                $table->string('gateway', 32);
                $table->string('event_id', 191);
                $table->string('reference', 120)->nullable()->index();
                $table->json('payload');
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();

                $table->unique(['gateway', 'event_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payments');
    }
};