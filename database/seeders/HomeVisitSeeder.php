<?php

namespace Database\Seeders;

use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class HomeVisitSeeder extends Seeder
{
    /**
     * Run the database seeds safely without dropping existing records.
     */
    public function run(): void
    {
        // 1. Services
        $servicesData = [
            [
                'name' => 'General consultation',
                'slug' => 'general-consultation',
                'description' => 'Comprehensive at-home health checkups, primary consultations, and wellness assessments.',
                'icon' => '✚',
            ],
            [
                'name' => 'Nursing care',
                'slug' => 'nursing-care',
                'description' => 'Post-operative recovery, wound dressing, injection administration, and chronic illness management.',
                'icon' => '♡',
            ],
            [
                'name' => 'Physiotherapy',
                'slug' => 'physiotherapy',
                'description' => 'Rehabilitation, mobility training, post-injury recovery, and ergonomic therapy in home comfort.',
                'icon' => '⌁',
            ],
            [
                'name' => 'Laboratory services',
                'slug' => 'laboratory-services',
                'description' => 'Convenient sample collection at home for blood tests, urinalysis, and diagnostic screenings.',
                'icon' => '◌',
            ],
            [
                'name' => 'Pediatric Home Care',
                'slug' => 'pediatric-home-care',
                'description' => 'Gentle pediatric nursing, child vaccinations, and developmental wellness checkups.',
                'icon' => '✦',
            ],
            [
                'name' => 'Elderly Companion & Care',
                'slug' => 'elderly-care',
                'description' => 'Assisted living support, daily medication reminders, and vital signs monitoring for seniors.',
                'icon' => '⌖',
            ],
        ];

        $serviceModels = [];
        foreach ($servicesData as $item) {
            $serviceModels[$item['name']] = Service::firstOrCreate(
                ['slug' => $item['slug']],
                $item
            );
        }

        // 2. Service Areas
        $areasData = [
            ['name' => 'Central City & Downtown', 'postal_code' => 'CC-1001', 'region' => 'Central', 'city' => 'Abuja', 'state' => 'FCT', 'latitude' => 9.0765, 'longitude' => 7.3986, 'radius_km' => 8],
            ['name' => 'North Suburbs', 'postal_code' => 'NS-2002', 'region' => 'North', 'city' => 'Abuja', 'state' => 'FCT', 'latitude' => 9.1150, 'longitude' => 7.4100, 'radius_km' => 10],
            ['name' => 'West Hills', 'postal_code' => 'WH-3003', 'region' => 'West', 'city' => 'Abuja', 'state' => 'FCT', 'latitude' => 9.0550, 'longitude' => 7.3550, 'radius_km' => 10],
            ['name' => 'South Metro', 'postal_code' => 'SM-4004', 'region' => 'South', 'city' => 'Abuja', 'state' => 'FCT', 'latitude' => 9.0150, 'longitude' => 7.4200, 'radius_km' => 10],
            ['name' => 'East Valley', 'postal_code' => 'EV-5005', 'region' => 'East', 'city' => 'Abuja', 'state' => 'FCT', 'latitude' => 9.0600, 'longitude' => 7.4850, 'radius_km' => 10],
        ];

        $areaModels = [];
        foreach ($areasData as $item) {
            $areaModels[$item['name']] = ServiceArea::updateOrCreate(
                ['name' => $item['name']],
                $item
            );
        }

        // 3. Sample Professionals (distinct primary areas so distances & ETAs differ)
        $professionalsData = [
            [
                'name' => 'Dr. Elena Vance',
                'title' => 'MD, General Physician',
                'specialization' => 'General Medicine & Geriatrics',
                'profession' => 'General Practitioner',
                'bio' => 'Over 12 years of clinical experience specializing in home visits, comprehensive adult medicine, and senior care.',
                'license_number' => 'MD-884210',
                'phone' => '+1 (555) 019-2831',
                'email' => 'elena.vance@homevisithealth.com',
                'hourly_rate' => 95.00,
                'experience_years' => 12,
                'rating' => 4.95,
                'is_approved' => true,
                'verification_status' => 'approved',
                'is_available' => true,
                'services' => ['General consultation', 'Elderly Companion & Care'],
                'areas' => ['Central City & Downtown', 'West Hills'],
            ],
            [
                'name' => 'Nurse Marcus Reed',
                'title' => 'RN, BSN',
                'specialization' => 'Wound Care & Post-Op Rehabilitation',
                'profession' => 'Registered Nurse',
                'bio' => 'Dedicated registered nurse with extensive background in acute wound care, IV therapy, and compassionate post-surgical recuperation.',
                'license_number' => 'RN-449102',
                'phone' => '+1 (555) 014-9921',
                'email' => 'marcus.reed@homevisithealth.com',
                'hourly_rate' => 70.00,
                'experience_years' => 9,
                'rating' => 4.90,
                'is_approved' => true,
                'verification_status' => 'approved',
                'is_available' => true,
                'services' => ['Nursing care', 'Laboratory services'],
                'areas' => ['North Suburbs', 'Central City & Downtown', 'South Metro'],
            ],
            [
                'name' => 'Sarah Chen, DPT',
                'title' => 'Doctor of Physical Therapy',
                'specialization' => 'Musculoskeletal & Neurological Rehab',
                'profession' => 'Physical Therapist',
                'bio' => 'Specializes in tailored in-home physiotherapy programs targeting joint mobility, stroke recovery, and pain alleviation.',
                'license_number' => 'PT-771239',
                'phone' => '+1 (555) 018-4729',
                'email' => 'sarah.chen@homevisithealth.com',
                'hourly_rate' => 85.00,
                'experience_years' => 8,
                'rating' => 4.98,
                'is_approved' => true,
                'verification_status' => 'approved',
                'is_available' => true,
                'services' => ['Physiotherapy'],
                'areas' => ['West Hills', 'East Valley', 'Central City & Downtown'],
            ],
            [
                'name' => 'Dr. Michael Adebayo',
                'title' => 'MD, FAAP',
                'specialization' => 'Pediatrics & Neonatal Care',
                'profession' => 'Pediatrician',
                'bio' => 'Board-certified pediatrician providing comfortable and compassionate care for infants, children, and adolescents at home.',
                'license_number' => 'MD-552190',
                'phone' => '+1 (555) 012-3841',
                'email' => 'michael.adebayo@homevisithealth.com',
                'hourly_rate' => 110.00,
                'experience_years' => 14,
                'rating' => 4.97,
                'is_approved' => true,
                'verification_status' => 'approved',
                'is_available' => true,
                'services' => ['Pediatric Home Care', 'General consultation'],
                'areas' => ['East Valley', 'South Metro', 'North Suburbs'],
            ],
        ];

        foreach ($professionalsData as $pData) {
            $assignedServices = $pData['services'];
            $assignedAreas = $pData['areas'];
            unset($pData['services'], $pData['areas']);

            $prof = Professional::where('email', $pData['email'])
                ->orWhere('name', $pData['name'])
                ->first();

            if (! $prof) {
                $prof = Professional::create($pData);
            } else {
                $prof->update([
                    'is_approved' => true,
                    'verification_status' => 'approved',
                    'is_available' => true,
                ]);
            }

            // Sync relationships
            $serviceIds = collect($assignedServices)->map(fn($name) => $serviceModels[$name]->id ?? null)->filter();
            $areaIds = collect($assignedAreas)->map(fn($name) => $areaModels[$name]->id ?? null)->filter();

            $prof->services()->sync($serviceIds);
            $prof->serviceAreas()->sync($areaIds);
        }
    }
}
