<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DummySeeder extends Seeder
{
    /**
     * Seed data default beserta seluruh data dummy di semua tabel domain.
     */
    public function run(): void
    {
        $this->call([
            DatabaseSeeder::class,
            EmployeeSeeder::class,
            StudentSeeder::class,
            ClassroomSeeder::class,
            ClassroomStudentSeeder::class,
            LessonHourSeeder::class,
            LessonScheduleSeeder::class,
            RfidSeeder::class,
            MastercardSeeder::class,
            AttendanceSeeder::class,
            AttendancePermissionSeeder::class,
            PromotionLogSeeder::class,
        ]);
    }
}
