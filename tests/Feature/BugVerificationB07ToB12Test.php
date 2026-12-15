<?php

namespace Tests\Feature;

use App\Enums\GenderEnum;
use App\Enums\RoleEnum;
use App\Enums\StudentStatusEnum;
use App\Exports\AttendanceRecapExport;
use App\Helpers\SemesterHelper;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\LessonHour;
use App\Models\LessonSchedule;
use App\Models\LevelClass;
use App\Models\Major;
use App\Models\Religion;
use App\Models\Role;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\Operator\EmployeeService;
use App\Services\Operator\StudentService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BugVerificationB07ToB12Test extends TestCase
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

    private function seedRoles(): void
    {
        foreach (RoleEnum::cases() as $role) {
            Role::firstOrCreate(
                ['name' => $role->value],
                ['id' => (string) Str::uuid(), 'guard_name' => 'web']
            );
        }
    }

    public function test_b07_teacher_today_classrooms_does_not_crash_on_indonesian_locale(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'Asia/Jakarta')); // Senin / Monday
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'Rekayasa Perangkat Lunak', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);
        $subject = Subject::create(['id' => (string) Str::uuid(), 'name' => 'Matematika']);

        $teacherUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Guru Uji',
            'slug' => 'guru-uji',
            'email' => 'guru.uji@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $teacherUser->assignRole(RoleEnum::TEACHER->value);

        $teacher = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $teacherUser->id,
            'nip' => '199001010000000001',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);

        $homeroomUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Wali Uji',
            'slug' => 'wali-uji',
            'email' => 'wali.uji@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $homeroomUser->assignRole(RoleEnum::HOMEROOM_TEACHER->value);

        $homeroom = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $homeroomUser->id,
            'nip' => '199001010000000002',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::FEMALE->value,
            'birth_date' => '1990-01-02',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya 2',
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

        Sanctum::actingAs($teacherUser);

        $response = $this->getJson('/api/teacher/dashboard/classrooms-today');

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
            ])
            ->assertJsonPath('data.0.id', $classroom->id);
    }

    public function test_b08_attendance_recap_export_translates_indonesian_statuses_correctly(): void
    {
        $recapData = [
            'date' => '2026-12-14',
            'classroom' => ['id' => 'cls-1', 'name' => 'X RPL 1'],
            'tahun_ajaran' => '2026/2027',
            'total_students' => 5,
            'attendance_summary' => [
                'present' => 1,
                'late' => 1,
                'sick' => 1,
                'permission' => 1,
                'alpha' => 1,
            ],
            'students' => [
                ['nisn' => '0000000001', 'student_name' => 'Siswa Hadir', 'status' => 'hadir'],
                ['nisn' => '0000000002', 'student_name' => 'Siswa Terlambat', 'status' => 'terlambat'],
                ['nisn' => '0000000003', 'student_name' => 'Siswa Sakit', 'status' => 'sakit'],
                ['nisn' => '0000000004', 'student_name' => 'Siswa Izin', 'status' => 'izin'],
                ['nisn' => '0000000005', 'student_name' => 'Siswa Alpha', 'status' => 'alpha'],
            ],
        ];

        $export = new AttendanceRecapExport($recapData);
        $rows = $export->collection()->values();

        // 5 baris terakhir adalah daftar 5 siswa (No, NISN, Nama, Status Kehadiran)
        $studentRows = $rows->slice(-5)->values();

        $this->assertSame('Hadir', $studentRows[0][3]);
        $this->assertSame('Terlambat', $studentRows[1][3]);
        $this->assertSame('Sakit', $studentRows[2][3]);
        $this->assertSame('Izin', $studentRows[3][3]);
        $this->assertSame('Alpha', $studentRows[4][3]);
    }

    public function test_b09_homeroom_dashboard_handles_empty_classroom_without_crashing(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'Asia/Jakarta'));
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::create(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);

        $homeroomUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Wali Kelas Kosong',
            'slug' => 'wali-kelas-kosong',
            'email' => 'wali.kosong@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $homeroomUser->assignRole(RoleEnum::HOMEROOM_TEACHER->value);

        $homeroom = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $homeroomUser->id,
            'nip' => '199001010000000009',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Kosong',
        ]);

        Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => 'X RPL 99',
            'slug' => 'X-RPL-99',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $homeroom->id,
        ]);

        Sanctum::actingAs($homeroomUser);

        $response = $this->getJson('/api/homeroom-teacher/dashboard/attendance-counts');

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'classroom' => 'X RPL 99',
                    'total_students' => 0,
                    'count' => [
                        'present' => 0,
                        'late' => 0,
                        'permission' => 0,
                        'alpha' => 0,
                    ],
                    'attendance_percentage' => 0,
                ],
            ]);
    }

    public function test_b10_deleting_accounts_preserves_shared_default_avatars_and_change_photo_deletes_old_custom_photo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('default_image/teacher-boy.png', 'default-teacher');
        Storage::disk('public')->put('default_image/student-boy.png', 'default-student');

        $this->seedRoles();
        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);

        $empUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Guru Hapus',
            'slug' => 'guru-hapus',
            'email' => 'guru.hapus@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $empUser->assignRole(RoleEnum::TEACHER->value);

        $employee = Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $empUser->id,
            'image' => 'default_image/teacher-boy.png',
            'nip' => '199001010000000010',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Guru',
        ]);

        app(EmployeeService::class)->delete($employee->id);
        Storage::disk('public')->assertExists('default_image/teacher-boy.png');

        $stuUser = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa Foto',
            'slug' => 'siswa-foto',
            'email' => 'siswa.foto@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $stuUser->assignRole(RoleEnum::STUDENT->value);

        $student = Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $stuUser->id,
            'image' => 'default_image/student-boy.png',
            'nisn' => '0081000099',
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2009-05-12',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);

        // Ganti foto pertama (dari default -> kustom): default avatar tidak boleh terhapus
        Sanctum::actingAs($stuUser);
        $this->post('/api/auth/change-photo', [
            'photo' => UploadedFile::fake()->image('avatar1.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        Storage::disk('public')->assertExists('default_image/student-boy.png');
        $firstCustomPhoto = $student->fresh()->image;
        $this->assertNotNull($firstCustomPhoto);
        Storage::disk('public')->assertExists($firstCustomPhoto);

        // Ganti foto kedua (dari kustom -> kustom baru): foto kustom lama harus terhapus
        Sanctum::actingAs($stuUser->fresh());
        $this->post('/api/auth/change-photo', [
            'photo' => UploadedFile::fake()->image('avatar2.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        Storage::disk('public')->assertMissing($firstCustomPhoto);

        // Hapus siswa (punya foto kustom): foto kustom harus terhapus, default tetap aman
        $secondCustomPhoto = $student->fresh()->image;
        app(StudentService::class)->delete($student->id);
        Storage::disk('public')->assertMissing($secondCustomPhoto);
        Storage::disk('public')->assertExists('default_image/student-boy.png');
    }

    public function test_b11_scheduler_registers_auto_create_school_year_and_commit_semester(): void
    {
        $schedule = app(Schedule::class);
        $commands = collect($schedule->events())->map(fn ($event) => $event->command ?? $event->description ?? '');

        $hasAutoCreate = $commands->contains(fn ($cmd) => str_contains((string) $cmd, 'auto:create-schoolyear'));

        $this->assertTrue(
            $hasAutoCreate,
            'Scheduler harus mendaftarkan command auto:create-schoolyear (pindahkan dari app/Console/Kernel.php ke routes/console.php atau bootstrap/app.php).'
        );
    }

    public function test_b11_auto_create_school_year_keeps_active_school_year_when_already_exists(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-01 00:00:00', 'Asia/Jakarta'));

        $year = SchoolYear::create([
            'id' => (string) Str::uuid(),
            'name' => '2026/2027',
            'active' => true,
        ]);

        Artisan::call('auto:create-schoolyear');

        $this->assertTrue((bool) $year->fresh()->active);
    }

    public function test_b11_semester_helper_uses_previous_start_year_during_genap_semester(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-15 09:00:00', 'Asia/Jakarta'));

        $this->assertSame('2025/2026', SemesterHelper::getSchoolYear());
        $this->assertSame('Semester Genap 2025/2026', SemesterHelper::getSemesterLabel());
    }

    public function test_b12_upload_trait_uses_exact_case_sensitive_image_compressing_import(): void
    {
        $traitSource = file_get_contents(app_path('Traits/UploadTrait.php'));

        $this->assertStringContainsString(
            'use App\Helpers\ImageCompressing;',
            $traitSource,
            'UploadTrait harus mengimpor App\Helpers\ImageCompressing dengan huruf besar-kecil yang sesuai PSR-4 agar tidak gagal di Linux.'
        );
    }
}
