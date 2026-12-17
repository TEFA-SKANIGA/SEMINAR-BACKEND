<?php

namespace Tests\Feature;

use App\Enums\GenderEnum;
use App\Enums\RoleEnum;
use App\Enums\StudentStatusEnum;
use App\Http\Resources\Counselor\Dashboard\CounselorHighAlphaStudentResource;
use App\Http\Resources\Operator\Dashboard\DashboardMonthlyAttendanceChartResource;
use App\Http\Resources\Student\StudentClassroomInfoResource;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\ClassroomStudents;
use App\Models\Employee;
use App\Models\LevelClass;
use App\Models\Major;
use App\Models\Religion;
use App\Models\Role;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class MediumBugsM12AndM14Test extends TestCase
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
        Model::preventLazyLoading(false);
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

    public function test_m12_monthly_chart_resource_does_not_overflow_on_31st_of_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-31 10:00:00', 'Asia/Jakarta'));

        $february = (new DashboardMonthlyAttendanceChartResource([
            'month' => 2,
            'percentage' => 92.5,
        ]))->toArray(new Request());

        $april = (new DashboardMonthlyAttendanceChartResource([
            'month' => 4,
            'percentage' => 88.0,
        ]))->toArray(new Request());

        $this->assertSame('February', $february['month']);
        $this->assertSame(92.5, $february['attendance_percentage']);
        $this->assertSame('April', $april['month']);
    }

    public function test_m12_student_classroom_info_resource_uses_eager_loaded_homeroom_teacher_without_lazy_loading(): void
    {
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);

        $homeroomUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Wali M12',
            'slug' => 'wali-m12',
            'email' => 'wali.m12@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $homeroomUser->assignRole(RoleEnum::HOMEROOM_TEACHER->value);

        $homeroom = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $homeroomUser->id,
            'nip' => '199001010000000121',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);

        $classroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 1',
            'slug' => 'X-RPL-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $homeroom->id,
        ]);

        $studentUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa M12',
            'slug' => 'siswa-m12',
            'email' => 'siswa.m12@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $studentUser->assignRole(RoleEnum::STUDENT->value);

        $student = Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $studentUser->id,
            'nisn' => '0011223312',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::FEMALE->value,
            'birth_date' => '2008-05-10',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
        ]);

        $loadedClassroom = Classroom::with(['schoolYear', 'homeroomTeacher.user'])
            ->withCount('classroomStudents')
            ->findOrFail($classroom->id);

        Model::preventLazyLoading(true);

        $payload = (new StudentClassroomInfoResource([
            'student' => $student,
            'classroom' => $loadedClassroom,
            'classmates' => new LengthAwarePaginator([], 0, 10),
        ]))->toArray(new Request());

        $this->assertSame($homeroom->id, $payload['classroom']['homeroom_teacher']['id']);
        $this->assertSame('Wali M12', $payload['classroom']['homeroom_teacher']['name']);
    }

    public function test_m12_counselor_high_alpha_resource_handles_null_student_safely(): void
    {
        $row = new Attendance([
            'student_id' => (string) Str::uuid(),
        ]);
        $row->setAttribute('total_alpha', 5);
        $row->setRelation('student', null);

        $payload = (new CounselorHighAlphaStudentResource($row))->toArray(new Request());

        $this->assertNull($payload['id']);
        $this->assertSame('Unknown', $payload['name']);
        $this->assertSame('No Class', $payload['classroom']);
        $this->assertSame('Alpha', $payload['status']);
        $this->assertSame(5, $payload['total_alpha']);
    }

    public function test_m14_attendance_recap_validates_query_params_and_sanitizes_download_filename(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-17 08:00:00', 'Asia/Jakarta'));
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);

        $homeroomUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Wali M14',
            'slug' => 'wali-m14',
            'email' => 'wali.m14@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $homeroomUser->assignRole(RoleEnum::HOMEROOM_TEACHER->value);

        $homeroom = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $homeroomUser->id,
            'nip' => '199001010000000141',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);

        $classroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL / 1',
            'slug' => 'X-RPL-1-SLASH',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $homeroom->id,
        ]);

        $studentUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa M14',
            'slug' => 'siswa-m14',
            'email' => 'siswa.m14@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $studentUser->assignRole(RoleEnum::STUDENT->value);

        $student = Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $studentUser->id,
            'nisn' => '0011223314',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2008-05-10',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
        ]);

        ClassroomStudents::create([
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => StudentStatusEnum::ACTIVE->value,
            'active_unique_guard' => $student->id,
        ]);

        Sanctum::actingAs($homeroomUser);

        // Invalid date format & invalid status ditolak 422 oleh AttendanceRecapRequest
        $this->getJson('/api/homeroom-teacher/summary-class/recap?date=17-12-2026&status=present')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date', 'status']);

        // Tanggal di masa depan ditolak 422
        $this->getJson('/api/homeroom-teacher/summary-class/recap?date=2026-12-20')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date']);

        // Request valid menggunakan nama file yang disanitasi Str::slug()
        Excel::fake();

        $this->getJson('/api/homeroom-teacher/summary-class/recap?date=2026-12-17&status=alpha')
            ->assertStatus(200);

        Excel::assertDownloaded('rekap-absensi-x-rpl-1-2026-12-17.xlsx');
    }
}
