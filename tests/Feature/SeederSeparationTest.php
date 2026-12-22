<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeederSeparationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUpTraits()
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        return parent::setUpTraits();
    }

    public function test_default_db_seed_populates_only_master_and_test_accounts_and_is_idempotent(): void
    {
        $this->artisan('db:seed')->assertExitCode(0);
        // Harus idempoten saat dijalankan ulang
        $this->artisan('db:seed')->assertExitCode(0);

        $this->assertGreaterThan(0, DB::table('roles')->count());
        $this->assertGreaterThan(0, DB::table('permissions')->count());
        $this->assertSame(1, DB::table('schools')->count());
        $this->assertSame(6, DB::table('religions')->count());
        $this->assertSame(6, DB::table('majors')->count());
        $this->assertSame(3, DB::table('level_classes')->count());
        $this->assertGreaterThan(0, DB::table('subjects')->count());
        $this->assertSame(3, DB::table('school_years')->count());
        $this->assertSame(7, DB::table('attendance_rules')->count());

        // Hanya akun uji default (UserSeeder: 4 operator + RoleAccountSeeder: 8 pegawai + 2 siswa = 14)
        $this->assertSame(8, DB::table('employees')->count());
        $this->assertSame(2, DB::table('students')->count());
        $this->assertSame(14, DB::table('users')->count());
        $this->assertCount(count(RoleEnum::cases()), DB::table('roles')->get());

        // Tabel transaksional/dummy tidak ikut terisi pada mode default
        $this->assertSame(0, DB::table('classrooms')->count());
        $this->assertSame(0, DB::table('classroom_students')->count());
        $this->assertSame(0, DB::table('lesson_hours')->count());
        $this->assertSame(0, DB::table('lesson_schedules')->count());
        $this->assertSame(0, DB::table('rfids')->count());
        $this->assertSame(0, DB::table('mastercards')->count());
        $this->assertSame(0, DB::table('attendances')->count());
        $this->assertSame(0, DB::table('attendance_permissions')->count());
        $this->assertSame(0, DB::table('promotion_logs')->count());
    }

    public function test_db_seed_with_dummy_and_dumy_options_populates_all_domain_tables_idempotently(): void
    {
        $this->artisan('db:seed', ['--dummy' => true])->assertExitCode(0);
        // Harus tetap aman dan idempoten saat dijalankan ulang dengan alias --dumy
        $this->artisan('db:seed', ['--dumy' => true])->assertExitCode(0);

        $domainTables = [
            'users',
            'roles',
            'permissions',
            'schools',
            'religions',
            'majors',
            'level_classes',
            'subjects',
            'school_years',
            'attendance_rules',
            'employees',
            'students',
            'classrooms',
            'classroom_students',
            'lesson_hours',
            'lesson_schedules',
            'rfids',
            'mastercards',
            'attendances',
            'attendance_permissions',
            'promotion_logs',
        ];

        foreach ($domainTables as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), "Tabel {$table} wajib terisi saat db:seed --dummy.");
        }
    }
}
