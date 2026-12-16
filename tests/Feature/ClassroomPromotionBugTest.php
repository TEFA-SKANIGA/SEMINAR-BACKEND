<?php

namespace Tests\Feature;

use App\Enums\GenderEnum;
use App\Enums\RoleEnum;
use App\Enums\StudentStatusEnum;
use App\Models\Classroom;
use App\Models\ClassroomStudents;
use App\Models\Employee;
use App\Models\LevelClass;
use App\Models\Major;
use App\Models\Religion;
use App\Models\Role;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClassroomPromotionBugTest extends TestCase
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

    private function seedBase(): array
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(
                ['name' => $role->value],
                ['id' => (string) Str::uuid(), 'guard_name' => 'web']
            );
        }

        $operator = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Operator M04',
            'slug' => 'operator-m04-' . Str::random(5),
            'email' => 'operator.' . Str::random(5) . '@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $operator->assignRole(RoleEnum::SCHOOL->value);
        Sanctum::actingAs($operator);

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $levelX = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $levelXI = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'XI', 'level_order' => 2]);

        return compact('religion', 'major', 'levelX', 'levelXI');
    }

    private function createHomeroomEmployee(Religion $religion, string $suffix): Employee
    {
        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => "Wali {$suffix}",
            'slug' => 'wali-' . Str::slug($suffix) . '-' . Str::random(4),
            'email' => 'wali.' . Str::random(6) . '@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole(RoleEnum::HOMEROOM_TEACHER->value);

        return Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'nip' => '199001010000' . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);
    }

    private function createActiveStudentInClassroom(Religion $religion, Classroom $classroom, string $nisn): Student
    {
        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => "Siswa {$nisn}",
            'slug' => "siswa-{$nisn}",
            'email' => "siswa.{$nisn}@skaniga.com",
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole(RoleEnum::STUDENT->value);

        $student = Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'nisn' => $nisn,
            'religion_id' => $religion->id,
            'gender' => GenderEnum::FEMALE->value,
            'birth_date' => '2008-05-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
        ]);

        ClassroomStudents::create([
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
            'active_unique_guard' => $student->id,
        ]);

        return $student;
    }

    public function test_m04_promote_selects_immediate_next_school_year_instead_of_jumping_to_latest(): void
    {
        $base = $this->seedBase();
        $homeroomA = $this->createHomeroomEmployee($base['religion'], 'A');
        $homeroomTarget = $this->createHomeroomEmployee($base['religion'], 'Target');

        $year2024 = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2024/2025', 'active' => false]);
        $year2025 = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2025/2026', 'active' => true]);
        SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => false]);

        $sourceClassroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1-2024',
            'major_id' => $base['major']->id,
            'level_class_id' => $base['levelX']->id,
            'school_year_id' => $year2024->id,
            'homeroom_teacher_id' => $homeroomA->id,
        ]);

        $this->createActiveStudentInClassroom($base['religion'], $sourceClassroom, '0011223344');

        $response = $this->postJson("/api/classrooms/{$sourceClassroom->id}/promote", [
            'homeroom_teacher_id' => $homeroomTarget->id,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.promotion.from_school_year', '2024/2025')
            ->assertJsonPath('data.promotion.to_school_year', '2025/2026')
            ->assertJsonPath('data.destination_classroom.school_year', '2025/2026');

        $this->assertDatabaseHas('classrooms', [
            'name' => 'XI RPL 1',
            'school_year_id' => $year2025->id,
            'homeroom_teacher_id' => $homeroomTarget->id,
        ]);
    }

    public function test_m04_promote_fails_when_no_newer_school_year_exists(): void
    {
        $base = $this->seedBase();
        $homeroomA = $this->createHomeroomEmployee($base['religion'], 'A');
        $homeroomTarget = $this->createHomeroomEmployee($base['religion'], 'Target');

        SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2024/2025', 'active' => false]);
        $year2025 = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2025/2026', 'active' => true]);

        $sourceClassroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1-2025',
            'major_id' => $base['major']->id,
            'level_class_id' => $base['levelX']->id,
            'school_year_id' => $year2025->id,
            'homeroom_teacher_id' => $homeroomA->id,
        ]);

        $student = $this->createActiveStudentInClassroom($base['religion'], $sourceClassroom, '0011223345');

        $response = $this->postJson("/api/classrooms/{$sourceClassroom->id}/promote", [
            'homeroom_teacher_id' => $homeroomTarget->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false);

        // Pastikan siswa tetap aktif di kelas asal (tidak mundur ke 2024/2025)
        $this->assertDatabaseHas('classroom_students', [
            'classroom_id' => $sourceClassroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);
    }

    public function test_m04_promote_rejects_homeroom_teacher_conflict_in_target_school_year(): void
    {
        $base = $this->seedBase();
        $homeroomSource = $this->createHomeroomEmployee($base['religion'], 'Source');
        $busyHomeroom = $this->createHomeroomEmployee($base['religion'], 'Busy');

        $year2025 = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2025/2026', 'active' => true]);
        $year2026 = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => false]);

        $sourceClassroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1-2025',
            'major_id' => $base['major']->id,
            'level_class_id' => $base['levelX']->id,
            'school_year_id' => $year2025->id,
            'homeroom_teacher_id' => $homeroomSource->id,
        ]);

        $existingDestination = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'XI RPL 1',
            'slug' => 'XI-RPL-1-2026',
            'major_id' => $base['major']->id,
            'level_class_id' => $base['levelXI']->id,
            'school_year_id' => $year2026->id,
            'homeroom_teacher_id' => null,
        ]);

        // Guru sudah menjadi wali kelas di kelas lain pada tahun ajaran target (2026/2027)
        Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'XI RPL 2',
            'slug' => 'XI-RPL-2-2026',
            'major_id' => $base['major']->id,
            'level_class_id' => $base['levelXI']->id,
            'school_year_id' => $year2026->id,
            'homeroom_teacher_id' => $busyHomeroom->id,
        ]);

        $student = $this->createActiveStudentInClassroom($base['religion'], $sourceClassroom, '0011223346');

        $response = $this->postJson("/api/classrooms/{$sourceClassroom->id}/promote", [
            'homeroom_teacher_id' => $busyHomeroom->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false);

        // Wali kelas tujuan yang sudah ada tidak tertimpa & siswa tetap aktif di kelas asal
        $this->assertNull($existingDestination->fresh()->homeroom_teacher_id);
        $this->assertDatabaseHas('classroom_students', [
            'classroom_id' => $sourceClassroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);
    }

    public function test_m04_promote_allows_existing_destination_same_homeroom_teacher(): void
    {
        $base = $this->seedBase();
        $homeroomSource = $this->createHomeroomEmployee($base['religion'], 'Source');
        $homeroomDest = $this->createHomeroomEmployee($base['religion'], 'Dest');

        $year2025 = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2025/2026', 'active' => true]);
        $year2026 = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => false]);

        $sourceClassroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1-2025',
            'major_id' => $base['major']->id,
            'level_class_id' => $base['levelX']->id,
            'school_year_id' => $year2025->id,
            'homeroom_teacher_id' => $homeroomSource->id,
        ]);

        $existingDestination = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'XI RPL 1',
            'slug' => 'XI-RPL-1-2026',
            'major_id' => $base['major']->id,
            'level_class_id' => $base['levelXI']->id,
            'school_year_id' => $year2026->id,
            'homeroom_teacher_id' => $homeroomDest->id,
        ]);

        $student = $this->createActiveStudentInClassroom($base['religion'], $sourceClassroom, '0011223347');

        $response = $this->postJson("/api/classrooms/{$sourceClassroom->id}/promote", [
            'homeroom_teacher_id' => $homeroomDest->id,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.destination_classroom.id', $existingDestination->id);

        $this->assertDatabaseHas('classroom_students', [
            'classroom_id' => $existingDestination->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);
    }
}
