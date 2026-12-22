<?php

namespace Tests\Unit\Bugs;

use App\Contracts\Repositories\AttendanceRepository;
use App\Contracts\Repositories\Operator\ClassroomStudentsRepository;
use App\Contracts\Repositories\Operator\LessonScheduleRepository;
use App\Enums\AttendanceProofEnum;
use App\Enums\AttendanceStatusEnum;
use App\Http\Requests\Teacher\CrossCheckAttendanceRequest;
use App\Models\Attendance;
use App\Models\ClassroomStudents;
use App\Models\Employee;
use App\Models\LessonHour;
use App\Models\LessonSchedule;
use App\Models\User;
use App\Services\Teacher\TeacherService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class TeacherCrossCheckBugTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function makeTeacherUser(string $employeeId = 'emp-teacher-1'): User
    {
        $employee = new Employee;
        $employee->id = $employeeId;

        $user = new User;
        $user->id = 'user-teacher-1';
        $user->setRelation('employee', $employee);

        return $user;
    }

    private function makeSchedule(
        string $id,
        string $classroomId,
        string $subjectId,
        ?int $lessonOrder
    ): LessonSchedule {
        $schedule = new LessonSchedule([
            'classroom_id' => $classroomId,
            'subject_id' => $subjectId,
            'teacher_id' => 'emp-teacher-1',
            'day' => 'monday',
        ]);
        $schedule->id = $id;

        if ($lessonOrder !== null) {
            $lessonHour = new LessonHour(['order' => $lessonOrder]);
            $lessonHour->id = 'lh-'.$lessonOrder;
            $schedule->setRelation('lessonHour', $lessonHour);
        }

        return $schedule;
    }

    private function makeCrossCheckRequest(array $payload): CrossCheckAttendanceRequest
    {
        $request = Mockery::mock(CrossCheckAttendanceRequest::class);
        $request->shouldReceive('validated')->once()->andReturn($payload);

        return $request;
    }

    public function test_m05_submit_cross_check_filters_by_lesson_schedule_id_and_lesson_order_instead_of_overwriting_all_schedules(): void
    {
        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $schedule1 = $this->makeSchedule('sched-1', 'cls-1', 'subj-1', 1);
        $schedule2 = $this->makeSchedule('sched-2', 'cls-1', 'subj-2', 2);
        $otherClassSchedule = $this->makeSchedule('sched-3', 'cls-other', 'subj-1', 2);

        $lessonScheduleRepo = Mockery::mock(LessonScheduleRepository::class);
        $lessonScheduleRepo->shouldReceive('getByTeacherAndDayWithLessonHour')
            ->once()
            ->with('emp-teacher-1', 'monday')
            ->andReturn(new EloquentCollection([$schedule1, $schedule2, $otherClassSchedule]));

        $classroomStudent = new ClassroomStudents([
            'classroom_id' => 'cls-1',
            'student_id' => 'stu-1',
        ]);
        $classroomStudent->id = 'cs-1';

        $classroomStudentsRepo = Mockery::mock(ClassroomStudentsRepository::class);
        $classroomStudentsRepo->shouldReceive('getByStudentsAndClassroom')
            ->once()
            ->with(['stu-1'], 'cls-1')
            ->andReturn(new EloquentCollection(['stu-1' => $classroomStudent]));

        $savedAttendance = new Attendance([
            'student_id' => 'stu-1',
            'lesson_schedule_id' => 'sched-2',
            'lesson_order' => 2,
            'attendance_type' => 'cross_check',
            'status' => AttendanceStatusEnum::PRESENT->value,
        ]);

        $attendanceRepo = Mockery::mock(AttendanceRepository::class);
        $attendanceRepo->shouldReceive('getLockedLessonOrdersByStudentsAndDate')
            ->once()
            ->with(['stu-1'], '2026-12-14', [2])
            ->andReturn([]);

        $attendanceRepo->shouldReceive('updateOrCreate')
            ->once()
            ->withArgs(function (array $keys, array $values) {
                return $keys === [
                    'student_id' => 'stu-1',
                    'date' => '2026-12-14',
                    'lesson_order' => 2,
                    'attendance_type' => 'cross_check',
                ]
                    && $values['classroom_student_id'] === 'cs-1'
                    && $values['teacher_id'] === 'emp-teacher-1'
                    && $values['lesson_schedule_id'] === 'sched-2'
                    && $values['subject_id'] === 'subj-override'
                    && $values['status'] === AttendanceStatusEnum::PRESENT->value
                    && $values['proof'] === AttendanceProofEnum::CLASSROOM->value
                    && $values['is_final'] === true;
            })
            ->andReturn($savedAttendance);

        $request = $this->makeCrossCheckRequest([
            'classroom_id' => 'cls-1',
            'lesson_schedule_id' => 'sched-2',
            'subject_id' => 'subj-override',
            'date' => '2026-12-14', // Senin / monday
            'lesson_order' => 2,
            'attendances' => [
                ['student_id' => 'stu-1', 'status' => AttendanceStatusEnum::PRESENT->value],
            ],
        ]);

        $service = new TeacherService($lessonScheduleRepo, $attendanceRepo, $classroomStudentsRepo);
        $results = $service->submitCrossCheck($this->makeTeacherUser(), $request);

        $this->assertCount(1, $results);
        $this->assertSame($savedAttendance, $results[0]);
    }

    public function test_m05_submit_cross_check_uses_separate_attendance_type_key_on_lesson_order_1_to_preserve_rfid(): void
    {
        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $schedule1 = $this->makeSchedule('sched-1', 'cls-1', 'subj-1', 1);

        $lessonScheduleRepo = Mockery::mock(LessonScheduleRepository::class);
        $lessonScheduleRepo->shouldReceive('getByTeacherAndDayWithLessonHour')
            ->once()
            ->with('emp-teacher-1', 'monday')
            ->andReturn(new EloquentCollection([$schedule1]));

        $classroomStudent = new ClassroomStudents([
            'classroom_id' => 'cls-1',
            'student_id' => 'stu-1',
        ]);
        $classroomStudent->id = 'cs-1';

        $classroomStudentsRepo = Mockery::mock(ClassroomStudentsRepository::class);
        $classroomStudentsRepo->shouldReceive('getByStudentsAndClassroom')
            ->once()
            ->with(['stu-1'], 'cls-1')
            ->andReturn(new EloquentCollection(['stu-1' => $classroomStudent]));

        $attendanceRepo = Mockery::mock(AttendanceRepository::class);
        $attendanceRepo->shouldReceive('getLockedLessonOrdersByStudentsAndDate')
            ->once()
            ->with(['stu-1'], '2026-12-14', [1])
            ->andReturn([]);

        $attendanceRepo->shouldReceive('updateOrCreate')
            ->once()
            ->withArgs(function (array $keys, array $values) {
                return ($keys['attendance_type'] ?? null) === 'cross_check'
                    && $keys['student_id'] === 'stu-1'
                    && $keys['date'] === '2026-12-14'
                    && $keys['lesson_order'] === 1
                    && $values['lesson_schedule_id'] === 'sched-1'
                    && $values['subject_id'] === 'subj-1';
            })
            ->andReturn(new Attendance);

        $request = $this->makeCrossCheckRequest([
            'classroom_id' => 'cls-1',
            'lesson_schedule_id' => 'sched-1',
            'subject_id' => 'subj-1',
            'date' => '2026-12-14',
            'lesson_order' => 1,
            'attendances' => [
                ['student_id' => 'stu-1', 'status' => AttendanceStatusEnum::LATE->value],
            ],
        ]);

        $service = new TeacherService($lessonScheduleRepo, $attendanceRepo, $classroomStudentsRepo);
        $results = $service->submitCrossCheck($this->makeTeacherUser(), $request);

        $this->assertCount(1, $results);
    }

    public function test_m05_submit_cross_check_skips_locked_attendance_and_schedule_without_lesson_hour(): void
    {
        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $scheduleWithoutHour = $this->makeSchedule('sched-no-hour', 'cls-1', 'subj-1', null);
        $lockedSchedule = $this->makeSchedule('sched-locked', 'cls-1', 'subj-1', 2);

        $lessonScheduleRepo = Mockery::mock(LessonScheduleRepository::class);
        $lessonScheduleRepo->shouldReceive('getByTeacherAndDayWithLessonHour')
            ->once()
            ->with('emp-teacher-1', 'monday')
            ->andReturn(new EloquentCollection([$scheduleWithoutHour, $lockedSchedule]));

        $classroomStudent = new ClassroomStudents([
            'classroom_id' => 'cls-1',
            'student_id' => 'stu-1',
        ]);
        $classroomStudent->id = 'cs-1';

        $classroomStudentsRepo = Mockery::mock(ClassroomStudentsRepository::class);
        $classroomStudentsRepo->shouldReceive('getByStudentsAndClassroom')
            ->once()
            ->with(['stu-1'], 'cls-1')
            ->andReturn(new EloquentCollection(['stu-1' => $classroomStudent]));

        $attendanceRepo = Mockery::mock(AttendanceRepository::class);
        $attendanceRepo->shouldReceive('getLockedLessonOrdersByStudentsAndDate')
            ->once()
            ->with(['stu-1'], '2026-12-14', [2])
            ->andReturn(['stu-1|2' => true]);
        $attendanceRepo->shouldNotReceive('updateOrCreate');

        $request = $this->makeCrossCheckRequest([
            'classroom_id' => 'cls-1',
            'date' => '2026-12-14',
            'attendances' => [
                ['student_id' => 'stu-1', 'status' => AttendanceStatusEnum::PRESENT->value],
            ],
        ]);

        $service = new TeacherService($lessonScheduleRepo, $attendanceRepo, $classroomStudentsRepo);
        $results = $service->submitCrossCheck($this->makeTeacherUser(), $request);

        $this->assertSame([], $results);
    }
}
