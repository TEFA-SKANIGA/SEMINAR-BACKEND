<?php

namespace Tests\Feature\Api;

use App\Enums\DayEnum;
use App\Enums\GenderEnum;
use App\Enums\RoleEnum;
use App\Enums\StudentStatusEnum;
use App\Models\Classroom;
use App\Models\ClassroomStudents;
use App\Models\Employee;
use App\Models\LessonHour;
use App\Models\LessonSchedule;
use App\Models\LevelClass;
use App\Models\Major;
use App\Models\Religion;
use App\Models\Role;
use App\Models\School;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait InteractsWithSchoolApi
{
    protected function seedRoles(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(
                ['name' => $role->value],
                ['id' => (string) Str::uuid(), 'guard_name' => 'web']
            );
        }
    }

    protected function seedSchoolContext(): array
    {
        $this->seedRoles();

        $school = School::create([
            'id' => (string) Str::uuid(),
            'name' => 'SMKN 3 Pamekasan',
            'principal_name' => 'Drs. Kepala Sekolah',
            'npsn' => '20527173',
            'phone' => '0324322222',
            'email' => 'info@skaniga.com',
            'school_type' => 'smk',
            'accreditation' => 'a',
            'address' => 'Jl. Kabupaten No. 103',
        ]);

        $religion = Religion::create([
            'id' => (string) Str::uuid(),
            'name' => 'Islam',
        ]);

        $major = Major::forceCreate([
            'id' => (string) Str::uuid(),
            'name' => 'Rekayasa Perangkat Lunak',
            'code' => 'RPL',
        ]);

        $levelX = LevelClass::create([
            'id' => (string) Str::uuid(),
            'name' => 'X',
            'level_order' => 1,
        ]);

        $levelXI = LevelClass::create([
            'id' => (string) Str::uuid(),
            'name' => 'XI',
            'level_order' => 2,
        ]);

        $schoolYear = SchoolYear::create([
            'id' => (string) Str::uuid(),
            'name' => '2025/2026',
            'active' => true,
        ]);

        $subject = Subject::create([
            'id' => (string) Str::uuid(),
            'name' => 'Matematika',
        ]);

        return compact('school', 'religion', 'major', 'levelX', 'levelXI', 'schoolYear', 'subject');
    }

    protected function createEmployeeWithRole(
        Religion $religion,
        RoleEnum|array $roles,
        ?string $name = null,
        ?string $email = null
    ): Employee {
        $roleValues = is_array($roles)
            ? array_map(fn ($r) => $r instanceof RoleEnum ? $r->value : $r, $roles)
            : [$roles->value];

        $displayName = $name ?? 'Pegawai '.Str::random(5);
        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => $displayName,
            'slug' => Str::slug($displayName).'-'.Str::random(5),
            'email' => $email ?? strtolower(Str::slug($displayName).'.'.Str::random(5)).'@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $user->syncRoles($roleValues);

        return Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'image' => 'default_image/teacher-boy.png',
            'nip' => '19900101'.str_pad((string) random_int(1, 9999999999), 10, '0', STR_PAD_LEFT),
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Pendidikan No. 1',
        ]);
    }

    protected function createStudentAccount(
        Religion $religion,
        ?string $name = null,
        ?string $nisn = null
    ): Student {
        $displayName = $name ?? 'Siswa '.Str::random(5);
        $studentNisn = $nisn ?? (string) random_int(1000000000, 9999999999);
        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => $displayName,
            'slug' => Str::slug($displayName).'-'.Str::random(5),
            'email' => strtolower("{$studentNisn}.".Str::random(4)).'@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole(RoleEnum::STUDENT->value);

        return Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'image' => 'default_image/student-boy.png',
            'nisn' => $studentNisn,
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2009-05-12',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Trunojoyo No. 5',
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);
    }

    protected function assignStudentToClassroom(Student $student, Classroom $classroom): ClassroomStudents
    {
        return ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
            'active_unique_guard' => $student->id,
        ]);
    }

    protected function createClassroom(
        array $ctx,
        Employee $homeroomTeacher,
        string $name = 'X RPL 1',
        ?SchoolYear $schoolYear = null,
        ?LevelClass $level = null
    ): Classroom {
        return Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'major_id' => $ctx['major']->id,
            'level_class_id' => ($level ?? $ctx['levelX'])->id,
            'school_year_id' => ($schoolYear ?? $ctx['schoolYear'])->id,
            'homeroom_teacher_id' => $homeroomTeacher->id,
        ]);
    }

    protected function createLessonHour(
        DayEnum $day = DayEnum::MONDAY,
        string $start = '07:00',
        string $end = '07:45',
        int $order = 1,
        bool $isLesson = true
    ): LessonHour {
        return LessonHour::create([
            'id' => (string) Str::uuid(),
            'day' => $day->value,
            'name' => $isLesson ? "Jam ke - {$order}" : "Istirahat - {$order}",
            'start' => $start,
            'end' => $end,
            'is_lesson' => $isLesson,
            'order' => $order,
        ]);
    }

    protected function createLessonSchedule(
        Classroom $classroom,
        LessonHour $hour,
        Employee $teacher,
        Subject $subject,
        DayEnum $day = DayEnum::MONDAY
    ): LessonSchedule {
        return LessonSchedule::create([
            'id' => (string) Str::uuid(),
            'day' => $day->value,
            'classroom_id' => $classroom->id,
            'lesson_hour_id' => $hour->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
        ]);
    }
}
