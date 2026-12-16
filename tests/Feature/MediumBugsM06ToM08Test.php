<?php

namespace Tests\Feature;

use App\Contracts\Interfaces\AttendanceInterface;
use App\Contracts\Interfaces\AttendancePermissionInterface;
use App\Contracts\Repositories\AttendancePermissionRepository;
use App\Enums\GenderEnum;
use App\Enums\RfidStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\LevelClass;
use App\Models\Major;
use App\Models\Religion;
use App\Models\Rfid;
use App\Models\Role;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Services\Homeroom_Teacher\HomeroomTeacherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MediumBugsM06ToM08Test extends TestCase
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

    private function seedRoles(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(
                ['name' => $role->value],
                ['id' => (string) Str::uuid(), 'guard_name' => 'web']
            );
        }
    }

    public function test_m06_homeroom_teacher_gets_only_active_school_year_classroom(): void
    {
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $levelX = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $levelXI = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'XI', 'level_order' => 2]);

        $oldYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2025/2026', 'active' => false]);
        $activeYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);

        $homeroomUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Wali M06',
            'slug' => 'wali-m06',
            'email' => 'wali.m06@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $homeroomUser->assignRole(RoleEnum::HOMEROOM_TEACHER->value);

        $employee = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $homeroomUser->id,
            'nip' => '199001010000000061',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);

        // Kelas di tahun ajaran lama (inactive) dibuat lebih dulu
        Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1-OLD',
            'major_id' => $major->id,
            'level_class_id' => $levelX->id,
            'school_year_id' => $oldYear->id,
            'homeroom_teacher_id' => $employee->id,
        ]);

        /** @var HomeroomTeacherService $service */
        $service = app(HomeroomTeacherService::class);

        // Jika belum punya kelas di tahun ajaran aktif, harus mengembalikan null
        $this->assertNull($service->getTeacherClassroom($homeroomUser));

        // Setelah punya kelas di tahun ajaran aktif, harus memilih kelas tahun aktif tersebut
        $activeClassroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'XI RPL 1',
            'slug' => 'XI-RPL-1-ACTIVE',
            'major_id' => $major->id,
            'level_class_id' => $levelXI->id,
            'school_year_id' => $activeYear->id,
            'homeroom_teacher_id' => $employee->id,
        ]);

        $result = $service->getTeacherClassroom($homeroomUser->fresh());

        $this->assertNotNull($result);
        $this->assertSame($activeClassroom->id, $result['id']);
        $this->assertSame('XI RPL 1', $result['name']);
        $this->assertSame('2026/2027', $result['school_year']);
    }

    public function test_m07_rfid_store_respects_optional_status_and_defaults_to_active(): void
    {
        $this->seedRoles();
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $operator = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Operator M07',
            'slug' => 'operator-m07',
            'email' => 'operator.m07@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $operator->assignRole(RoleEnum::SCHOOL->value);
        Sanctum::actingAs($operator);

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);

        $studentUser1 = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa 1 M07',
            'slug' => 'siswa-1-m07',
            'email' => 'siswa1.m07@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $studentUser1->assignRole(RoleEnum::STUDENT->value);

        $student1 = Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $studentUser1->id,
            'nisn' => '0011223301',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2008-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. 1',
        ]);

        $studentUser2 = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa 2 M07',
            'slug' => 'siswa-2-m07',
            'email' => 'siswa2.m07@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $studentUser2->assignRole(RoleEnum::STUDENT->value);

        $student2 = Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $studentUser2->id,
            'nisn' => '0011223302',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::FEMALE->value,
            'birth_date' => '2008-01-02',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. 2',
        ]);

        // Status eksplisit 'inactive' harus dipertahankan
        $inactiveResponse = $this->postJson('/api/rfids', [
            'rfid' => '0012345601',
            'student_id' => $student1->id,
            'status' => RfidStatusEnum::INACTIVE->value,
        ]);

        $inactiveResponse->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.status.value', RfidStatusEnum::INACTIVE->value);

        $this->assertSame(
            RfidStatusEnum::INACTIVE,
            Rfid::where('student_id', $student1->id)->firstOrFail()->status
        );

        // Tanpa field status tetap default ke 'active'
        $defaultResponse = $this->postJson('/api/rfids', [
            'rfid' => '0012345602',
            'student_id' => $student2->id,
        ]);

        $defaultResponse->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.status.value', RfidStatusEnum::ACTIVE->value);
    }

    public function test_m08_attendance_permission_repository_implements_attendance_permission_interface(): void
    {
        $resolved = app(AttendancePermissionInterface::class);

        $this->assertInstanceOf(AttendancePermissionRepository::class, $resolved);
        $this->assertInstanceOf(AttendancePermissionInterface::class, $resolved);
        $this->assertNotInstanceOf(AttendanceInterface::class, $resolved);
        $this->assertInstanceOf(LengthAwarePaginator::class, $resolved->paginate());
    }
}
