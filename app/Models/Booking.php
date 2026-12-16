<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'professional_id',
        'service_id',
        'scheduled_at',
        'patient_name',
        'patient_email',
        'patient_phone',
        'address',
        'latitude',
        'longitude',
        'concern_description',
        'status',
        'payment_reference',
        'payment_status',
        'amount_paid_kobo',
        'paid_at',
        'notes',
        'professional_notes',
        'service_amount',
        'travel_fee',
        'total_amount',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'paid_at' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function professional()
    {
        return $this->belongsTo(Professional::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function consultationRecord()
    {
        return $this->hasOne(ConsultationRecord::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }
}