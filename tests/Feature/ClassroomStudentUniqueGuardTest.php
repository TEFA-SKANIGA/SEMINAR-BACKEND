<?php

namespace Tests\Feature;

use App\Contracts\Repositories\Operator\ClassroomStudentsRepository;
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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClassroomStudentUniqueGuardTest extends TestCase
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

    public function test_m03_active_unique_guard_is_mass_assignable_and_enforces_single_active_classroom(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(
                ['name' => $role->value],
                ['id' => (string) Str::uuid(), 'guard_name' => 'web']
            );
        }

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);

        $homeroomUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Wali M03',
            'slug' => 'wali-m03',
            'email' => 'wali.m03@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $homeroomUser->assignRole(RoleEnum::HOMEROOM_TEACHER->value);

        $homeroom = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $homeroomUser->id,
            'nip' => '199001010000000011',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);

        $classroomA = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $homeroom->id,
        ]);

        $classroomB = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 2',
            'slug' => 'X-RPL-2',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $homeroom->id,
        ]);

        $studentUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa M03',
            'slug' => 'siswa-m03',
            'email' => 'siswa.m03@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $studentUser->assignRole(RoleEnum::STUDENT->value);

        $student = Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $studentUser->id,
            'nisn' => '0098765432',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::FEMALE->value,
            'birth_date' => '2008-03-15',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
        ]);

        /** @var ClassroomStudentsRepository $repo */
        $repo = app(ClassroomStudentsRepository::class);
        $repo->addStudents($classroomA->id, [$student->id]);

        $this->assertDatabaseHas('classroom_students', [
            'classroom_id' => $classroomA->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
            'active_unique_guard' => $student->id,
        ]);

        // Siswa yang masih aktif di kelas A tidak bisa ditambahkan lagi sebagai aktif di kelas B
        $threwDuplicate = false;
        try {
            $repo->addStudents($classroomB->id, [$student->id]);
        } catch (QueryException $e) {
            $threwDuplicate = true;
        }
        $this->assertTrue($threwDuplicate, 'active_unique_guard harus menolak 2 keanggotaan aktif untuk siswa yang sama.');

        // Setelah dinonaktifkan di kelas A (guard = null), siswa boleh masuk ke kelas B
        $repo->removeStudent($classroomA->id, $student->id);

        $this->assertDatabaseHas('classroom_students', [
            'classroom_id' => $classroomA->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::INACTIVE->value,
            'active_unique_guard' => null,
        ]);

        $repo->addStudents($classroomB->id, [$student->id]);

        $this->assertDatabaseHas('classroom_students', [
            'classroom_id' => $classroomB->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
            'active_unique_guard' => $student->id,
        ]);

        // Verifikasi mass assignment create() langsung seperti pada ClassroomStudentImport
        $created = ClassroomStudents::create([
            'classroom_id' => $classroomA->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::INACTIVE->value,
            'active_unique_guard' => null,
        ]);
        $this->assertNull($created->active_unique_guard);
    }
}
