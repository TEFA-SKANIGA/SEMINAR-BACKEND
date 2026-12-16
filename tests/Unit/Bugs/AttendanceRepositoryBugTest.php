<?php

namespace Tests\Unit\Bugs;

use App\Contracts\Repositories\AttendanceRepository;
use App\Contracts\Repositories\Operator\LessonHourRepository;
use App\Enums\AttendanceProofEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\GenderEnum;
use App\Enums\StudentStatusEnum;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\ClassroomStudents;
use App\Models\Employee;
use App\Models\LessonHour;
use App\Models\LevelClass;
use App\Models\Major;
use App\Models\Religion;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceRepositoryBugTest extends TestCase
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
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seedAcademicContext(): array
    {
        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL-' . Str::random(4)]);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);

        $homeroomUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Wali Kelas',
            'slug' => 'wali-' . Str::random(6),
            'email' => 'wali.' . Str::random(6) . '@skaniga.com',
            'password' => Hash::make('password123'),
        ]);

        $homeroom = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $homeroomUser->id,
            'nip' => (string) random_int(100000000000000000, 999999999999999999),
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);

        return compact('religion', 'major', 'level', 'schoolYear', 'homeroom');
    }

    private function createClassroom(array $ctx, string $name): Classroom
    {
        return Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::random(4),
            'major_id' => $ctx['major']->id,
            'level_class_id' => $ctx['level']->id,
            'school_year_id' => $ctx['schoolYear']->id,
            'homeroom_teacher_id' => $ctx['homeroom']->id,
        ]);
    }

    private function createStudent(array $ctx, string $name): Student
    {
        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::random(6),
            'email' => Str::slug($name) . '.' . Str::random(6) . '@skaniga.com',
            'password' => Hash::make('password123'),
        ]);

        return Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'image' => 'default_image/student-boy.png',
            'nisn' => (string) random_int(1000000000, 9999999999),
            'religion_id' => $ctx['religion']->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2009-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);
    }

    public function test_m09_get_by_classroom_and_date_preserves_history_after_student_leaves_or_promotes(): void
    {
        $ctx = $this->seedAcademicContext();
        $oldClassroom = $this->createClassroom($ctx, 'X RPL 1');
        $newClassroom = $this->createClassroom($ctx, 'XI RPL 1');
        $student = $this->createStudent($ctx, 'Budi');

        $oldMembership = ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $oldClassroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::INACTIVE->value,
        ]);

        ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $newClassroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);

        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $oldMembership->id,
            'student_id' => $student->id,
            'date' => '2026-01-10',
            'lesson_order' => 1,
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::PRESENT->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);

        $repo = app(AttendanceRepository::class);

        $oldHistory = $repo->getByClassroomAndDate($oldClassroom->id, '2026-01-10');
        $this->assertCount(1, $oldHistory);
        $this->assertSame($student->id, $oldHistory->first()->student_id);

        $newHistory = $repo->getByClassroomAndDate($newClassroom->id, '2026-01-10');
        $this->assertCount(0, $newHistory);
    }

    public function test_m09_get_students_with_high_alpha_counts_distinct_rfid_days_only(): void
    {
        $ctx = $this->seedAcademicContext();
        $classroom = $this->createClassroom($ctx, 'X RPL 1');
        $studentOneDay = $this->createStudent($ctx, 'Siswa Satu Hari');
        $studentThreeDays = $this->createStudent($ctx, 'Siswa Tiga Hari');

        $cs1 = ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $classroom->id,
            'student_id' => $studentOneDay->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);

        $cs2 = ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $classroom->id,
            'student_id' => $studentThreeDays->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);

        // Siswa 1: 1 hari alpha (1 RFID + 8 cross_check di hari yang sama)
        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs1->id,
            'student_id' => $studentOneDay->id,
            'date' => '2026-01-10',
            'lesson_order' => 1,
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::ALPHA->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);

        for ($order = 1; $order <= 8; $order++) {
            Attendance::create([
                'id' => (string) Str::uuid(),
                'classroom_student_id' => $cs1->id,
                'student_id' => $studentOneDay->id,
                'date' => '2026-01-10',
                'lesson_order' => $order,
                'attendance_type' => 'cross_check',
                'status' => AttendanceStatusEnum::ALPHA->value,
                'proof' => AttendanceProofEnum::CLASSROOM->value,
                'is_final' => true,
            ]);
        }

        // Siswa 2: 3 hari alpha RFID berbeda
        foreach (['2026-01-10', '2026-01-11', '2026-01-12'] as $date) {
            Attendance::create([
                'id' => (string) Str::uuid(),
                'classroom_student_id' => $cs2->id,
                'student_id' => $studentThreeDays->id,
                'date' => $date,
                'lesson_order' => 1,
                'attendance_type' => 'rfid',
                'status' => AttendanceStatusEnum::ALPHA->value,
                'proof' => AttendanceProofEnum::RFID->value,
                'is_final' => true,
            ]);
        }

        $repo = app(AttendanceRepository::class);
        $results = $repo->getStudentsWithHighAlpha(3, 10);

        $this->assertCount(1, $results);
        $this->assertSame($studentThreeDays->id, $results->first()->student_id);
        $this->assertSame(3, (int) $results->first()->total_alpha);
    }

    public function test_m09_get_student_history_uses_status_priority_instead_of_alphabetical_min(): void
    {
        $ctx = $this->seedAcademicContext();
        $classroom = $this->createClassroom($ctx, 'X RPL 1');
        $student = $this->createStudent($ctx, 'Citra');

        $cs = ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);

        // Tanggal 1: alpha vs sick (abjad 'alpha' < 'sick', tapi prioritas sick > alpha)
        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs->id,
            'student_id' => $student->id,
            'date' => '2026-01-10',
            'lesson_order' => 1,
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::ALPHA->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);
        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs->id,
            'student_id' => $student->id,
            'date' => '2026-01-10',
            'lesson_order' => 2,
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::SICK->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);

        // Tanggal 2: alpha vs present (abjad 'alpha' < 'present', tapi prioritas present > alpha)
        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs->id,
            'student_id' => $student->id,
            'date' => '2026-01-11',
            'lesson_order' => 1,
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::ALPHA->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);
        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs->id,
            'student_id' => $student->id,
            'date' => '2026-01-11',
            'lesson_order' => 2,
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::PRESENT->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);

        $repo = app(AttendanceRepository::class);
        $history = collect($repo->getStudentHistory($student->id, 10)->items())
            ->keyBy(fn ($row) => substr((string) $row->date, 0, 10));

        $this->assertSame(AttendanceStatusEnum::SICK, $history['2026-01-10']->status);
        $this->assertSame(AttendanceStatusEnum::PRESENT, $history['2026-01-11']->status);
    }

    public function test_m09_sqlite_compatible_queries_work_for_monthly_statistics_chart_and_lesson_hours(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        $ctx = $this->seedAcademicContext();
        $classroom = $this->createClassroom($ctx, 'X RPL 1');
        $student = $this->createStudent($ctx, 'Dewi');

        $cs = ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);

        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs->id,
            'student_id' => $student->id,
            'date' => '2026-01-15',
            'lesson_order' => 1,
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::PRESENT->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);
        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs->id,
            'student_id' => $student->id,
            'date' => '2026-02-10',
            'lesson_order' => 1,
            'attendance_type' => 'rfid',
            'status' => AttendanceStatusEnum::LATE->value,
            'proof' => AttendanceProofEnum::RFID->value,
            'is_final' => true,
        ]);

        $attendanceRepo = app(AttendanceRepository::class);
        $monthly = collect($attendanceRepo->getStudentMonthlyStatistic($student->id, 2026))->keyBy('month');
        $this->assertSame(1, (int) $monthly[1]['hadir']);
        $this->assertSame(1, (int) $monthly[2]['telat']);

        $chart = $attendanceRepo->getMonthlyAttendanceChart(2026)->keyBy('month');
        $this->assertSame(1, (int) $chart[1]->total_present);
        $this->assertSame(1, (int) $chart[2]->total_present);

        // LessonHourRepository::get() tanpa FIELD() MySQL
        LessonHour::create([
            'id' => (string) Str::uuid(),
            'day' => 'friday',
            'name' => 'Jam 1 Jumat',
            'start' => '07:00',
            'end' => '07:45',
            'is_lesson' => true,
            'order' => 1,
        ]);
        LessonHour::create([
            'id' => (string) Str::uuid(),
            'day' => 'monday',
            'name' => 'Jam 2 Senin',
            'start' => '07:45',
            'end' => '08:30',
            'is_lesson' => true,
            'order' => 2,
        ]);
        LessonHour::create([
            'id' => (string) Str::uuid(),
            'day' => 'monday',
            'name' => 'Jam 1 Senin',
            'start' => '07:00',
            'end' => '07:45',
            'is_lesson' => true,
            'order' => 1,
        ]);

        $lessonHours = app(LessonHourRepository::class)->get();
        $this->assertSame(
            ['Jam 1 Senin', 'Jam 2 Senin', 'Jam 1 Jumat'],
            $lessonHours->pluck('name')->all()
        );
    }

    public function test_m09_get_today_attendance_summary_counts_distinct_students_on_rfid_only(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 9, 0, 0, 'Asia/Jakarta'));

        $ctx = $this->seedAcademicContext();
        $classroom = $this->createClassroom($ctx, 'X RPL 1');
        $student1 = $this->createStudent($ctx, 'Eka');
        $student2 = $this->createStudent($ctx, 'Fajar');

        $cs1 = ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $classroom->id,
            'student_id' => $student1->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);
        $cs2 = ClassroomStudents::create([
            'id' => (string) Str::uuid(),
            'classroom_id' => $classroom->id,
            'student_id' => $student2->id,
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);

        // 2 record RFID present untuk siswa yang sama hari ini -> harus dihitung 1
        foreach ([1, 2] as $order) {
            Attendance::create([
                'id' => (string) Str::uuid(),
                'classroom_student_id' => $cs1->id,
                'student_id' => $student1->id,
                'date' => '2026-12-16',
                'lesson_order' => $order,
                'attendance_type' => 'rfid',
                'status' => AttendanceStatusEnum::PRESENT->value,
                'proof' => AttendanceProofEnum::RFID->value,
                'is_final' => true,
            ]);
        }

        // Record cross_check untuk siswa 2 -> tidak boleh ikut terhitung di summary RFID
        Attendance::create([
            'id' => (string) Str::uuid(),
            'classroom_student_id' => $cs2->id,
            'student_id' => $student2->id,
            'date' => '2026-12-16',
            'lesson_order' => 1,
            'attendance_type' => 'cross_check',
            'status' => AttendanceStatusEnum::PRESENT->value,
            'proof' => AttendanceProofEnum::CLASSROOM->value,
            'is_final' => true,
        ]);

        $summary = app(AttendanceRepository::class)->getTodayAttendanceSummary();
        $this->assertSame(1, (int) $summary->present);
    }
}
