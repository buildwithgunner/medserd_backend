<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\Booking;
use App\Models\ConsultationRecord;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Professional;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanupDemoData extends Command
{
    protected $signature = 'carewell:cleanup-demo
                            {--dry-run : Preview seeded records that would be removed without deleting}
                            {--force : Skip confirmation prompt}
                            {--include-admin : Also remove the seeded admin@carepoint.com account}';

    protected $description = 'Safely remove seeded demo users, professionals, and demo bookings without touching real accounts';

    private array $demoUserEmails = [
        'patient@carepoint.com',
        'mary@carepoint.com',
        'elena.vance@carepoint.com',
        'marcus.reed@carepoint.com',
        'sarah.chen@carepoint.com',
        'michael.adebayo@carepoint.com',
    ];

    private array $demoProfessionalEmails = [
        'elena.vance@homevisithealth.com',
        'marcus.reed@homevisithealth.com',
        'sarah.chen@homevisithealth.com',
        'michael.adebayo@homevisithealth.com',
        'elena.vance@carepoint.com',
        'marcus.reed@carepoint.com',
        'sarah.chen@carepoint.com',
        'michael.adebayo@carepoint.com',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $demoUsers = User::whereIn('email', $this->demoUserEmails)->get();
        $demoUserIds = $demoUsers->pluck('id')->all();

        $demoPros = Professional::whereIn('email', $this->demoProfessionalEmails)
            ->orWhereIn('user_id', $demoUserIds)
            ->get();
        $demoProIds = $demoPros->pluck('id')->all();

        $demoBookings = Booking::where(function ($q) use ($demoUserIds, $demoProIds) {
            if ($demoUserIds !== []) {
                $q->whereIn('user_id', $demoUserIds);
            }
            if ($demoProIds !== []) {
                $q->orWhereIn('professional_id', $demoProIds);
            }
            $q->orWhere('notes', 'like', 'Demo %');
        })->get();
        $demoBookingIds = $demoBookings->pluck('id')->all();

        $this->info('Seeded / Demo records matched:');
        $this->line(" - Demo Users: {$demoUsers->count()}");
        $this->line(" - Demo Professionals: {$demoPros->count()}");
        $this->line(" - Demo Bookings: {$demoBookings->count()}");

        if ($dryRun) {
            $this->warn('Dry run complete. No records were modified or deleted.');
            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Proceed with deleting ONLY the demo records listed above?')) {
            $this->comment('Cancelled.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($demoBookingIds, $demoUserIds, $demoProIds) {
            if ($demoBookingIds !== []) {
                Message::whereIn('booking_id', $demoBookingIds)->delete();
                ConsultationRecord::whereIn('booking_id', $demoBookingIds)->delete();
                Booking::whereIn('id', $demoBookingIds)->delete();
            }

            if ($demoUserIds !== []) {
                Notification::whereIn('user_id', $demoUserIds)->delete();
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->whereIn('tokenable_id', $demoUserIds)
                    ->delete();
            }

            if ($demoProIds !== []) {
                DB::table('professional_service')->whereIn('professional_id', $demoProIds)->delete();
                DB::table('professional_service_area')->whereIn('professional_id', $demoProIds)->delete();
                Professional::whereIn('id', $demoProIds)->delete();
            }

            if ($demoUserIds !== []) {
                User::whereIn('id', $demoUserIds)->delete();
            }

            if ($this->option('include-admin')) {
                Admin::where('email', 'admin@carepoint.com')->delete();
            }
        });

        $this->info('Seeded demo records removed safely. Real accounts and bookings remain intact.');
        return self::SUCCESS;
    }
}
