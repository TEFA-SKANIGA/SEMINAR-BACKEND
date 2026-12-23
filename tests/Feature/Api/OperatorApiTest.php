<?php

namespace Tests\Feature\Api;

use App\Enums\AttendanceStatusEnum;
use App\Enums\DayEnum;
use App\Enums\RoleEnum;
use App\Models\Attendance;
use App\Models\Rfid;
use App\Models\SchoolYear;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OperatorApiTest extends TestCase
{
    use InteractsWithSchoolApi, RefreshDatabase;

    protected function setUpTraits()
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'services.rfid.external_validation' => false,
        ]);
        DB::purge('sqlite');

        return parent::setUpTraits();
    }

    public function test_non_operator_is_forbidden_from_operator_endpoints(): void
    {
        $ctx = $this->seedSchoolContext();
        $student = $this->createStudentAccount($ctx['religion']);

        Sanctum::actingAs($student->user, ['*']);

        $this->getJson('/api/dashboard/counters')->assertStatus(403);
        $this->getJson('/api/subjects')->assertStatus(403);
        $this->getJson('/api/employees')->assertStatus(403);
        $this->getJson('/api/students')->assertStatus(403);
    }

    public function test_operator_dashboard_school_and_master_data_endpoints(): void
    {
        $ctx = $this->seedSchoolContext();
        $operator = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::SCHOOL);
        $homeroom = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::HOMEROOM_TEACHER);
        $classroom = $this->createClassroom($ctx, $homeroom);
        $student = $this->createStudentAccount($ctx['religion']);
        $cs = $this->assignStudentToClassroom($student, $classroom);

        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs->id,
            'student_id' => $student->id,
            'date' => now()->toDateString(),
            'checkin_time' => '06:55:00',
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::PRESENT->value,
        ]);

        Sanctum::actingAs($operator->user, ['*']);

        $this->getJson('/api/dashboard/counters')
            ->assertOk()
            ->assertJsonStructure(['status', 'message', 'data' => ['total_students', 'total_employees', 'total_majors', 'total_classrooms']]);

        $this->getJson('/api/dashboard/tap-history')->assertOk()->assertJsonPath('status', true);
        $this->getJson('/api/dashboard/statistic-today')->assertOk()->assertJsonPath('status', true);
        $this->getJson('/api/dashboard/statistic-monthly')->assertOk()->assertJsonPath('status', true);

        $this->getJson('/api/school-information')->assertOk()->assertJsonPath('data.0.npsn', '20527173');
        $this->postJson('/api/school-information/update', ['name' => 'SMKN 3 Updated'])
            ->assertOk()
            ->assertJsonPath('data.name', 'SMKN 3 Updated');

        $this->getJson('/api/roles')->assertOk()->assertJsonPath('status', true);
        $this->getJson('/api/religions')->assertOk()->assertJsonPath('status', true);
        $this->getJson('/api/majors')->assertOk()->assertJsonPath('status', true);
        $this->getJson('/api/level-classes')->assertOk()->assertJsonPath('status', true);
        $this->getJson('/api/semesters/active')->assertOk()->assertJsonStructure(['data' => ['semester', 'month']]);
    }

    public function test_operator_subjects_crud_and_pagination_is_12(): void
    {
        $ctx = $this->seedSchoolContext();
        $operator = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::SCHOOL);
        Sanctum::actingAs($operator->user, ['*']);

        for ($i = 1; $i <= 14; $i++) {
            Subject::create(['id' => (string) Str::uuid(), 'name' => "Mapel {$i}"]);
        }

        $this->getJson('/api/subjects')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 12)
            ->assertJsonCount(12, 'data');

        $created = $this->postJson('/api/subjects', ['name' => 'Basis Data'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Basis Data');

        $subjectId = $created->json('data.id');

        $this->getJson("/api/subjects/{$subjectId}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Basis Data');

        // Updating with its own name must pass unique rule ignoring {subject}
        $this->putJson("/api/subjects/{$subjectId}", ['name' => 'Basis Data'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Basis Data');

        $this->putJson("/api/subjects/{$subjectId}", ['name' => 'Matematika'])
            ->assertStatus(422);

        $this->putJson("/api/subjects/{$subjectId}", ['name' => 'Pemrograman Web'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Pemrograman Web');

        $this->deleteJson("/api/subjects/{$subjectId}")->assertOk();
        $this->getJson("/api/subjects/{$subjectId}")->assertStatus(404);
    }

    public function test_operator_school_years_employees_students_and_classrooms_flows(): void
    {
        $ctx = $this->seedSchoolContext();
        $operator = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::SCHOOL);
        Sanctum::actingAs($operator->user, ['*']);

        // School years
        $this->getJson('/api/school-years')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 12);
        $this->getJson('/api/school-years/active')
            ->assertOk()
            ->assertJsonPath('data.name', '2025/2026');

        $newYearId = $this->postJson('/api/school-years')
            ->assertCreated()
            ->assertJsonPath('data.name', '2026/2027')
            ->assertJsonPath('data.active', true)
            ->json('data.id');

        // Cannot delete active school year (422)
        $this->deleteJson("/api/school-years/{$newYearId}")->assertStatus(422);

        // Reactivate original and delete inactive
        $this->postJson("/api/school-years/{$ctx['schoolYear']->id}/activate")->assertOk();
        $this->deleteJson("/api/school-years/{$newYearId}")->assertOk();

        // Employees CRUD
        $empId = $this->postJson('/api/employees', [
            'name' => 'Guru Baru',
            'email' => 'gurubaru@skaniga.com',
            'nip' => '198801012015011001',
            'religion_id' => $ctx['religion']->id,
            'gender' => 'male',
            'birth_date' => '1988-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Guru No. 1',
            'roles' => [RoleEnum::TEACHER->value, RoleEnum::HOMEROOM_TEACHER->value],
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/employees?search=Guru')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 15);
        $this->getJson("/api/employees/{$empId}")->assertOk();
        $this->putJson("/api/employees/{$empId}", [
            'name' => 'Guru Updated',
            'email' => 'gurubaru@skaniga.com',
            'nip' => '198801012015011001',
            'religion_id' => $ctx['religion']->id,
            'gender' => 'male',
            'birth_date' => '1988-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Guru No. 2',
            'roles' => [RoleEnum::HOMEROOM_TEACHER->value],
        ])->assertOk()->assertJsonPath('data.name', 'Guru Updated');

        // Students CRUD
        $studentId = $this->postJson('/api/students', [
            'name' => 'Siswa Baru',
            'email' => 'siswabaru@skaniga.com',
            'nisn' => '0081112223',
            'religion_id' => $ctx['religion']->id,
            'gender' => 'female',
            'birth_date' => '2009-02-02',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa No. 2',
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/students?search=Siswa')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 15);
        $this->getJson("/api/students/{$studentId}")->assertOk();
        $this->putJson("/api/students/{$studentId}", [
            'name' => 'Siswa Updated',
            'email' => 'siswabaru@skaniga.com',
            'nisn' => '0081112223',
            'religion_id' => $ctx['religion']->id,
            'gender' => 'female',
            'birth_date' => '2009-02-02',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa No. 3',
        ])->assertOk()->assertJsonPath('data.name', 'Siswa Updated');

        // Classroom CRUD + student assignment
        $classroomId = $this->postJson('/api/classrooms', [
            'name' => '1',
            'major_id' => $ctx['major']->id,
            'level_class_id' => $ctx['levelX']->id,
            'school_year_id' => $ctx['schoolYear']->id,
            'homeroom_teacher_id' => $empId,
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/classrooms')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 9);
        $this->getJson("/api/classrooms/{$classroomId}")->assertOk();

        $this->getJson("/api/classrooms/{$classroomId}/students-available")
            ->assertOk()
            ->assertJsonFragment(['id' => $studentId]);

        $this->postJson("/api/classrooms/{$classroomId}/students-add", [
            'student_ids' => [$studentId],
        ])->assertOk();

        $this->getJson("/api/classrooms/{$classroomId}/students")
            ->assertOk()
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonCount(1, 'data');

        $this->deleteJson("/api/classrooms/{$classroomId}/student-remove/{$studentId}")->assertOk();

        $this->deleteJson("/api/students/{$studentId}")->assertOk();
        $this->deleteJson("/api/employees/{$empId}")->assertOk();
    }

    public function test_operator_lesson_hours_schedules_attendance_rules_and_rfid_status_codes(): void
    {
        $ctx = $this->seedSchoolContext();
        $operator = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::SCHOOL);
        $teacher = $this->createEmployeeWithRole($ctx['religion'], [RoleEnum::TEACHER, RoleEnum::HOMEROOM_TEACHER]);
        $classroom = $this->createClassroom($ctx, $teacher);
        $student1 = $this->createStudentAccount($ctx['religion'], 'Siswa Satu', '0081000001');
        $student2 = $this->createStudentAccount($ctx['religion'], 'Siswa Dua', '0081000002');
        $this->assignStudentToClassroom($student1, $classroom);

        Sanctum::actingAs($operator->user, ['*']);

        // Lesson hours: create, overlap 422, getByDay, update
        $hourId = $this->postJson('/api/lesson-hours', [
            'day' => DayEnum::MONDAY->value,
            'start' => '07:00',
            'end' => '07:45',
            'is_lesson' => true,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/lesson-hours', [
            'day' => DayEnum::MONDAY->value,
            'start' => '07:30',
            'end' => '08:15',
            'is_lesson' => true,
        ])->assertStatus(422);

        $this->getJson('/api/lesson-hours/monday')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->putJson("/api/lesson-hours/{$hourId}", [
            'start' => '07:15',
            'end' => '08:00',
        ])->assertOk()->assertJsonPath('data.start_time', '07:15');

        // Lesson schedules: create, conflict 422, getByClassroomAndDay, update
        $scheduleId = $this->postJson('/api/lesson-schedules', [
            'classroom_id' => $classroom->id,
            'day' => DayEnum::MONDAY->value,
            'subject_id' => $ctx['subject']->id,
            'teacher_id' => $teacher->id,
            'lesson_hour_id' => $hourId,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/lesson-schedules', [
            'classroom_id' => $classroom->id,
            'day' => DayEnum::MONDAY->value,
            'subject_id' => $ctx['subject']->id,
            'teacher_id' => $teacher->id,
            'lesson_hour_id' => $hourId,
        ])->assertStatus(422);

        // Cannot delete lesson hour while used in schedule -> 422
        $this->deleteJson("/api/lesson-hours/{$hourId}")->assertStatus(422);

        $this->getJson("/api/lesson-schedules/{$classroom->id}/schedules/monday")
            ->assertOk()
            ->assertJsonCount(1, 'data.schedules');

        $this->putJson("/api/lesson-schedules/{$scheduleId}", [
            'day' => DayEnum::TUESDAY->value,
        ])->assertOk()->assertJsonPath('data.day.value', 'tuesday');

        $this->deleteJson("/api/lesson-schedules/{$scheduleId}")->assertOk();
        $this->deleteJson("/api/lesson-hours/{$hourId}")->assertOk();

        // Attendance rules: 201, duplicate 409, invalid range 422, update 404/200
        $this->postJson('/api/attendance-rules', [
            'day' => DayEnum::MONDAY->value,
            'is_holiday' => false,
            'checkin_start' => '06:00',
            'checkin_end' => '07:15',
            'checkout_start' => '15:00',
            'checkout_end' => '17:00',
        ])->assertCreated();

        $this->postJson('/api/attendance-rules', [
            'day' => DayEnum::MONDAY->value,
            'is_holiday' => false,
            'checkin_start' => '06:00',
            'checkin_end' => '07:15',
            'checkout_start' => '15:00',
            'checkout_end' => '17:00',
        ])->assertStatus(409);

        $this->putJson('/api/attendance-rules/friday', [
            'is_holiday' => true,
        ])->assertStatus(404);

        $this->getJson('/api/attendance-rules/monday')
            ->assertOk()
            ->assertJsonPath('data.day.value', 'monday');

        $this->putJson('/api/attendance-rules/monday', [
            'is_holiday' => false,
            'checkin_start' => '06:15',
            'checkin_end' => '07:30',
            'checkout_start' => '15:00',
            'checkout_end' => '17:00',
        ])->assertOk()->assertJsonPath('data.checkin_start', '06:15:00');

        // RFIDs: list, available students, store, duplicate student 422, unassign, reassign, already assigned 422
        $this->getJson('/api/rfids/students-available')->assertOk();

        $rfidId = $this->postJson('/api/rfids', [
            'rfid' => '0011223344',
            'student_id' => $student1->id,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/rfids', [
            'rfid' => '0011223355',
            'student_id' => $student1->id,
        ])->assertStatus(422);

        $this->putJson("/api/rfids/{$rfidId}", [
            'student_id' => $student2->id,
        ])->assertStatus(422);

        $this->getJson('/api/rfids')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 10);

        $this->deleteJson("/api/rfids/{$rfidId}")
            ->assertOk()
            ->assertJsonPath('data.status.value', 'inactive');

        $this->putJson("/api/rfids/{$rfidId}", [
            'student_id' => $student2->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'active')
            ->assertJsonPath('data.student.id', $student2->id);

        $this->assertDatabaseHas(Rfid::class, ['id' => $rfidId, 'student_id' => $student2->id]);
        $this->getJson('/api/rfid-tap-history')->assertOk()->assertJsonPath('meta.per_page', 10);
    }
}
