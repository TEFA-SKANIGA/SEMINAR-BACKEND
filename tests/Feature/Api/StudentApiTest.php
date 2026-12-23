<?php

namespace Tests\Feature\Api;

use App\Enums\AttendanceStatusEnum;
use App\Enums\DayEnum;
use App\Enums\PermissionStatusEnum;
use App\Enums\PermissionTypeEnum;
use App\Enums\RoleEnum;
use App\Models\Attendance;
use App\Models\AttendancePermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentApiTest extends TestCase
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

    public function test_non_student_is_forbidden_from_student_endpoints(): void
    {
        $ctx = $this->seedSchoolContext();
        $teacher = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::TEACHER);

        Sanctum::actingAs($teacher->user, ['*']);

        $this->getJson('/api/student/dashboard/attendance-summary')->assertStatus(403);
        $this->getJson('/api/student/classroom-info')->assertStatus(403);
        $this->getJson('/api/student/attendance-permissions')->assertStatus(403);
    }

    public function test_student_dashboard_classroom_history_and_schedule(): void
    {
        $ctx = $this->seedSchoolContext();
        $teacher = $this->createEmployeeWithRole($ctx['religion'], [RoleEnum::TEACHER, RoleEnum::HOMEROOM_TEACHER]);
        $classroom = $this->createClassroom($ctx, $teacher);
        $student = $this->createStudentAccount($ctx['religion'], 'Ahmad Siswa', '0082000001');
        $classmate = $this->createStudentAccount($ctx['religion'], 'Budi Teman', '0082000002');
        $cs = $this->assignStudentToClassroom($student, $classroom);
        $this->assignStudentToClassroom($classmate, $classroom);

        $hour = $this->createLessonHour(DayEnum::MONDAY, '07:00', '07:45', 1);
        $this->createLessonSchedule($classroom, $hour, $teacher, $ctx['subject'], DayEnum::MONDAY);

        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs->id,
            'student_id' => $student->id,
            'date' => now()->toDateString(),
            'checkin_time' => '06:50:00',
            'checkout_time' => '15:10:00',
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::PRESENT->value,
            'is_final' => true,
        ]);

        Sanctum::actingAs($student->user, ['*']);

        $this->getJson('/api/student/dashboard/attendance-summary')
            ->assertOk()
            ->assertJsonStructure(['data' => ['hadir', 'telat', 'izin', 'alpha']]);

        $this->getJson('/api/student/dashboard/attendance-monthly?year='.now()->year)
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->getJson('/api/student/classroom-info')
            ->assertOk()
            ->assertJsonPath('data.classroom.id', $classroom->id)
            ->assertJsonPath('data.classmates.pagination.per_page', 12)
            ->assertJsonCount(1, 'data.classmates.Students');

        $this->getJson('/api/student/attendance-history')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/student/lesson-schedule/monday')
            ->assertOk()
            ->assertJsonPath('data.day.value', 'monday')
            ->assertJsonCount(1, 'data.schedules');
    }

    public function test_student_without_active_classroom_gets_404_on_classroom_info(): void
    {
        $ctx = $this->seedSchoolContext();
        $student = $this->createStudentAccount($ctx['religion']);

        Sanctum::actingAs($student->user, ['*']);

        $this->getJson('/api/student/classroom-info')->assertStatus(404);
    }

    public function test_student_attendance_permissions_crud_and_conditional_pagination(): void
    {
        Storage::fake('public');

        $ctx = $this->seedSchoolContext();
        $teacher = $this->createEmployeeWithRole($ctx['religion'], RoleEnum::HOMEROOM_TEACHER);
        $classroom = $this->createClassroom($ctx, $teacher);
        $student = $this->createStudentAccount($ctx['religion'], 'Siti Izin', '0082000003');
        $otherStudent = $this->createStudentAccount($ctx['religion'], 'Siswa Lain', '0082000004');
        $this->assignStudentToClassroom($student, $classroom);

        $approved = AttendancePermission::create([
            'id' => (string) Str::uuid(),
            'student_id' => $student->id,
            'type' => PermissionTypeEnum::SICK->value,
            'status' => PermissionStatusEnum::APPROVED->value,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'reason' => 'Sudah disetujui oleh guru BK sebelumnya.',
        ]);

        $otherPermission = AttendancePermission::create([
            'id' => (string) Str::uuid(),
            'student_id' => $otherStudent->id,
            'type' => PermissionTypeEnum::PERMISSION->value,
            'status' => PermissionStatusEnum::PENDING->value,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'reason' => 'Izin milik siswa lain.',
        ]);

        Sanctum::actingAs($student->user, ['*']);

        // Store with proof file
        $created = $this->post('/api/student/attendance-permissions', [
            'type' => PermissionTypeEnum::SICK->value,
            'start_date' => now()->addDays(3)->toDateString(),
            'end_date' => now()->addDays(4)->toDateString(),
            'reason' => 'Sakit demam dan harus istirahat di rumah.',
            'proof' => UploadedFile::fake()->image('surat.jpg', 200, 200),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'pending')
            ->assertJsonStructure(['data' => ['id', 'proof', 'student', 'classroom', 'type', 'date', 'counselor', 'status', 'reason']]);

        $pendingId = $created->json('data.id');

        // Conditional pagination: default=15, pending=3, approved=5
        $this->getJson('/api/student/attendance-permissions')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 15);

        $this->getJson('/api/student/attendance-permissions?status=pending')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 3);

        $this->getJson('/api/student/attendance-permissions?status=approved')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 5);

        $this->getJson('/api/student/attendance-permissions/pending')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 3)
            ->assertJsonCount(1, 'data');

        // Detail own (200) vs other (404)
        $this->getJson("/api/student/attendance-permissions/{$pendingId}")->assertOk();
        $this->getJson("/api/student/attendance-permissions/{$otherPermission->id}")->assertStatus(404);

        // Delete other (404), delete approved (422), delete own pending (200)
        $this->deleteJson("/api/student/attendance-permissions/{$otherPermission->id}")->assertStatus(404);
        $this->deleteJson("/api/student/attendance-permissions/{$approved->id}")->assertStatus(422);
        $this->deleteJson("/api/student/attendance-permissions/{$pendingId}")->assertOk();
    }
}
