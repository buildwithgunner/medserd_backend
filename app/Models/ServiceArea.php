<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceArea extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'postal_code',
        'region',
        'city',
        'state',
        'latitude',
        'longitude',
        'radius_km',
        'is_active',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'radius_km' => 'float',
        'is_active' => 'boolean',
    ];

    public function professionals()
    {
        return $this->belongsToMany(Professional::class, 'professional_service_area');
    }
}
