<?php

namespace Tests\Feature;

use App\Contracts\Repositories\AttendancePermissionRepository;
use App\Contracts\Repositories\AttendanceRepository;
use App\Enums\AttendanceProofEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\AttendanceTypeEnum;
use App\Enums\GenderEnum;
use App\Enums\PermissionStatusEnum;
use App\Enums\PermissionTypeEnum;
use App\Enums\RoleEnum;
use App\Enums\StudentStatusEnum;
use App\Models\Attendance;
use App\Models\AttendancePermission;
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
use App\Services\Operator\ClassroomService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaAndModelConsistencyTest extends TestCase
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

    private function seedRoles(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(
                ['name' => $role->value],
                ['id' => (string) Str::uuid(), 'guard_name' => 'web']
            );
        }
    }

    public function test_school_uses_uuid_and_major_code_and_casts_work(): void
    {
        $school = School::create([
            'name' => 'SMK Negeri 3 Pamekasan',
            'principal_name' => 'Kepala Sekolah',
            'npsn' => '20527275',
        ]);
        $this->assertTrue(Str::isUuid($school->id), 'School primary key harus UUID 36 karakter.');

        $major = Major::create([
            'name' => 'Rekayasa Perangkat Lunak',
            'code' => 'RPL',
        ]);
        $this->assertSame('RPL', $major->fresh()->code);

        $lessonHour = LessonHour::create([
            'day' => 'monday',
            'name' => 'Jam ke - 1',
            'start' => '07:00',
            'end' => '07:45',
            'is_lesson' => true,
            'order' => '2',
        ]);
        $this->assertIsInt($lessonHour->fresh()->order);
        $this->assertSame(2, $lessonHour->fresh()->order);

        $this->assertSame(['rfid', 'cross_check'], AttendanceTypeEnum::values());
    }

    public function test_employee_religion_and_level_class_relationships_query_correct_foreign_keys(): void
    {
        $this->seedRoles();

        $religion = Religion::create(['name' => 'Islam']);
        $major = Major::create(['name' => 'Rekayasa Perangkat Lunak', 'code' => 'RPL']);
        $level = LevelClass::create(['name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['name' => '2026/2027', 'active' => true]);
        $subject = Subject::create(['name' => 'Basis Data']);

        $teacherUser = User::create([
            'name' => 'Guru Uji',
            'slug' => 'guru-uji',
            'email' => 'guru.struct@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $teacherUser->assignRole(RoleEnum::TEACHER->value);
        $teacherUser->assignRole(RoleEnum::HOMEROOM_TEACHER->value);

        $employee = Employee::create([
            'user_id' => $teacherUser->id,
            'nip' => '199001010000000901',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);

        $classroom = Classroom::create([
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $employee->id,
        ]);

        $lessonHour1 = LessonHour::create([
            'day' => 'monday',
            'name' => 'Jam ke - 1',
            'start' => '07:00',
            'end' => '07:45',
            'is_lesson' => true,
            'order' => 1,
        ]);
        $lessonHour2 = LessonHour::create([
            'day' => 'tuesday',
            'name' => 'Jam ke - 1',
            'start' => '07:00',
            'end' => '07:45',
            'is_lesson' => true,
            'order' => 1,
        ]);

        LessonSchedule::create([
            'day' => 'monday',
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'teacher_id' => $employee->id,
            'lesson_hour_id' => $lessonHour1->id,
        ]);
        LessonSchedule::create([
            'day' => 'tuesday',
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'teacher_id' => $employee->id,
            'lesson_hour_id' => $lessonHour2->id,
        ]);

        $studentUser = User::create([
            'name' => 'Siswa Uji',
            'slug' => 'siswa-uji',
            'email' => 'siswa.struct@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'nisn' => '0011229901',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::FEMALE->value,
            'birth_date' => '2009-02-02',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
            'point' => '15',
        ]);

        $this->assertIsInt($student->fresh()->point);
        $this->assertSame(15, $student->fresh()->point);
        $this->assertCount(1, $employee->subjects);
        $this->assertSame('Basis Data', $employee->subjects->first()->name);
        $this->assertCount(1, $employee->classrooms);
        $this->assertSame($classroom->id, $employee->classrooms->first()->id);
        $this->assertCount(1, $religion->students);
        $this->assertSame($student->id, $religion->students->first()->id);
        $this->assertCount(1, $level->classrooms);
        $this->assertSame($classroom->id, $level->classrooms->first()->id);
    }

    public function test_soft_deleting_active_classroom_student_clears_active_unique_guard(): void
    {
        $religion = Religion::create(['name' => 'Islam']);
        $major = Major::create(['name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['name' => '2026/2027', 'active' => true]);

        $classroomA = Classroom::create([
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
        ]);
        $classroomB = Classroom::create([
            'name' => 'X RPL 2',
            'slug' => 'X-RPL-2',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
        ]);

        $user = User::create([
            'name' => 'Siswa SoftDelete',
            'slug' => 'siswa-sd',
            'email' => 'siswa.sd@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $student = Student::create([
            'user_id' => $user->id,
            'nisn' => '0011229902',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2009-03-03',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
        ]);

        $membership = ClassroomStudents::create([
            'classroom_id' => $classroomA->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
            'active_unique_guard' => $student->id,
        ]);

        $membership->delete();

        $trashed = ClassroomStudents::withTrashed()->findOrFail($membership->id);
        $this->assertSame(StudentStatusEnum::INACTIVE, $trashed->status);
        $this->assertNull($trashed->active_unique_guard);
        $this->assertNotNull($trashed->deleted_at);

        $newMembership = ClassroomStudents::create([
            'classroom_id' => $classroomB->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
            'active_unique_guard' => $student->id,
        ]);
        $this->assertSame($student->id, $newMembership->active_unique_guard);
    }

    public function test_classroom_service_store_restores_soft_deleted_classroom(): void
    {
        $religion = Religion::create(['name' => 'Islam']);
        $major = Major::create(['name' => 'Rekayasa Perangkat Lunak', 'code' => 'RPL']);
        $level = LevelClass::create(['name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['name' => '2026/2027', 'active' => true]);

        $user = User::create([
            'name' => 'Wali Kelas',
            'slug' => 'wali-restore',
            'email' => 'wali.restore@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $employee = Employee::create([
            'user_id' => $user->id,
            'nip' => '199001010000000902',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);

        $oldClassroom = Classroom::create([
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => null,
        ]);
        $oldClassroom->delete();

        /** @var ClassroomService $service */
        $service = app(ClassroomService::class);
        $restored = $service->store([
            'name' => '1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $employee->id,
        ]);

        $this->assertSame($oldClassroom->id, $restored->id);
        $this->assertNull($restored->deleted_at);
        $this->assertSame($employee->id, $restored->homeroom_teacher_id);
        $this->assertSame('X RPL 1', $restored->name);
    }

    public function test_religion_fk_uses_restrict_and_sessions_accepts_uuid_and_indexes_exist(): void
    {
        $religion = Religion::create(['name' => 'Islam']);
        $user = User::create([
            'name' => 'Siswa FK',
            'slug' => 'siswa-fk',
            'email' => 'siswa.fk@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        Student::create([
            'user_id' => $user->id,
            'nisn' => '0011229903',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2009-04-04',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. FK',
        ]);

        DB::statement('PRAGMA foreign_keys = ON');
        $blocked = false;
        try {
            DB::table('religions')->where('id', $religion->id)->delete();
        } catch (QueryException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Menghapus master agama yang masih direferensikan siswa harus diblokir oleh restrict FK.');

        $sessionId = (string) Str::uuid();
        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);
        $this->assertDatabaseHas('sessions', [
            'id' => $sessionId,
            'user_id' => $user->id,
        ]);

        $this->assertTrue(Schema::hasIndex('attendances', 'attendances_date_type_final_status_idx'));
        $this->assertTrue(Schema::hasIndex('attendances', 'attendances_student_type_date_idx'));
        $this->assertTrue(Schema::hasIndex('attendances', 'attendances_schedule_date_order_type_idx'));
        $this->assertTrue(Schema::hasIndex('classroom_students', 'classroom_students_classroom_status_idx'));
        $this->assertTrue(Schema::hasIndex('classroom_students', 'classroom_students_student_status_idx'));
        $this->assertTrue(Schema::hasIndex('lesson_schedules', 'lesson_schedules_classroom_day_hour_idx'));
        $this->assertTrue(Schema::hasIndex('lesson_schedules', 'lesson_schedules_teacher_day_hour_idx'));
        $this->assertTrue(Schema::hasIndex('attendance_rules', 'attendance_rules_day_idx'));
        $this->assertTrue(Schema::hasIndex('classrooms', 'classrooms_year_homeroom_idx'));
    }

    public function test_soft_deleted_attendances_excluded_from_raw_queries_and_permission_date_range_works(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 08:00:00', 'Asia/Jakarta'));

        $religion = Religion::create(['name' => 'Islam']);
        $user = User::create([
            'name' => 'Siswa Repo Audit',
            'slug' => 'siswa-repo-audit',
            'email' => 'siswa.repo@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $student = Student::create([
            'user_id' => $user->id,
            'nisn' => '0011229904',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2009-05-05',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Audit',
        ]);

        $activeAttendance = Attendance::create([
            'student_id' => $student->id,
            'date' => '2026-12-22',
            'checkin_time' => '06:50:00',
            'lesson_order' => 1,
            'attendance_type' => AttendanceTypeEnum::RFID->value,
            'status' => AttendanceStatusEnum::PRESENT->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);

        $deletedAttendance = Attendance::create([
            'student_id' => $student->id,
            'date' => '2026-12-22',
            'checkin_time' => '07:10:00',
            'lesson_order' => 2,
            'attendance_type' => AttendanceTypeEnum::RFID->value,
            'status' => AttendanceStatusEnum::LATE->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);
        $deletedAttendance->delete();

        /** @var AttendanceRepository $attendanceRepo */
        $attendanceRepo = app(AttendanceRepository::class);

        $summary = $attendanceRepo->getTodayAttendanceSummary();
        $this->assertSame(1, (int) $summary->present);
        $this->assertSame(0, (int) $summary->late);
        $this->assertCount(1, $attendanceRepo->getRecentRfidActivities());
        $this->assertSame(1, $attendanceRepo->getPaginatedRfidHistory()->total());
        $this->assertSame(1, (int) $attendanceRepo->getMonthlyAttendanceChart(2026)->first()->total_present);
        $this->assertCount(1, Attendance::today()->get());
        $this->assertCount(1, Attendance::byDate('2026-12-22')->get());

        $activePermission = AttendancePermission::create([
            'student_id' => $student->id,
            'type' => PermissionTypeEnum::SICK->value,
            'status' => PermissionStatusEnum::PENDING->value,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'reason' => 'Demam',
        ]);
        AttendancePermission::create([
            'student_id' => $student->id,
            'type' => PermissionTypeEnum::PERMISSION->value,
            'status' => PermissionStatusEnum::PENDING->value,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'reason' => 'Acara keluarga',
        ]);

        /** @var AttendancePermissionRepository $permissionRepo */
        $permissionRepo = app(AttendancePermissionRepository::class);
        $filtered = $permissionRepo->getWithConditionalPagination(
            $student->id,
            new Request(['start_date' => '2026-12-09', 'end_date' => '2026-12-13'])
        );
        $this->assertSame(1, $filtered->total());
        $this->assertSame($activePermission->id, $filtered->items()[0]->id);

        $byStatus = $permissionRepo->getByStatus(
            $student->id,
            PermissionStatusEnum::PENDING->value,
            new Request(['start_date' => '2026-12-19', 'end_date' => '2026-12-22'])
        );
        $this->assertSame(1, $byStatus->total());

        Carbon::setTestNow();
    }
}
