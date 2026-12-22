<?php

namespace Database\Seeders;

use App\Models\AttendancePermission;
use App\Models\Employee;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AttendancePermissionSeeder extends Seeder
{
    private const MIN_PERMISSIONS_PER_STUDENT = 1;

    private const MAX_PERMISSIONS_PER_STUDENT = 3;

    public function run(): void
    {
        if (AttendancePermission::exists()) {
            return;
        }

        $students = Student::all();
        $counselors = Employee::whereHas('user.roles', function ($q) {
            $q->where('name', 'counselor');
        })->get();

        if ($students->isEmpty() || $counselors->isEmpty()) {
            $this->command?->warn('AttendancePermissionSeeder dilewati: Students atau Counselors tidak ditemukan.');

            return;
        }

        foreach ($students as $student) {
            $permissionCount = rand(self::MIN_PERMISSIONS_PER_STUDENT, self::MAX_PERMISSIONS_PER_STUDENT);

            for ($i = 0; $i < $permissionCount; $i++) {
                $status = $this->randomStatus();
                $counselor = $counselors->random();
                $startDate = Carbon::now()->subDays(rand(4, 30));
                $endDate = $startDate->copy()->addDays(rand(0, 3));

                AttendancePermission::create([
                    'id' => (string) Str::uuid(),
                    'type' => $this->randomType(),
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'reason' => $this->randomReason(),
                    'proof' => null,
                    'status' => $status,
                    'student_id' => $student->id,
                    'counselor_id' => $status !== 'pending' ? $counselor->id : null,
                    'verified_at' => $status !== 'pending' ? Carbon::now()->subDay() : null,
                ]);
            }
        }
    }

    private function randomStatus(): string
    {
        $statuses = ['pending', 'approved', 'rejected'];

        return $statuses[array_rand($statuses)];
    }

    private function randomType(): string
    {
        $types = ['sick', 'permission', 'dispensation'];

        return $types[array_rand($types)];
    }

    private function randomReason(): string
    {
        $reasons = [
            'Sakit demam',
            'Keluarga meninggal',
            'Kegiatan sekolah',
            'Izin keluarga',
            'Acara penting',
            'Kondisi kesehatan',
        ];

        return $reasons[array_rand($reasons)];
    }
}
