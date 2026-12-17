<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingDiscoveryFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_services_endpoint_returns_active_services_array(): void
    {
        $service = Service::create([
            'name' => 'Test Home Checkup',
            'slug' => 'test-home-checkup-' . uniqid(),
            'description' => 'Test service',
            'base_price' => 15000,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/services');

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonFragment(['id' => $service->id, 'name' => 'Test Home Checkup']);
    }

    public function test_professionals_endpoint_returns_approved_professionals_even_when_legacy_kyc_incomplete(): void
    {
        $proUser = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'professional',
            'latitude' => 9.0800,
            'longitude' => 7.4000,
            'is_online' => true,
        ]);

        $approvedPro = Professional::create([
            'user_id' => $proUser->id,
            'name' => 'Dr. Legacy Approved',
            'specialization' => 'Family Medicine',
            'is_approved' => true,
            'verification_status' => 'incomplete',
            'is_available' => true,
            'rating' => 4.9,
        ]);

        $rejectedPro = Professional::create([
            'name' => 'Dr. Rejected Clinician',
            'specialization' => 'Family Medicine',
            'is_approved' => false,
            'verification_status' => 'rejected',
            'is_available' => true,
        ]);

        $response = $this->getJson('/api/v1/professionals?available=true&lat=9.0765&lng=7.3986');

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonFragment(['id' => $approvedPro->id, 'name' => 'Dr. Legacy Approved'])
            ->assertJsonMissing(['id' => $rejectedPro->id]);
    }

    public function test_professionals_search_filters_by_name_specialization_and_service_area(): void
    {
        $area = ServiceArea::create([
            'name' => 'Test Gwarinpa District',
            'city' => 'Abuja',
            'state' => 'FCT',
            'latitude' => 9.1099,
            'longitude' => 7.4042,
            'radius_km' => 10,
            'is_active' => true,
        ]);

        $pro = Professional::create([
            'name' => 'Dr. Searchable Clinician',
            'specialization' => 'Cardiology Check',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);
        $pro->serviceAreas()->attach($area->id);

        $this->getJson('/api/v1/professionals?search=Cardiology')
            ->assertOk()
            ->assertJsonFragment(['id' => $pro->id]);

        $this->getJson('/api/v1/professionals?search=Gwarinpa')
            ->assertOk()
            ->assertJsonFragment(['id' => $pro->id]);
    }

    public function test_professional_can_accept_booking_and_confirm_arrival(): void
    {
        $patient = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'patient',
        ]);
        $proUser = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'professional',
        ]);
        $pro = Professional::create([
            'user_id' => $proUser->id,
            'name' => 'Dr. Arrival Tester',
            'specialization' => 'General Medicine',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        $booking = Booking::create([
            'user_id' => $patient->id,
            'professional_id' => $pro->id,
            'scheduled_at' => now()->addDay(),
            'patient_name' => $patient->name,
            'patient_phone' => '08012345678',
            'address' => '12 Aminu Kano Crescent, Wuse 2, Abuja',
            'latitude' => 9.0765,
            'longitude' => 7.3986,
            'concern_description' => 'Fever and headache',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($proUser);

        $this->patchJson("/api/v1/professional/bookings/{$booking->id}/status", [
            'status' => 'confirmed',
        ])->assertOk()
          ->assertJsonPath('data.status', 'confirmed')
          ->assertJsonPath('data.address', '12 Aminu Kano Crescent, Wuse 2, Abuja')
          ->assertJsonPath('data.patient_phone', '08012345678');

        $this->postJson("/api/v1/professional/bookings/{$booking->id}/arrive")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $patient->id,
            'type' => 'clinician_arrived',
        ]);
    }

    public function test_unapproved_or_unrelated_professional_cannot_accept_or_confirm_arrival(): void
    {
        $patient = User::factory()->create(['password' => 'Password123!', 'role' => 'patient']);
        $approvedUser = User::factory()->create(['password' => 'Password123!', 'role' => 'professional']);
        $unapprovedUser = User::factory()->create(['password' => 'Password123!', 'role' => 'professional']);

        $approvedPro = Professional::create([
            'user_id' => $approvedUser->id,
            'name' => 'Dr. Approved Owner',
            'specialization' => 'General Medicine',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        Professional::create([
            'user_id' => $unapprovedUser->id,
            'name' => 'Dr. Unapproved',
            'specialization' => 'General Medicine',
            'is_approved' => false,
            'verification_status' => 'pending_review',
            'is_available' => false,
        ]);

        $pendingBooking = Booking::create([
            'user_id' => $patient->id,
            'professional_id' => $approvedPro->id,
            'scheduled_at' => now()->addDay(),
            'patient_name' => $patient->name,
            'patient_phone' => '08012345678',
            'address' => '15 Maitama Ave, Abuja',
            'concern_description' => 'Checkup',
            'status' => 'pending',
        ]);

        // Unapproved professional gets 403
        Sanctum::actingAs($unapprovedUser);
        $this->postJson("/api/v1/professional/bookings/{$pendingBooking->id}/arrive")
            ->assertStatus(403);

        // Owner cannot confirm arrival while booking is still pending (422)
        Sanctum::actingAs($approvedUser);
        $this->postJson("/api/v1/professional/bookings/{$pendingBooking->id}/arrive")
            ->assertStatus(422);
    }
}
