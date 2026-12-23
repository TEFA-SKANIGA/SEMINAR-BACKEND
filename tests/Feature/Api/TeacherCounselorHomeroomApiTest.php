<?php

namespace Tests\Feature\Api;

use App\Enums\AttendanceStatusEnum;
use App\Enums\DayEnum;
use App\Enums\PermissionStatusEnum;
use App\Enums\PermissionTypeEnum;
use App\Enums\RoleEnum;
use App\Models\Attendance;
use App\Models\AttendancePermission;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherCounselorHomeroomApiTest extends TestCase
{
    use InteractsWithSchoolApi, RefreshDatabase;

    protected function setUpTraits()
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        return parent::setUpTraits();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_teacher_endpoints_and_cross_check_flow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-12 07:30:00')); // Monday

        $ctx = $this->seedSchoolContext();
        $teacher = $this->createEmployeeWithRole($ctx['religion'], [RoleEnum::TEACHER, RoleEnum::HOMEROOM_TEACHER]);
        $classroom = $this->createClassroom($ctx, $teacher);
        $student = $this->createStudentAccount($ctx['religion'], 'Siswa Cross', '0083000001');
        $this->assignStudentToClassroom($student, $classroom);

        $hour = $this->createLessonHour(DayEnum::MONDAY, '07:00', '07:45', 1);
        $schedule = $this->createLessonSchedule($classroom, $hour, $teacher, $ctx['subject'], DayEnum::MONDAY);

        // RBAC check
        Sanctum::actingAs($student->user, ['*']);
        $this->getJson('/api/teacher/dashboard/schedule-today')->assertStatus(403);

        Sanctum::actingAs($teacher->user, ['*']);

        $this->getJson('/api/teacher/dashboard/schedule-today')
            ->assertOk()
            ->assertJsonPath('data.0.lesson_hour.id', $hour->id)
            ->assertJsonPath('data.0.classroom.id', $classroom->id);

        $this->getJson('/api/teacher/dashboard/classrooms-today')
            ->assertOk()
            ->assertJsonPath('data.0.homeroom_teacher.id', $teacher->id);

        $this->getJson('/api/teacher/schedules/monday')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/teacher/schedules/sunday')->assertStatus(400);

        $this->getJson('/api/teacher/schedules/classrooms/monday')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/teacher/schedules/classrooms/sunday')->assertStatus(400);

        // Missing schedule -> 404
        $this->getJson("/api/teacher/attendances/form?classroom_id={$classroom->id}&date=2026-01-12&lesson_order=99")
            ->assertStatus(404);

        $this->getJson("/api/teacher/attendances/form?classroom_id={$classroom->id}&date=2026-01-12&lesson_order=1")
            ->assertOk()
            ->assertJsonPath('data.classroom.id', $classroom->id)
            ->assertJsonPath('data.lesson_schedule.id', $schedule->id)
            ->assertJsonPath('data.pagination.per_page', 20)
            ->assertJsonCount(1, 'data.students');

        $this->postJson('/api/teacher/attendances/submit', [
            'classroom_id' => $classroom->id,
            'lesson_schedule_id' => $schedule->id,
            'subject_id' => $ctx['subject']->id,
            'date' => '2026-01-12',
            'lesson_order' => 1,
            'attendances' => [
                ['student_id' => $student->id, 'status' => AttendanceStatusEnum::PRESENT->value],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.0.status', 'hadir');
    }

    public function test_counselor_endpoints_and_permission_verification(): void
    {
        $ctx = $this->seedSchoolContext();
        $counselor = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::COUNSELOR);
        $teacher = $this->createEmployeeWithRole($ctx['religion'], [RoleEnum::TEACHER, RoleEnum::HOMEROOM_TEACHER]);
        $classroom = $this->createClassroom($ctx, $teacher);
        $student = $this->createStudentAccount($ctx['religion'], 'Siswa BK', '0083000002');
        $cs = $this->assignStudentToClassroom($student, $classroom);

        $hour = $this->createLessonHour(DayEnum::MONDAY, '07:00', '07:45', 1);
        $this->createLessonSchedule($classroom, $hour, $teacher, $ctx['subject'], DayEnum::MONDAY);

        // Seed 3 alpha days so high-alpha list includes student
        for ($d = 1; $d <= 3; $d++) {
            Attendance::create([
                'id' => (string) Str::uuid(),
                'classroom_student_id' => $cs->id,
                'student_id' => $student->id,
                'date' => now()->subDays($d)->toDateString(),
                'attendance_type' => 'rfid',
                'status' => AttendanceStatusEnum::ALPHA->value,
                'is_final' => true,
            ]);
        }

        $pendingApprove = AttendancePermission::create([
            'id' => (string) Str::uuid(),
            'student_id' => $student->id,
            'type' => PermissionTypeEnum::SICK->value,
            'status' => PermissionStatusEnum::PENDING->value,
            'start_date' => '2026-01-12',
            'end_date' => '2026-01-12',
            'reason' => 'Demam tinggi perlu istirahat.',
        ]);

        $pendingReject = AttendancePermission::create([
            'id' => (string) Str::uuid(),
            'student_id' => $student->id,
            'type' => PermissionTypeEnum::PERMISSION->value,
            'status' => PermissionStatusEnum::PENDING->value,
            'start_date' => '2026-01-13',
            'end_date' => '2026-01-13',
            'reason' => 'Alasan kurang lengkap untuk izin.',
        ]);

        // RBAC check
        Sanctum::actingAs($student->user, ['*']);
        $this->getJson('/api/counselor/dashboard/attendance-counts')->assertStatus(403);

        Sanctum::actingAs($counselor->user, ['*']);

        $this->getJson('/api/counselor/dashboard/attendance-counts')->assertOk();
        $this->getJson('/api/counselor/dashboard/high-alpha-students?limit=5')
            ->assertOk()
            ->assertJsonFragment(['id' => $student->id]);

        $this->getJson('/api/counselor/attendance/monitoring-global')
            ->assertOk()
            ->assertJsonStructure(['data' => ['students', 'pagination']]);
        $this->getJson('/api/counselor/attendance/statistic-global')->assertOk();
        $this->getJson('/api/counselor/attendance/statistic-monthly?year='.now()->year)->assertOk();

        $this->getJson('/api/counselor/attendance-permissions')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 10);
        $this->getJson('/api/counselor/attendance-permissions/pending')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 5);
        $this->getJson("/api/counselor/attendance-permissions/{$pendingApprove->id}")->assertOk();

        $this->postJson("/api/counselor/attendance-permissions/{$pendingApprove->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status.value', 'approved');
        $this->postJson("/api/counselor/attendance-permissions/{$pendingApprove->id}/approve")
            ->assertStatus(422);

        $this->postJson("/api/counselor/attendance-permissions/{$pendingReject->id}/reject")
            ->assertOk()
            ->assertJsonPath('data.status.value', 'rejected');
        $this->postJson("/api/counselor/attendance-permissions/{$pendingReject->id}/reject")
            ->assertStatus(422);
    }

    public function test_homeroom_teacher_endpoints_and_unassigned_404(): void
    {
        $ctx = $this->seedSchoolContext();
        $homeroom = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::HOMEROOM_TEACHER);
        $unassignedHomeroom = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::HOMEROOM_TEACHER);
        $classroom = $this->createClassroom($ctx, $homeroom, 'X RPL 1');
        $student = $this->createStudentAccount($ctx['religion'], 'Siswa Wali', '0083000003');
        $cs = $this->assignStudentToClassroom($student, $classroom);

        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs->id,
            'student_id' => $student->id,
            'date' => now()->toDateString(),
            'checkin_time' => '06:50:00',
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::PRESENT->value,
            'is_final' => true,
        ]);

        // RBAC check
        Sanctum::actingAs($student->user, ['*']);
        $this->getJson('/api/homeroom-teacher/summary-class/header')->assertStatus(403);

        // Unassigned homeroom teacher -> 404
        Sanctum::actingAs($unassignedHomeroom->user, ['*']);
        $this->getJson('/api/homeroom-teacher/dashboard/attendance-counts')->assertStatus(404);
        $this->getJson('/api/homeroom-teacher/dashboard/rfid-logs')->assertStatus(404);
        $this->getJson('/api/homeroom-teacher/summary-class/header')->assertStatus(404);

        // Assigned homeroom teacher -> 200
        Sanctum::actingAs($homeroom->user, ['*']);
        $this->getJson('/api/homeroom-teacher/dashboard/attendance-counts')
            ->assertOk()
            ->assertJsonPath('data.classroom', 'X RPL 1');
        $this->getJson('/api/homeroom-teacher/dashboard/rfid-logs')->assertOk();
        $this->getJson('/api/homeroom-teacher/summary-class/header')
            ->assertOk()
            ->assertJsonPath('data.classroom.id', $classroom->id);
        $this->getJson('/api/homeroom-teacher/summary-class/students?per_page=10')
            ->assertOk()
            ->assertJsonPath('data.pagination.per_page', 10)
            ->assertJsonCount(1, 'data.students');

        $this->get('/api/homeroom-teacher/summary-class/recap?date='.now()->toDateString())
            ->assertOk();

        $this->getJson('/api/homeroom-teacher/summary-class/recap?date='.now()->addDay()->toDateString())
            ->assertStatus(422);
    }
}
