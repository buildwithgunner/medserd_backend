<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConsultationRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id',
        'patient_id',
        'professional_id',
        'notes',
        'vitals',
        'prescriptions',
        'diagnosis',
        'recommendations',
    ];

    protected $casts = [
        'vitals' => 'array',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function professional()
    {
        return $this->belongsTo(Professional::class);
    }
}
