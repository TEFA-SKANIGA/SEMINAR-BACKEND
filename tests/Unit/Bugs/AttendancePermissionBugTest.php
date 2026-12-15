<?php

namespace Tests\Unit\Bugs;

use App\Contracts\Repositories\AttendancePermissionRepository;
use App\Contracts\Repositories\AttendanceRepository;
use App\Contracts\Repositories\Operator\ClassroomStudentsRepository;
use App\Contracts\Repositories\Operator\LessonScheduleRepository;
use App\Enums\AttendanceStatusEnum;
use App\Enums\PermissionStatusEnum;
use App\Enums\PermissionTypeEnum;
use App\Models\Attendance;
use App\Models\AttendancePermission;
use App\Models\ClassroomStudents;
use App\Models\Employee;
use App\Models\LessonHour;
use App\Models\LessonSchedule;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendancePermissionService;
use App\Services\Counselor\CounselorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class AttendancePermissionBugTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function makeCounselorUser(string $employeeId = 'emp-1'): User
    {
        $employee = new Employee();
        $employee->id = $employeeId;

        $user = new User();
        $user->id = 'user-counselor-1';
        $user->setRelation('employee', $employee);

        return $user;
    }

    private function makeStudentUser(string $studentId = 'stu-1'): User
    {
        $student = new Student();
        $student->id = $studentId;

        $user = new User();
        $user->id = 'user-student-1';
        $user->setRelation('student', $student);

        return $user;
    }

    private function makePermission(
        PermissionStatusEnum $status = PermissionStatusEnum::PENDING,
        string $studentId = 'stu-1',
        PermissionTypeEnum $type = PermissionTypeEnum::SICK
    ): AttendancePermission {
        $permission = new AttendancePermission([
            'type' => $type,
            'status' => $status,
            'start_date' => '2026-01-15',
            'end_date' => '2026-01-16',
            'reason' => 'Sakit demam',
            'student_id' => $studentId,
        ]);
        $permission->id = 'perm-1';

        return $permission;
    }

    public function test_b03_approve_pending_permission_verifies_and_locks_attendance(): void
    {
        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $pending = $this->makePermission(PermissionStatusEnum::PENDING, 'stu-1', PermissionTypeEnum::SICK);
        $approved = $this->makePermission(PermissionStatusEnum::APPROVED, 'stu-1', PermissionTypeEnum::SICK);
        $approved->counselor_id = 'emp-1';

        $repository = Mockery::mock(AttendancePermissionRepository::class);
        $repository->shouldReceive('findForUpdate')
            ->once()
            ->with('perm-1')
            ->andReturn($pending);
        $repository->shouldReceive('markAsVerified')
            ->once()
            ->with($pending, PermissionStatusEnum::APPROVED, 'emp-1')
            ->andReturn($approved);

        $counselorService = Mockery::mock(CounselorService::class);
        $counselorService->shouldReceive('verifyPermission')
            ->once()
            ->withArgs(function (
                string $permissionId,
                string $status,
                string $studentId,
                string $startDate,
                string $endDate,
                string $permissionType
            ) {
                return $permissionId === 'perm-1'
                    && $status === PermissionStatusEnum::APPROVED->value
                    && $studentId === 'stu-1'
                    && str_starts_with($startDate, '2026-01-15')
                    && str_starts_with($endDate, '2026-01-16')
                    && $permissionType === PermissionTypeEnum::SICK->value;
            });

        $service = new AttendancePermissionService($repository, $counselorService);
        $result = $service->approve('perm-1', $this->makeCounselorUser('emp-1'));

        $this->assertSame(PermissionStatusEnum::APPROVED, $result->status);
        $this->assertSame('emp-1', $result->counselor_id);
    }

    public function test_b03_approve_blocks_non_pending_permission(): void
    {
        DB::shouldReceive('transaction')
            ->twice()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $alreadyApproved = $this->makePermission(PermissionStatusEnum::APPROVED);
        $alreadyRejected = $this->makePermission(PermissionStatusEnum::REJECTED);

        $repository = Mockery::mock(AttendancePermissionRepository::class);
        $repository->shouldReceive('findForUpdate')->once()->with('perm-approved')->andReturn($alreadyApproved);
        $repository->shouldReceive('findForUpdate')->once()->with('perm-rejected')->andReturn($alreadyRejected);
        $repository->shouldNotReceive('markAsVerified');

        $counselorService = Mockery::mock(CounselorService::class);
        $counselorService->shouldNotReceive('verifyPermission');

        $service = new AttendancePermissionService($repository, $counselorService);
        $user = $this->makeCounselorUser('emp-1');

        try {
            $service->approve('perm-approved', $user);
            $this->fail('Seharusnya melempar ValidationException untuk izin yang sudah approved.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('student', $e->errors());
        }

        $this->expectException(ValidationException::class);
        $service->approve('perm-rejected', $user);
    }

    public function test_b03_reject_pending_permission_and_block_non_pending(): void
    {
        DB::shouldReceive('transaction')
            ->twice()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $pending = $this->makePermission(PermissionStatusEnum::PENDING);
        $rejected = $this->makePermission(PermissionStatusEnum::REJECTED);
        $alreadyApproved = $this->makePermission(PermissionStatusEnum::APPROVED);

        $repository = Mockery::mock(AttendancePermissionRepository::class);
        $repository->shouldReceive('findForUpdate')->once()->with('perm-1')->andReturn($pending);
        $repository->shouldReceive('markAsVerified')
            ->once()
            ->with($pending, PermissionStatusEnum::REJECTED, 'emp-1')
            ->andReturn($rejected);
        $repository->shouldReceive('findForUpdate')->once()->with('perm-approved')->andReturn($alreadyApproved);

        $counselorService = Mockery::mock(CounselorService::class);
        $service = new AttendancePermissionService($repository, $counselorService);
        $user = $this->makeCounselorUser('emp-1');

        $result = $service->reject('perm-1', $user);
        $this->assertSame(PermissionStatusEnum::REJECTED, $result->status);

        $this->expectException(ValidationException::class);
        $service->reject('perm-approved', $user);
    }

    public function test_b03_counselor_service_verify_permission_locks_attendance_for_date_range(): void
    {
        $classroomStudent = new ClassroomStudents([
            'classroom_id' => 'cls-1',
            'student_id' => 'stu-1',
        ]);
        $classroomStudent->id = 'cs-1';

        $lessonHour1 = new LessonHour(['order' => 1]);
        $schedule1 = new LessonSchedule(['subject_id' => 'sub-1', 'teacher_id' => 'tch-1']);
        $schedule1->id = 'sch-1';
        $schedule1->setRelation('lessonHour', $lessonHour1);

        $lessonHour2 = new LessonHour(['order' => 2]);
        $schedule2 = new LessonSchedule(['subject_id' => 'sub-2', 'teacher_id' => 'tch-2']);
        $schedule2->id = 'sch-2';
        $schedule2->setRelation('lessonHour', $lessonHour2);

        $classroomStudentsRepo = Mockery::mock(ClassroomStudentsRepository::class);
        $classroomStudentsRepo->shouldReceive('getActiveStudentClassroom')
            ->once()
            ->with('stu-1')
            ->andReturn($classroomStudent);

        $lessonScheduleRepo = Mockery::mock(LessonScheduleRepository::class);
        // 2026-01-15 is Thursday, 2026-01-16 is Friday
        $lessonScheduleRepo->shouldReceive('getLessonScheduleClassroomAndDay')
            ->once()
            ->with('cls-1', 'thursday')
            ->andReturn(new EloquentCollection([$schedule1]));
        $lessonScheduleRepo->shouldReceive('getLessonScheduleClassroomAndDay')
            ->once()
            ->with('cls-1', 'friday')
            ->andReturn(new EloquentCollection([$schedule2]));

        $attendanceRepo = Mockery::mock(AttendanceRepository::class);
        $attendanceRepo->shouldReceive('lockAttendance')
            ->once()
            ->with(
                'stu-1',
                '2026-01-15',
                1,
                AttendanceStatusEnum::SICK->value,
                'perm-1',
                'sch-1',
                'sub-1',
                'tch-1',
                'cs-1'
            )
            ->andReturn(new Attendance());
        $attendanceRepo->shouldReceive('lockAttendance')
            ->once()
            ->with(
                'stu-1',
                '2026-01-16',
                2,
                AttendanceStatusEnum::SICK->value,
                'perm-1',
                'sch-2',
                'sub-2',
                'tch-2',
                'cs-1'
            )
            ->andReturn(new Attendance());

        $service = new CounselorService($attendanceRepo, $lessonScheduleRepo, $classroomStudentsRepo);
        $service->verifyPermission(
            'perm-1',
            PermissionStatusEnum::APPROVED->value,
            'stu-1',
            '2026-01-15',
            '2026-01-16',
            PermissionTypeEnum::SICK->value
        );

        $this->assertTrue(true);
    }

    public function test_b03_counselor_service_verify_permission_throws_when_student_has_no_active_classroom(): void
    {
        $classroomStudentsRepo = Mockery::mock(ClassroomStudentsRepository::class);
        $classroomStudentsRepo->shouldReceive('getActiveStudentClassroom')
            ->once()
            ->with('stu-1')
            ->andReturn(null);

        $lessonScheduleRepo = Mockery::mock(LessonScheduleRepository::class);
        $attendanceRepo = Mockery::mock(AttendanceRepository::class);
        $attendanceRepo->shouldNotReceive('lockAttendance');

        $service = new CounselorService($attendanceRepo, $lessonScheduleRepo, $classroomStudentsRepo);

        $this->expectException(ValidationException::class);
        $service->verifyPermission(
            'perm-1',
            PermissionStatusEnum::APPROVED->value,
            'stu-1',
            '2026-01-15',
            '2026-01-15',
            PermissionTypeEnum::PERMISSION->value
        );
    }

    public function test_b03_repository_find_for_update_locks_row_and_mark_as_verified_updates_fields(): void
    {
        $lockedPermission = Mockery::mock(AttendancePermission::class)->makePartial();
        $freshPermission = $this->makePermission(PermissionStatusEnum::APPROVED);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('lockForUpdate')->once()->andReturnSelf();
        $builder->shouldReceive('findOrFail')->once()->with('perm-1')->andReturn($lockedPermission);

        $model = Mockery::mock(AttendancePermission::class);
        $model->shouldReceive('newQuery')->once()->andReturn($builder);

        $lockedPermission->shouldReceive('update')
            ->once()
            ->withArgs(function (array $data) {
                return $data['status'] === PermissionStatusEnum::APPROVED
                    && $data['counselor_id'] === 'emp-1'
                    && $data['verified_at'] !== null;
            })
            ->andReturn(true);
        $lockedPermission->shouldReceive('fresh')->once()->andReturn($freshPermission);

        $repository = new AttendancePermissionRepository($model);
        $found = $repository->findForUpdate('perm-1');
        $this->assertSame($lockedPermission, $found);

        $verified = $repository->markAsVerified($lockedPermission, PermissionStatusEnum::APPROVED, 'emp-1');
        $this->assertSame($freshPermission, $verified);
    }

    public function test_b04_attendance_permission_casts_status_to_enum_and_pending_can_be_deleted(): void
    {
        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $permission = Mockery::mock(AttendancePermission::class)->makePartial();
        $permission->forceFill([
            'id' => 'perm-1',
            'student_id' => 'stu-1',
            'status' => PermissionStatusEnum::PENDING,
        ]);

        // Pastikan cast status adalah enum, bukan string (akar bug B-04)
        $this->assertSame(PermissionStatusEnum::PENDING, $permission->status);
        $this->assertNotSame(PermissionStatusEnum::PENDING->value, $permission->status);

        $permission->shouldReceive('delete')->once()->andReturn(true);

        $repository = Mockery::mock(AttendancePermissionRepository::class);
        $repository->shouldReceive('findForUpdate')
            ->once()
            ->with('perm-1')
            ->andReturn($permission);

        $counselorService = Mockery::mock(CounselorService::class);
        $service = new AttendancePermissionService($repository, $counselorService);

        $deleted = $service->delete('perm-1', $this->makeStudentUser('stu-1'));
        $this->assertTrue($deleted);
    }

    public function test_b04_delete_blocks_processed_permissions_and_non_owner(): void
    {
        DB::shouldReceive('transaction')
            ->times(3)
            ->andReturnUsing(fn (callable $callback) => $callback());

        $approved = Mockery::mock(AttendancePermission::class)->makePartial();
        $approved->forceFill(['id' => 'perm-app', 'student_id' => 'stu-1', 'status' => PermissionStatusEnum::APPROVED]);
        $approved->shouldNotReceive('delete');

        $rejected = Mockery::mock(AttendancePermission::class)->makePartial();
        $rejected->forceFill(['id' => 'perm-rej', 'student_id' => 'stu-1', 'status' => PermissionStatusEnum::REJECTED]);
        $rejected->shouldNotReceive('delete');

        $otherStudent = Mockery::mock(AttendancePermission::class)->makePartial();
        $otherStudent->forceFill(['id' => 'perm-other', 'student_id' => 'stu-2', 'status' => PermissionStatusEnum::PENDING]);
        $otherStudent->shouldNotReceive('delete');

        $repository = Mockery::mock(AttendancePermissionRepository::class);
        $repository->shouldReceive('findForUpdate')->once()->with('perm-app')->andReturn($approved);
        $repository->shouldReceive('findForUpdate')->once()->with('perm-rej')->andReturn($rejected);
        $repository->shouldReceive('findForUpdate')->once()->with('perm-other')->andReturn($otherStudent);

        $counselorService = Mockery::mock(CounselorService::class);
        $service = new AttendancePermissionService($repository, $counselorService);
        $studentUser = $this->makeStudentUser('stu-1');

        try {
            $service->delete('perm-app', $studentUser);
            $this->fail('Izin berstatus approved tidak boleh bisa dihapus.');
        } catch (ValidationException $e) {
            $this->assertSame(['Izin yang sudah diproses tidak dapat dihapus'], $e->errors()['student']);
        }

        try {
            $service->delete('perm-rej', $studentUser);
            $this->fail('Izin berstatus rejected tidak boleh bisa dihapus.');
        } catch (ValidationException $e) {
            $this->assertSame(['Izin yang sudah diproses tidak dapat dihapus'], $e->errors()['student']);
        }

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Data izin tidak ditemukan');
        $service->delete('perm-other', $studentUser);
    }
}
