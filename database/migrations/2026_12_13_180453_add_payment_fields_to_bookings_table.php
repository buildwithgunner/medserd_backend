<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('payment_reference')->nullable()->unique()->after('status');
            $table->string('payment_status')->default('unpaid')->after('payment_reference'); // unpaid, paid, refunded, failed
            $table->unsignedBigInteger('amount_paid_kobo')->nullable()->after('payment_status');
            $table->timestamp('paid_at')->nullable()->after('amount_paid_kobo');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'payment_reference',
                'payment_status',
                'amount_paid_kobo',
                'paid_at',
            ]);
        });
    }
};