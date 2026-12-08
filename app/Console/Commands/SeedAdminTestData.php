<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Models\Professional;
use Illuminate\Support\Facades\Hash;

class SeedAdminTestData extends Command
{
    protected $signature = 'carewell:seed-test-data';
    protected $description = 'Inserts real test rows into the users and professionals database tables.';

    public function handle()
    {
        $this->info('Inserting real rows into the database...');

        // 1. Insert a real Pending Professional into the database
        $pendingUser = User::firstOrCreate(
            ['email' => 'pending.doc@carewell.test'],
            [
                'name' => 'Dr. Pending Clinician',
                'password' => Hash::make('password123'),
                'role' => 'professional',
                'is_active' => true,
            ]
        );
        Professional::updateOrCreate(
            ['user_id' => $pendingUser->id],
            [
                'name' => 'Dr. Pending Clinician',
                'email' => 'pending.doc@carewell.test',
                'specialization' => 'General Physician',
                'is_approved' => false,
                'is_available' => true,
            ]
        );

        // 2. Insert a real Suspended Professional into the database
        $suspendedUser = User::firstOrCreate(
            ['email' => 'suspended.doc@carewell.test'],
            [
                'name' => 'Dr. Suspended Clinician',
                'password' => Hash::make('password123'),
                'role' => 'professional',
                'is_active' => false,
            ]
        );
        Professional::updateOrCreate(
            ['user_id' => $suspendedUser->id],
            [
                'name' => 'Dr. Suspended Clinician',
                'email' => 'suspended.doc@carewell.test',
                'specialization' => 'Cardiologist',
                'is_approved' => true,
                'is_available' => false,
            ]
        );

        // 3. Insert a real Verified Active Professional into the database
        $activeUser = User::firstOrCreate(
            ['email' => 'active.doc@carewell.test'],
            [
                'name' => 'Dr. Active Clinician',
                'password' => Hash::make('password123'),
                'role' => 'professional',
                'is_active' => true,
            ]
        );
        Professional::updateOrCreate(
            ['user_id' => $activeUser->id],
            [
                'name' => 'Dr. Active Clinician',
                'email' => 'active.doc@carewell.test',
                'specialization' => 'Pediatrician',
                'is_approved' => true,
                'is_available' => true,
            ]
        );

        $this->info('Real database rows inserted successfully!');
    }
}