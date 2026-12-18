<?php

namespace Tests\Unit\Bugs;

use App\Contracts\Repositories\AttendanceRepository;
use App\Contracts\Repositories\Operator\LessonScheduleRepository;
use App\Contracts\Repositories\Operator\StudentRepository;
use App\Contracts\Repositories\UserRepository;
use App\Enums\GenderEnum;
use App\Enums\RoleEnum;
use App\Http\Requests\Operator\StoreStudentRequest;
use App\Http\Requests\Operator\UpdateStudentRequest;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\User;
use App\Services\Operator\StudentService as OperatorStudentService;
use App\Services\Student\StudentService as StudentPortalService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class StudentServiceM11BugTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    public function test_m11_operator_store_wraps_user_and_student_creation_in_db_transaction(): void
    {
        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $request = Mockery::mock(StoreStudentRequest::class);
        $request->shouldReceive('validated')->once()->andReturn([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'nisn' => '1234567890',
            'gender' => GenderEnum::MALE->value,
        ]);
        $request->shouldReceive('hasFile')->with('image')->once()->andReturn(false);

        $user = Mockery::mock(User::class)->makePartial();
        $user->id = 'user-uuid-1';
        $user->shouldReceive('assignRole')->once()->with(RoleEnum::STUDENT->value);

        $userRepository = Mockery::mock(UserRepository::class);
        $userRepository->shouldReceive('store')
            ->once()
            ->with(Mockery::on(fn (array $data) => $data['name'] === 'Budi Santoso' && $data['email'] === 'budi@example.com'))
            ->andReturn($user);

        $storedStudent = new Student(['user_id' => 'user-uuid-1', 'nisn' => '1234567890']);
        $storedStudent->id = 'student-uuid-1';

        $studentRepository = Mockery::mock(StudentRepository::class);
        $studentRepository->shouldReceive('store')
            ->once()
            ->with(Mockery::on(fn (array $data) => $data['user_id'] === 'user-uuid-1' && $data['image'] === 'default_image/student-boy.png'))
            ->andReturn($storedStudent);
        $studentRepository->shouldReceive('show')
            ->once()
            ->with('student-uuid-1')
            ->andReturn($storedStudent);

        $service = new OperatorStudentService($userRepository, $studentRepository);
        $result = $service->store($request);

        $this->assertSame($storedStudent, $result);
    }

    public function test_m11_operator_update_wraps_user_and_student_update_in_db_transaction(): void
    {
        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $existingStudent = new Student([
            'user_id' => 'user-uuid-1',
            'nisn' => '1234567890',
            'image' => 'default_image/student-boy.png',
        ]);
        $existingStudent->id = 'student-uuid-1';

        $updatedStudent = new Student([
            'user_id' => 'user-uuid-1',
            'nisn' => '1234567890',
            'image' => 'default_image/student-boy.png',
        ]);
        $updatedStudent->id = 'student-uuid-1';

        $request = Mockery::mock(UpdateStudentRequest::class);
        $request->shouldReceive('validated')->once()->andReturn([
            'name' => 'Budi Updated',
            'email' => 'budi.updated@example.com',
            'nisn' => '1234567890',
        ]);
        $request->shouldReceive('hasFile')->with('image')->once()->andReturn(false);

        $userRepository = Mockery::mock(UserRepository::class);
        $userRepository->shouldReceive('update')
            ->once()
            ->with('user-uuid-1', Mockery::on(fn (array $data) => $data['name'] === 'Budi Updated' && $data['email'] === 'budi.updated@example.com'));

        $studentRepository = Mockery::mock(StudentRepository::class);
        $studentRepository->shouldReceive('show')
            ->twice()
            ->with('student-uuid-1')
            ->andReturn($existingStudent, $updatedStudent);
        $studentRepository->shouldReceive('update')
            ->once()
            ->with('student-uuid-1', Mockery::on(fn (array $data) => $data['nisn'] === '1234567890'));

        $service = new OperatorStudentService($userRepository, $studentRepository);
        $result = $service->update('student-uuid-1', $request);

        $this->assertSame($updatedStudent, $result);
    }

    public function test_m11_operator_delete_wraps_student_and_user_deletion_in_db_transaction(): void
    {
        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $existingStudent = new Student([
            'user_id' => 'user-uuid-1',
            'image' => 'default_image/student-boy.png',
        ]);
        $existingStudent->id = 'student-uuid-1';

        $userRepository = Mockery::mock(UserRepository::class);
        $userRepository->shouldReceive('delete')
            ->once()
            ->with('user-uuid-1');

        $studentRepository = Mockery::mock(StudentRepository::class);
        $studentRepository->shouldReceive('show')
            ->once()
            ->with('student-uuid-1')
            ->andReturn($existingStudent);
        $studentRepository->shouldReceive('delete')
            ->once()
            ->with('student-uuid-1');

        $service = new OperatorStudentService($userRepository, $studentRepository);
        $result = $service->delete('student-uuid-1');

        $this->assertTrue($result);
    }

    public function test_m11_student_get_schedule_by_day_throws_400_exception_when_classroom_is_null(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00')); // Monday

        $student = new Student();
        $student->id = 'student-uuid-1';

        $user = new User();
        $user->id = 'user-uuid-1';
        $user->setRelation('student', $student);

        $studentRepository = Mockery::mock(StudentRepository::class);
        $studentRepository->shouldReceive('getStudentActiveClassroom')
            ->once()
            ->with('student-uuid-1')
            ->andReturn(null);

        $attendanceRepository = Mockery::mock(AttendanceRepository::class);
        $lessonScheduleRepository = Mockery::mock(LessonScheduleRepository::class);
        $lessonScheduleRepository->shouldNotReceive('getLessonScheduleClassroomAndDay');

        $service = new StudentPortalService($studentRepository, $attendanceRepository, $lessonScheduleRepository);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Siswa ini tidak memiliki kelas aktif');
        $this->expectExceptionCode(400);

        $service->getStudentScheduleByDay($user, Request::create('/api/student/schedule', 'GET'));
    }

    public function test_m11_student_get_schedule_by_day_lowercases_carbon_day_name_for_day_enum_fallback(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00')); // Carbon::now()->format('l') === 'Monday'

        $student = new Student();
        $student->id = 'student-uuid-1';

        $user = new User();
        $user->id = 'user-uuid-1';
        $user->setRelation('student', $student);

        $classroom = new Classroom(['name' => 'X RPL 1']);
        $classroom->id = 'classroom-uuid-1';

        $schedules = new EloquentCollection();

        $studentRepository = Mockery::mock(StudentRepository::class);
        $studentRepository->shouldReceive('getStudentActiveClassroom')
            ->once()
            ->with('student-uuid-1')
            ->andReturn($classroom);

        $attendanceRepository = Mockery::mock(AttendanceRepository::class);

        $lessonScheduleRepository = Mockery::mock(LessonScheduleRepository::class);
        $lessonScheduleRepository->shouldReceive('getLessonScheduleClassroomAndDay')
            ->once()
            ->with('classroom-uuid-1', 'monday')
            ->andReturn($schedules);

        $service = new StudentPortalService($studentRepository, $attendanceRepository, $lessonScheduleRepository);

        $result = $service->getStudentScheduleByDay($user, Request::create('/api/student/schedule', 'GET'));

        $this->assertSame($classroom, $result['classroom']);
        $this->assertSame('monday', $result['day']);
        $this->assertSame($schedules, $result['schedules']);
    }
}
