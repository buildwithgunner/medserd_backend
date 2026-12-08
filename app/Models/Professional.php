<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Professional extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'title',
        'specialization',
        'profession',
        'bio',
        'license_number',
        'phone',
        'email',
        'hourly_rate',
        'experience_years',
        'rating',
        'is_approved',
        'is_available',
        'rejection_reason',
        'avatar_url',
    ];

    protected $casts = [
        'hourly_rate' => 'decimal:2',
        'rating' => 'decimal:2',
        'experience_years' => 'integer',
        'is_approved' => 'boolean',
        'is_available' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function services()
    {
        return $this->belongsToMany(Service::class, 'professional_service');
    }

    public function serviceAreas()
    {
        return $this->belongsToMany(ServiceArea::class, 'professional_service_area');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function consultations()
    {
        return $this->hasMany(ConsultationRecord::class);
    }
}