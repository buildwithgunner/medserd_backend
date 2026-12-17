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
        'issuing_body',
        'license_expiry_date',
        'license_document_path',
        'government_id_type',
        'government_id_number',
        'government_id_path',
        'selfie_path',
        'phone',
        'email',
        'hourly_rate',
        'experience_years',
        'rating',
        'is_approved',
        'verification_status',
        'is_available',
        'rejection_reason',
        'avatar_url',
        'submitted_at',
        'verified_at',
        'verified_by',
    ];

    protected $casts = [
        'hourly_rate' => 'decimal:2',
        'rating' => 'decimal:2',
        'experience_years' => 'integer',
        'is_approved' => 'boolean',
        'is_available' => 'boolean',
        'license_expiry_date' => 'date',
        'submitted_at' => 'datetime',
        'verified_at' => 'datetime',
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

    public function scopeApproved($query)
    {
        return $query->where('is_approved', true)
            ->where(function ($q) {
                $q->whereNull('verification_status')
                  ->orWhereNotIn('verification_status', ['rejected', 'pending_review', 'suspended']);
            });
    }

    public function isAccredited(): bool
    {
        if (! $this->is_approved) {
            return false;
        }

        return ! in_array($this->verification_status, ['rejected', 'pending_review', 'suspended'], true);
    }
}