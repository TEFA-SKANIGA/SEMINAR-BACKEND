<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    /**
     * Seed data sistem, master, tahun ajaran/aturan default, dan akun uji tiap role.
     * Untuk mengisi data dummy seluruh tabel, jalankan:
     * php artisan db:seed --dummy (atau --dumy)
     */
    public function run(): void
    {
        $this->call([
            // System
            RoleSeeder::class,
            PermissionSeeder::class,
            UserSeeder::class,
            // Data Master
            SchoolSeeder::class,
            ReligionSeeder::class,
            MajorSeeder::class,
            LevelClassSeeder::class,
            SubjectSeeder::class,
            // Default Setup & Akun Uji Tiap Role (untuk testing API)
            SchoolYearSeeder::class,
            AttendanceRuleSeeder::class,
            RoleAccountSeeder::class,
        ]);
    }
}
