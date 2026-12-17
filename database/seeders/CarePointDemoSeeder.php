<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\Booking;
use App\Models\ConsultationRecord;
use App\Models\Message;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CarePointDemoSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('CarePoint@123');

        // 1. ADMIN ACCOUNT
        Admin::updateOrCreate(
            ['email' => 'admin@carepoint.com'],
            [
                'name' => 'CarePoint Administrator',
                'password' => $password,
            ]
        );

        // 2. PATIENT ACCOUNTS
        $patient = User::updateOrCreate(
            ['email' => 'patient@carepoint.com'],
            [
                'name' => 'John Patient',
                'password' => $password,
                'role' => 'patient',
                'phone' => '08012345678',
                'address' => 'Central City',
                'is_active' => true,
            ]
        );

        $patientTwo = User::updateOrCreate(
            ['email' => 'mary@carepoint.com'],
            [
                'name' => 'Mary Johnson',
                'password' => $password,
                'role' => 'patient',
                'phone' => '08087654321',
                'address' => 'North Suburbs',
                'is_active' => true,
            ]
        );

        // 3. PROFESSIONAL LOGIN ACCOUNTS (distinct local coordinates across Abuja)
        $professionalsData = [
            [
                'name' => 'Dr. Elena Vance',
                'email' => 'elena.vance@carepoint.com',
                'phone' => '+1 (555) 019-2831',
                'latitude' => 9.0765,
                'longitude' => 7.3986,
            ],
            [
                'name' => 'Nurse Marcus Reed',
                'email' => 'marcus.reed@carepoint.com',
                'phone' => '+1 (555) 014-9921',
                'latitude' => 9.1082,
                'longitude' => 7.4068,
            ],
            [
                'name' => 'Sarah Chen, DPT',
                'email' => 'sarah.chen@carepoint.com',
                'phone' => '+1 (555) 018-4729',
                'latitude' => 9.0544,
                'longitude' => 7.3585,
            ],
            [
                'name' => 'Dr. Michael Adebayo',
                'email' => 'michael.adebayo@carepoint.com',
                'phone' => '+1 (555) 012-3841',
                'latitude' => 9.0467,
                'longitude' => 7.5150,
            ],
        ];

        $professionalModels = [];

        foreach ($professionalsData as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => $password,
                    'role' => 'professional',
                    'phone' => $data['phone'],
                    'latitude' => $data['latitude'],
                    'longitude' => $data['longitude'],
                    'is_online' => true,
                    'location_updated_at' => now(),
                    'is_active' => true,
                ]
            );

            $professional = Professional::where(
                'name',
                $data['name']
            )->firstOrFail();

            $professional->update([
                'user_id' => $user->id,
                'email' => $data['email'],
                'is_approved' => true,
                'verification_status' => 'approved',
                'is_available' => true,
            ]);

            $professionalModels[$data['email']] = $professional;
        }

        // 4. GET SERVICES
        $generalService = Service::where(
            'slug',
            'general-consultation'
        )->firstOrFail();

        $nursingService = Service::where(
            'slug',
            'nursing-care'
        )->firstOrFail();

        $physioService = Service::where(
            'slug',
            'physiotherapy'
        )->firstOrFail();

        // 5. SAMPLE BOOKINGS

        // Completed consultation
        $completedBooking = Booking::updateOrCreate(
            [
                'patient_email' => $patient->email,
                'professional_id' => $professionalModels[
                    'elena.vance@carepoint.com'
                ]->id,
                'concern_description' => 'Routine general health consultation.',
            ],
            [
                'user_id' => $patient->id,
                'service_id' => $generalService->id,
                'scheduled_at' => now()->subDays(3)->setTime(10, 0),
                'patient_name' => $patient->name,
                'patient_phone' => $patient->phone,
                'address' => $patient->address,
                'status' => 'completed',
                'notes' => 'Demo completed appointment.',
                'professional_notes' => 'Demo consultation completed.',
            ]
        );

        // Confirmed nursing appointment
        $confirmedBooking = Booking::updateOrCreate(
            [
                'patient_email' => $patientTwo->email,
                'professional_id' => $professionalModels[
                    'marcus.reed@carepoint.com'
                ]->id,
                'concern_description' => 'Home nursing and wound dressing service.',
            ],
            [
                'user_id' => $patientTwo->id,
                'service_id' => $nursingService->id,
                'scheduled_at' => now()->addDays(3)->setTime(11, 0),
                'patient_name' => $patientTwo->name,
                'patient_phone' => $patientTwo->phone,
                'address' => $patientTwo->address,
                'status' => 'confirmed',
                'notes' => 'Demo confirmed appointment.',
                'professional_notes' => 'Appointment confirmed for demonstration.',
            ]
        );

        // Pending physiotherapy appointment
        $pendingBooking = Booking::updateOrCreate(
            [
                'patient_email' => $patient->email,
                'professional_id' => $professionalModels[
                    'sarah.chen@carepoint.com'
                ]->id,
                'concern_description' => 'Physiotherapy and mobility assessment.',
            ],
            [
                'user_id' => $patient->id,
                'service_id' => $physioService->id,
                'scheduled_at' => now()->addDays(5)->setTime(14, 0),
                'patient_name' => $patient->name,
                'patient_phone' => $patient->phone,
                'address' => $patient->address,
                'status' => 'pending',
                'notes' => 'Demo pending appointment.',
            ]
        );

        // 6. SAMPLE CONSULTATION RECORD
        ConsultationRecord::updateOrCreate(
            ['booking_id' => $completedBooking->id],
            [
                'patient_id' => $patient->id,
                'professional_id' => $professionalModels[
                    'elena.vance@carepoint.com'
                ]->id,
                'notes' => 'Synthetic demonstration consultation record.',
                'vitals' => [
                    'bp' => '120/80',
                    'pulse' => 75,
                    'temp' => 36.8,
                    'weight' => 70,
                    'spo2' => 98,
                ],
                'diagnosis' => 'Demo record - no actual diagnosis.',
                'prescriptions' => 'No real prescription. Demonstration only.',
                'recommendations' => 'Follow up as required.',
            ]
        );

        // 7. SAMPLE MESSAGES
        Message::updateOrCreate(
            [
                'booking_id' => $confirmedBooking->id,
                'sender_id' => $patientTwo->id,
                'body' => 'Hello, I would like to confirm my appointment.',
            ],
            ['read_at' => null]
        );

        Message::updateOrCreate(
            [
                'booking_id' => $confirmedBooking->id,
                'sender_id' => $professionalModels[
                    'marcus.reed@carepoint.com'
                ]->user_id,
                'body' => 'Your appointment has been confirmed. Thank you.',
            ],
            ['read_at' => now()]
        );

        // 8. SAMPLE NOTIFICATIONS
        DB::table('notifications')->updateOrInsert(
            [
                'user_id' => $patient->id,
                'title' => 'Appointment completed',
            ],
            [
                'type' => 'visit_completed',
                'body' => 'Your general consultation has been completed.',
                'data' => json_encode([
                    'booking_id' => $completedBooking->id,
                ]),
                'is_read' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('notifications')->updateOrInsert(
            [
                'user_id' => $patientTwo->id,
                'title' => 'Appointment confirmed',
            ],
            [
                'type' => 'booking_accepted',
                'body' => 'Your nursing appointment has been confirmed.',
                'data' => json_encode([
                    'booking_id' => $confirmedBooking->id,
                ]),
                'is_read' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );


// Demo conversations between patients and healthcare professionals.

$demoConversations = [
    [
        [
            'sender' => 'patient',
            'body' => 'Hello doctor, I would like to discuss my health concerns before our appointment.',
        ],
        [
            'sender' => 'professional',
            'body' => 'Hello! Thank you for reaching out. I am happy to help. Could you briefly describe what you are experiencing?',
        ],
        [
            'sender' => 'patient',
            'body' => 'I have been feeling uncomfortable recently and would like to get a professional assessment.',
        ],
        [
            'sender' => 'professional',
            'body' => 'I understand. We can discuss your concerns during the consultation. Please let me know if anything changes before your appointment.',
        ],
        [
            'sender' => 'patient',
            'body' => 'Thank you. I appreciate your response.',
        ],
        [
            'sender' => 'professional',
            'body' => 'You are welcome. I look forward to assisting you.',
        ],
    ],
    [
        [
            'sender' => 'patient',
            'body' => 'Good afternoon. I wanted to confirm whether my home visit appointment is still scheduled.',
        ],
        [
            'sender' => 'professional',
            'body' => 'Good afternoon! Yes, your appointment is on our schedule.',
        ],
        [
            'sender' => 'patient',
            'body' => 'Great. Is there anything I need to prepare before the visit?',
        ],
        [
            'sender' => 'professional',
            'body' => 'Please have any relevant medical records or medication information available if possible.',
        ],
        [
            'sender' => 'patient',
            'body' => 'Alright, I will prepare those. Thank you.',
        ],
        [
            'sender' => 'professional',
            'body' => 'You are welcome. See you at the appointment.',
        ],
    ],
];

// Attach conversations to the patient's existing bookings.
$bookings = \App\Models\Booking::where('user_id', $patient->id)
    ->with('professional')
    ->get();

foreach ($bookings as $booking) {
    $professionalUserId = $booking->professional?->user_id;

    if (!$professionalUserId) {
        continue;
    }

    $conversation = $demoConversations[$booking->id % count($demoConversations)];

    foreach ($conversation as $message) {
        $senderId = $message['sender'] === 'patient'
            ? $patient->id
            : $professionalUserId;

        \App\Models\Message::firstOrCreate(
            [
                'booking_id' => $booking->id,
                'sender_id' => $senderId,
                'body' => $message['body'],
            ],
            [
                'read_at' => now(),
            ]
        );
    }
}


        $this->command->info('CarePoint demo data created successfully.');
    }
}
