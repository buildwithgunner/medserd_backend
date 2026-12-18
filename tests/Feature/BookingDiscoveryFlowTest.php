<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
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

    public function test_open_coverage_allows_dispatch_outside_defined_zones(): void
    {
        $approvedPro = Professional::create([
            'name' => 'Dr. Open Coverage',
            'specialization' => 'General Medicine',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
            'rating' => 4.8,
        ]);

        $response = $this->postJson('/api/v1/dispatch', [
            'patient_name' => 'Keffi Patient',
            'phone' => '08099998888',
            'city' => 'Keffi, Nasarawa',
            'address' => 'Angwan Lambu, Keffi',
            'latitude' => 8.8471,
            'longitude' => 7.8776,
            'urgency' => 'immediate',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $this->assertNotNull($response->json('data.booking.professional_id'));
        $this->assertStringContainsString('Keffi', (string) $response->json('data.booking.address'));
    }

    public function test_admin_can_fetch_kyc_queue_professionals_and_bookings(): void
    {
        $admin = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'admin',
        ]);

        $pendingPro = Professional::create([
            'name' => 'Dr. Pending KYC',
            'specialization' => 'Pediatrics',
            'is_approved' => false,
            'verification_status' => 'pending_review',
            'is_available' => true,
            'submitted_at' => now(),
        ]);

        $approvedPro = Professional::create([
            'name' => 'Dr. Accredited Map',
            'specialization' => 'Family Medicine',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        $booking = Booking::create([
            'professional_id' => $approvedPro->id,
            'scheduled_at' => now()->addDay(),
            'patient_name' => 'Map Patient',
            'patient_phone' => '08011112222',
            'address' => 'Keffi Road, Nasarawa',
            'latitude' => 8.8500,
            'longitude' => 7.8800,
            'concern_description' => 'Home visit checkup',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/kyc/queue?status=pending_review')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonFragment(['id' => $pendingPro->id, 'name' => 'Dr. Pending KYC']);

        $this->getJson('/api/v1/admin/professionals')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonFragment(['id' => $approvedPro->id, 'name' => 'Dr. Accredited Map']);

        $this->getJson('/api/v1/admin/bookings')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonFragment(['id' => $booking->id, 'patient_name' => 'Map Patient']);
    }

    public function test_email_signup_works_for_patient_and_non_doctor_professional_without_dr_prefix(): void
    {
        Mail::fake();

        $patientEmail = 'patient.' . uniqid() . '@example.com';
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Tunde Bakare',
            'email' => $patientEmail,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => 'patient',
        ])->assertStatus(201)
          ->assertJsonPath('status', 'success')
          ->assertJsonPath('requires_verification', true)
          ->assertJsonPath('user.role', 'patient');

        $proEmail = 'midwife.' . uniqid() . '@example.com';
        $proRes = $this->postJson('/api/v1/auth/register', [
            'name' => 'Amara Okafor',
            'email' => $proEmail,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => 'professional',
            'profession' => 'Midwife',
            'license_number' => 'NMCN-99881',
        ]);

        $proRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.name', 'Amara Okafor')
            ->assertJsonPath('user.professional.name', 'Amara Okafor')
            ->assertJsonPath('user.professional.profession', 'Midwife')
            ->assertJsonPath('user.professional.specialization', 'Midwife')
            ->assertJsonPath('user.professional.title', null);

        $this->assertStringNotContainsString('Dr.', (string) $proRes->json('user.professional.name'));
    }

    public function test_predictive_profession_and_proximity_search_matches_symptoms_and_keywords(): void
    {
        $midwifeUser = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'professional',
            'latitude' => 9.0780,
            'longitude' => 7.4000,
        ]);

        $midwife = Professional::create([
            'user_id' => $midwifeUser->id,
            'name' => 'Ngozi Eze',
            'profession' => 'Midwife',
            'specialization' => 'Maternal & Newborn Care',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        $physioUser = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'professional',
            'latitude' => 9.0900,
            'longitude' => 7.4200,
        ]);

        $physio = Professional::create([
            'user_id' => $physioUser->id,
            'name' => 'Chidi Nwosu',
            'profession' => 'Physiotherapist',
            'specialization' => 'Musculoskeletal Rehab',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        // Symptom/keyword "birth" matches Midwife
        $this->getJson('/api/v1/professionals?search=birth&lat=9.0765&lng=7.3986')
            ->assertOk()
            ->assertJsonFragment(['id' => $midwife->id, 'name' => 'Ngozi Eze'])
            ->assertJsonMissing(['id' => $physio->id]);

        // Symptom/keyword "back pain" matches Physiotherapist
        $this->getJson('/api/v1/professionals?search=back%20pain&lat=9.0765&lng=7.3986')
            ->assertOk()
            ->assertJsonFragment(['id' => $physio->id, 'name' => 'Chidi Nwosu'])
            ->assertJsonMissing(['id' => $midwife->id]);
    }

    public function test_lean_booking_creation_without_upfront_symptoms_or_phone(): void
    {
        $patient = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'patient',
            'phone' => '08055554444',
        ]);

        $pro = Professional::create([
            'name' => 'Ibrahim Musa',
            'profession' => 'Nurse',
            'specialization' => 'Home Nursing',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        Sanctum::actingAs($patient);

        $response = $this->postJson('/api/v1/bookings', [
            'professional_id' => $pro->id,
            'scheduled_at' => now()->addMinutes(30)->toIso8601String(),
            'patient_name' => $patient->name,
            'address' => '10 Independence Way, Abuja',
            'latitude' => 9.0765,
            'longitude' => 7.3986,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.professional_id', $pro->id)
            ->assertJsonPath('data.patient_phone', '08055554444')
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_patient_and_professional_avatar_upload_sanitizes_images_and_rejects_spoofed_files(): void
    {
        Storage::fake('public');

        $patient = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'patient',
        ]);

        Sanctum::actingAs($patient);

        // 1. Valid 1x1 PNG image upload (passes real getimagesize header check)
        $validPng = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );
        $validImage = UploadedFile::fake()->createWithContent('avatar.png', $validPng);
        $okRes = $this->post('/api/v1/patient/avatar', ['avatar' => $validImage]);
        $okRes->assertOk()
            ->assertJsonPath('status', 'success');

        $storedPath = $okRes->json('avatar_url');
        $this->assertNotEmpty($storedPath);
        Storage::disk('public')->assertExists($storedPath);

        // 2. Spoofed non-image file with .png extension is rejected
        $spoofed = UploadedFile::fake()->createWithContent('fake.png', '<?php echo "not an image";');
        $this->postJson('/api/v1/patient/avatar', ['avatar' => $spoofed])
            ->assertStatus(422);

        // 3. Professional avatar upload updates both user and professional
        $proUser = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'professional',
        ]);
        Professional::create([
            'user_id' => $proUser->id,
            'name' => 'Amaka Nurse',
            'profession' => 'Nurse',
            'specialization' => 'Home Care',
            'is_approved' => true,
            'verification_status' => 'approved',
        ]);

        Sanctum::actingAs($proUser);
        $proImg = UploadedFile::fake()->createWithContent('clinician.png', $validPng);
        $proRes = $this->post('/api/v1/professional/avatar', ['avatar' => $proImg]);
        $proRes->assertOk()
            ->assertJsonPath('status', 'success');
        Storage::disk('public')->assertExists($proRes->json('avatar_url'));
    }

    public function test_professionals_proximity_orders_nearest_first_using_profile_coordinates(): void
    {
        // Patient saved profile in Keffi (8.8471, 7.8776)
        $patient = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'patient',
            'latitude' => 8.8471,
            'longitude' => 7.8776,
        ]);

        $farUser = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'professional',
            'latitude' => 9.0765,
            'longitude' => 7.3986,
        ]);
        $farPro = Professional::create([
            'user_id' => $farUser->id,
            'name' => 'Abuja Clinician',
            'profession' => 'Nurse',
            'specialization' => 'Nursing',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        $nearUser = User::factory()->create([
            'password' => 'Password123!',
            'role' => 'professional',
            'latitude' => 8.8500,
            'longitude' => 7.8800,
        ]);
        $nearPro = Professional::create([
            'user_id' => $nearUser->id,
            'name' => 'Keffi Clinician',
            'profession' => 'Nurse',
            'specialization' => 'Nursing',
            'is_approved' => true,
            'verification_status' => 'approved',
            'is_available' => true,
        ]);

        Sanctum::actingAs($patient);
        $res = $this->getJson('/api/v1/professionals');
        $res->assertOk();

        $ids = collect($res->json('data'))->pluck('id')->all();
        $this->assertTrue(
            array_search($nearPro->id, $ids, true) < array_search($farPro->id, $ids, true),
            'Expected Keffi clinician to be ordered before Abuja clinician for Keffi patient profile'
        );
    }

    public function test_location_route_caches_and_falls_back_gracefully(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'router.project-osrm.org/*' => \Illuminate\Support\Facades\Http::response([], 503),
        ]);

        $res = $this->getJson('/api/v1/location/route?from_lat=9.0765&from_lng=7.3986&to_lat=8.8471&to_lng=7.8776');
        $res->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.is_fallback', true)
            ->assertJsonPath('data.source', 'haversine');

        $this->assertGreaterThan(0, $res->json('data.distance_km'));
        $this->assertGreaterThanOrEqual(3, $res->json('data.duration_min'));

        // Invalid coordinate bounds return 422
        $this->getJson('/api/v1/location/route?from_lat=999&from_lng=7.3986&to_lat=8.8471&to_lng=7.8776')
            ->assertStatus(422);
    }
}
