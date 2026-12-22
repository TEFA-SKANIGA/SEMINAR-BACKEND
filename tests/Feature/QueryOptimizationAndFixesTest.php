<?php

namespace Tests\Feature;

use App\Contracts\Repositories\Operator\EmployeeRepository;
use App\Contracts\Repositories\Operator\StudentRepository;
use App\Enums\GenderEnum;
use App\Enums\RfidStatusEnum;
use App\Enums\RoleEnum;
use App\Enums\StudentStatusEnum;
use App\Http\Requests\Profile\UpdatePhotoRequest;
use App\Imports\ClassroomStudentImport;
use App\Models\Attendance;
use App\Models\AttendanceRule;
use App\Models\Classroom;
use App\Models\ClassroomStudents;
use App\Models\Employee;
use App\Models\LessonHour;
use App\Models\LessonSchedule;
use App\Models\LevelClass;
use App\Models\Major;
use App\Models\Religion;
use App\Models\Rfid;
use App\Models\Role;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\Profile\UpdatePhotoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class QueryOptimizationAndFixesTest extends TestCase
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

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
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

    public function test_rfid_bulk_upload_handles_checkin_and_checkout_for_same_student_in_one_batch(): void
    {
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);

        $studentUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa Batch',
            'slug' => 'siswa-batch',
            'email' => 'siswa.batch@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $studentUser->assignRole(RoleEnum::STUDENT->value);

        $student = Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $studentUser->id,
            'nisn' => '1234567899',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2008-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);

        $classroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 1',
            'slug' => 'x-rpl-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
        ]);

        ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
            'active_unique_guard' => $student->id,
        ]);

        Rfid::create([
            'id' => (string) Str::uuid(),
            'rfid' => '1122334455',
            'student_id' => $student->id,
            'status' => RfidStatusEnum::ACTIVE->value,
        ]);

        AttendanceRule::create([
            'id' => (string) Str::uuid(),
            'day' => 'monday',
            'checkin_start' => '06:00:00',
            'checkin_end' => '07:15:00',
            'checkout_start' => '15:00:00',
            'checkout_end' => '17:00:00',
            'is_holiday' => false,
        ]);

        $response = $this->postJson('/api/attendance/add', [
            'date' => '2026-12-14', // Monday
            'attendances' => [
                ['rfid' => '1122334455', 'type' => 'student', 'time' => '07:05:00'],
                ['rfid' => '1122334455', 'type' => 'student', 'time' => '15:10:00'],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.summary.total', 2)
            ->assertJsonPath('data.summary.saved', 2)
            ->assertJsonPath('data.details.0.result', 'upload_created')
            ->assertJsonPath('data.details.1.result', 'checkout_updated');

        $attendance = Attendance::where('student_id', $student->id)->first();
        $this->assertNotNull($attendance);
        $this->assertSame('07:05:00', $attendance->checkin_time);
        $this->assertSame('15:10:00', $attendance->checkout_time);
    }

    public function test_classroom_student_import_appends_all_duplicate_nisn_rows(): void
    {
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);

        $classroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 1',
            'slug' => 'x-rpl-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
        ]);

        $existingUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Existing Student',
            'slug' => 'existing-student',
            'email' => '1234567890@skaniga.com',
            'password' => Hash::make('1234567890'),
        ]);

        Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $existingUser->id,
            'nisn' => '1234567890',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2008-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);

        $import = new ClassroomStudentImport($classroom->id);
        $import->collection(new Collection([
            [
                'nama' => 'Dup Row 1',
                'nisn' => '1234567890',
                'agama' => 'Islam',
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Pamekasan',
                'tanggal_lahir' => '2008-01-01',
                'alamat' => 'Jl. A',
            ],
            [
                'nama' => 'Dup Row 2',
                'nisn' => '1234567890',
                'agama' => 'Islam',
                'jenis_kelamin' => 'P',
                'tempat_lahir' => 'Pamekasan',
                'tanggal_lahir' => '2008-01-02',
                'alamat' => 'Jl. B',
            ],
        ]));

        $errors = $import->getErrors();
        $this->assertCount(1, $errors);
        $this->assertSame([2, 3], $errors[0]['rows']);
        $this->assertSame(0, $import->importedCount);
    }

    public function test_update_photo_service_keeps_old_image_and_removes_new_file_when_db_fails(): void
    {
        Storage::fake('public');

        $oldPath = UploadedFile::fake()->image('old.jpg')->store('photos', 'public');
        Storage::disk('public')->assertExists($oldPath);

        $student = new Student(['image' => $oldPath]);
        $student->id = 'stu-photo-1';

        $user = new User;
        $user->id = 'user-photo-1';
        $user->setRelation('student', $student);
        $user->setRelation('employee', null);

        Auth::shouldReceive('user')->once()->andReturn($user);

        $newFile = UploadedFile::fake()->image('new.jpg');

        $request = Mockery::mock(UpdatePhotoRequest::class);
        $request->shouldReceive('file')->with('photo')->once()->andReturn($newFile);

        $studentRepo = Mockery::mock(StudentRepository::class);
        $studentRepo->shouldReceive('updateImage')
            ->once()
            ->andThrow(new RuntimeException('DB failure'));

        $employeeRepo = Mockery::mock(EmployeeRepository::class);

        $service = new UpdatePhotoService($studentRepo, $employeeRepo);

        try {
            $service->execute($request);
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertSame('DB failure', $e->getMessage());
        }

        Storage::disk('public')->assertExists($oldPath);
        $this->assertCount(1, Storage::disk('public')->files('photos'));
    }

    public function test_school_update_returns_404_when_school_record_does_not_exist(): void
    {
        $this->seedRoles();

        $operator = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Operator Uji',
            'slug' => 'operator-uji',
            'email' => 'operator.uji@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $operator->assignRole(RoleEnum::SCHOOL->value);

        Sanctum::actingAs($operator);

        $response = $this->postJson('/api/school-information/update', [
            'name' => 'SMKN 3 Pamekasan',
        ]);

        $response->assertStatus(404)
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', 'Data Sekolah tidak ditemukan');
    }

    public function test_teacher_cross_check_preview_queries_in_batch(): void
    {
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);
        $subject = Subject::create(['id' => (string) Str::uuid(), 'name' => 'Matematika']);

        $teacherUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Guru Batch',
            'slug' => 'guru-batch',
            'email' => 'guru.batch@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $teacherUser->assignRole(RoleEnum::TEACHER->value);

        $teacher = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $teacherUser->id,
            'nip' => '199001010000000099',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);

        $classroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 2',
            'slug' => 'x-rpl-2',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
        ]);

        $lessonHour = LessonHour::create([
            'id' => (string) Str::uuid(),
            'day' => 'monday',
            'name' => 'Jam ke - 1',
            'start' => '07:00',
            'end' => '07:45',
            'is_lesson' => true,
            'order' => 1,
        ]);

        LessonSchedule::create([
            'id' => (string) Str::uuid(),
            'day' => 'monday',
            'classroom_id' => $classroom->id,
            'lesson_hour_id' => $lessonHour->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
        ]);

        $createStudentInClass = function (int $i) use ($religion, $classroom): void {
            $stuUser = User::create([
                'id' => (string) Str::uuid(),
                'name' => "Siswa {$i}",
                'slug' => "siswa-{$i}",
                'email' => "siswa{$i}@skaniga.com",
                'password' => Hash::make('password123'),
            ]);
            $stuUser->assignRole(RoleEnum::STUDENT->value);

            $stu = Student::create([
                'id' => (string) Str::uuid(),
                'user_id' => $stuUser->id,
                'nisn' => '100000000'.$i,
                'religion_id' => $religion->id,
                'gender' => GenderEnum::MALE->value,
                'birth_date' => '2008-01-01',
                'birth_place' => 'Pamekasan',
                'address' => 'Jl. Raya',
                'status' => StudentStatusEnum::ACTIVE->value,
            ]);

            ClassroomStudents::create([
                'id' => (string) Str::uuid(),
                'classroom_id' => $classroom->id,
                'student_id' => $stu->id,
                'status' => StudentStatusEnum::ACTIVE->value,
                'active_unique_guard' => $stu->id,
            ]);
        };

        $createStudentInClass(1);

        Sanctum::actingAs($teacherUser);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $firstResponse = $this->getJson("/api/teacher/attendances/form?classroom_id={$classroom->id}&date=2026-12-14&lesson_order=1");
        $queryCountWithOneStudent = count(DB::getQueryLog());
        DB::disableQueryLog();

        $firstResponse->assertOk()->assertJsonCount(1, 'data.students');

        for ($i = 2; $i <= 5; $i++) {
            $createStudentInClass($i);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->getJson("/api/teacher/attendances/form?classroom_id={$classroom->id}&date=2026-12-14&lesson_order=1");
        $queryCountWithFiveStudents = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonCount(5, 'data.students');

        $this->assertLessThanOrEqual($queryCountWithOneStudent, $queryCountWithFiveStudents);
    }
}
