<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone',
        'address',
        'avatar_url',
        'is_active',
        'latitude',
        'longitude',
        'is_online',
        'location_updated_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $appends = [
        'has_password',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_active' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'is_online' => 'boolean',
        'location_updated_at' => 'datetime',
    ];

    public function getHasPasswordAttribute(): bool
    {
        return !empty($this->password);
    }

    public function professional()
    {
        return $this->hasOne(Professional::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function consultations()
    {
        return $this->hasMany(ConsultationRecord::class, 'patient_id');
    }

    public function isPatient(): bool
    {
        return $this->role === 'patient';
    }

    public function isProfessional(): bool
    {
        return $this->role === 'professional';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}