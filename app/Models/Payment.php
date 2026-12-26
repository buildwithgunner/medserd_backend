<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'user_id',
        'booking_id',
        'gateway',
        'reference',
        'idempotency_key',
        'amount_minor',
        'currency',
        'status',
        'checkout_url',
        'provider_reference',
        'metadata',
        'paid_at',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'metadata'     => 'array',
        'paid_at'      => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}