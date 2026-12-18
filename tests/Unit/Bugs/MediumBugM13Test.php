<?php

namespace Tests\Unit\Bugs;

use App\Enums\DayEnum;
use App\Enums\GenderEnum;
use App\Enums\RoleEnum;
use App\Http\Requests\Operator\StoreClassroomRequest;
use App\Http\Requests\Operator\StoreLessonSchedulesRequest;
use App\Http\Requests\Operator\UpdateMastercardRequest;
use App\Imports\ClassroomStudentImport;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\LessonHour;
use App\Models\LevelClass;
use App\Models\Major;
use App\Models\Mastercard;
use App\Models\Religion;
use App\Models\Role;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Tests\TestCase;

class MediumBugM13Test extends TestCase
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

    private function createEmployeeWithRole(string $roleValue, string $nip, string $religionId): Employee
    {
        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'User ' . $nip,
            'slug' => 'user-' . $nip,
            'email' => $nip . '@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole($roleValue);

        return Employee::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'nip' => $nip,
            'religion_id' => $religionId,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '1990-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Raya',
        ]);
    }

    public function test_m13_classroom_student_import_prepare_for_validation_handles_null_optional_fields_and_excel_serial_date(): void
    {
        $import = new ClassroomStudentImport((string) Str::uuid());
        $serialDate = 38581; // 2005-08-17
        $expectedDate = Date::excelToDateTimeObject($serialDate)->format('Y-m-d');

        $prepared = $import->prepareForValidation([
            'tanggal_lahir' => $serialDate,
            'nomor_kk' => null,
            'nomor_akta' => '   ',
        ], 0);

        $this->assertSame($expectedDate, $prepared['tanggal_lahir']);
        $this->assertNull($prepared['nomor_kk']);
        $this->assertNull($prepared['nomor_akta']);

        $preparedFilled = $import->prepareForValidation([
            'tanggal_lahir' => '2006-05-20',
            'nomor_kk' => ' 1234567890123456 ',
            'nomor_akta' => ' 123456789012 ',
        ], 1);

        $this->assertSame('2006-05-20', $preparedFilled['tanggal_lahir']);
        $this->assertSame('1234567890123456', $preparedFilled['nomor_kk']);
        $this->assertSame('123456789012', $preparedFilled['nomor_akta']);
    }

    public function test_m13_classroom_student_import_collection_imports_null_kk_akta_and_excel_serial_date(): void
    {
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::forceCreate(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);
        $homeroom = $this->createEmployeeWithRole(RoleEnum::HOMEROOM_TEACHER->value, '199001010000000131', $religion->id);

        $classroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => '1',
            'slug' => 'X-RPL-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $homeroom->id,
        ]);

        $serialDate = 38581;
        $expectedDate = Date::excelToDateTimeObject($serialDate)->format('Y-m-d');

        $import = new ClassroomStudentImport($classroom->id);
        $import->collection(new Collection([
            [
                'nama' => 'Siswa M13',
                'nisn' => '1234567890',
                'agama' => 'Islam',
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Pamekasan',
                'tanggal_lahir' => $serialDate,
                'alamat' => 'Jl. Merdeka No. 1',
                'nomor_kk' => null,
                'nomor_akta' => null,
                'anak_ke' => null,
                'jumlah_saudara' => null,
            ],
        ]));

        $this->assertSame(1, $import->importedCount);
        $this->assertSame([], $import->getErrors());

        $student = Student::where('nisn', '1234567890')->first();
        $this->assertNotNull($student);
        $this->assertNull($student->number_kk);
        $this->assertNull($student->number_akta);
        $this->assertSame($expectedDate, $student->birth_date);
    }

    public function test_m13_store_classroom_request_allows_recreating_soft_deleted_classroom_and_blocks_active_duplicate(): void
    {
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::forceCreate(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);
        $homeroom1 = $this->createEmployeeWithRole(RoleEnum::HOMEROOM_TEACHER->value, '199001010000000132', $religion->id);
        $homeroom2 = $this->createEmployeeWithRole(RoleEnum::HOMEROOM_TEACHER->value, '199001010000000133', $religion->id);

        $deletedClassroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => '1',
            'slug' => 'X-RPL-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $homeroom1->id,
        ]);
        $deletedClassroom->delete();

        $payload = [
            'name' => '1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $homeroom2->id,
        ];

        $request = StoreClassroomRequest::create('/api/classrooms', 'POST', $payload);
        $validatorWhenSoftDeleted = Validator::make($payload, $request->rules(), $request->messages());
        $this->assertFalse($validatorWhenSoftDeleted->fails(), 'Kelas yang sudah soft-delete tidak boleh memblokir pembuatan kelas baru.');

        $deletedClassroom->restore();

        $validatorWhenActiveExists = Validator::make($payload, $request->rules(), $request->messages());
        $this->assertTrue($validatorWhenActiveExists->fails());
        $this->assertTrue($validatorWhenActiveExists->errors()->has('name'));
    }

    public function test_m13_update_mastercard_request_ignores_soft_deleted_rfid_and_blocks_active_duplicate(): void
    {
        Http::fake([
            'https://mischool.mijurnal.com/api/rfid-check*' => Http::response(['success' => true], 200),
        ]);

        $softDeleted = Mastercard::create(['rfid' => '0012345678']);
        $softDeleted->delete();

        $target = Mastercard::create(['rfid' => '0099999999']);

        $makeRequest = function (array $payload) use ($target): UpdateMastercardRequest {
            $request = UpdateMastercardRequest::create("/api/attendance/mastercards/{$target->id}", 'PUT', $payload);
            $route = new RoutingRoute(['PUT'], 'api/attendance/mastercards/{mastercard}', []);
            $route->bind($request);
            $route->setParameter('mastercard', $target->id);
            $request->setRouteResolver(fn () => $route);

            return $request;
        };

        $reqSoftDeleted = $makeRequest(['rfid' => '0012345678']);
        $validatorSoftDeleted = Validator::make(['rfid' => '0012345678'], $reqSoftDeleted->rules(), $reqSoftDeleted->messages());
        $this->assertFalse($validatorSoftDeleted->fails(), 'RFID milik mastercard yang sudah soft-delete harus boleh dipakai ulang.');

        $reqOwn = $makeRequest(['rfid' => '0099999999']);
        $validatorOwn = Validator::make(['rfid' => '0099999999'], $reqOwn->rules(), $reqOwn->messages());
        $this->assertFalse($validatorOwn->fails(), 'RFID milik record sendiri harus tetap lolos validasi.');

        $softDeleted->restore();

        $reqActiveDuplicate = $makeRequest(['rfid' => '0012345678']);
        $validatorActiveDuplicate = Validator::make(['rfid' => '0012345678'], $reqActiveDuplicate->rules(), $reqActiveDuplicate->messages());
        $this->assertTrue($validatorActiveDuplicate->fails());
        $this->assertTrue($validatorActiveDuplicate->errors()->has('rfid'));
    }

    public function test_m13_store_lesson_schedules_request_validates_teacher_role_and_lesson_hour_criteria(): void
    {
        $this->seedRoles();

        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $major = Major::forceCreate(['id' => (string) Str::uuid(), 'name' => 'RPL', 'code' => 'RPL']);
        $level = LevelClass::create(['id' => (string) Str::uuid(), 'name' => 'X', 'level_order' => 1]);
        $schoolYear = SchoolYear::create(['id' => (string) Str::uuid(), 'name' => '2026/2027', 'active' => true]);

        $homeroom = $this->createEmployeeWithRole(RoleEnum::HOMEROOM_TEACHER->value, '199001010000000134', $religion->id);
        $teacher = $this->createEmployeeWithRole(RoleEnum::TEACHER->value, '199001010000000135', $religion->id);

        $classroom = Classroom::create([
            'id' => (string) Str::uuid(),
            'name' => '1',
            'slug' => 'X-RPL-1',
            'major_id' => $major->id,
            'level_class_id' => $level->id,
            'school_year_id' => $schoolYear->id,
            'homeroom_teacher_id' => $homeroom->id,
        ]);

        $subject = Subject::create(['id' => (string) Str::uuid(), 'name' => 'Pemrograman Web']);

        $validLessonHour = LessonHour::create([
            'id' => (string) Str::uuid(),
            'day' => DayEnum::MONDAY->value,
            'name' => 'Jam 1',
            'start' => '07:00',
            'end' => '07:45',
            'is_lesson' => true,
            'order' => 1,
        ]);

        $breakHour = LessonHour::create([
            'id' => (string) Str::uuid(),
            'day' => DayEnum::MONDAY->value,
            'name' => 'Istirahat',
            'start' => '09:30',
            'end' => '09:45',
            'is_lesson' => false,
            'order' => 2,
        ]);

        $otherDayLessonHour = LessonHour::create([
            'id' => (string) Str::uuid(),
            'day' => DayEnum::TUESDAY->value,
            'name' => 'Jam 1 Selasa',
            'start' => '07:00',
            'end' => '07:45',
            'is_lesson' => true,
            'order' => 1,
        ]);

        $deletedLessonHour = LessonHour::create([
            'id' => (string) Str::uuid(),
            'day' => DayEnum::MONDAY->value,
            'name' => 'Jam Terhapus',
            'start' => '10:00',
            'end' => '10:45',
            'is_lesson' => true,
            'order' => 3,
        ]);
        $deletedLessonHour->delete();

        $validate = function (array $overrides = []) use ($classroom, $subject, $teacher, $validLessonHour) {
            $payload = array_merge([
                'classroom_id' => $classroom->id,
                'day' => DayEnum::MONDAY->value,
                'subject_id' => $subject->id,
                'teacher_id' => $teacher->id,
                'lesson_hour_id' => $validLessonHour->id,
            ], $overrides);

            $request = StoreLessonSchedulesRequest::create('/api/lesson-schedules', 'POST', $payload);

            return Validator::make($payload, $request->rules(), $request->messages());
        };

        $this->assertFalse($validate()->fails(), 'Guru dengan role teacher dan lesson_hour valid pada hari yang sama harus lolos.');

        $nonTeacherResult = $validate(['teacher_id' => $homeroom->id]);
        $this->assertTrue($nonTeacherResult->fails());
        $this->assertTrue($nonTeacherResult->errors()->has('teacher_id'));

        $nonLessonResult = $validate(['lesson_hour_id' => $breakHour->id]);
        $this->assertTrue($nonLessonResult->fails());
        $this->assertTrue($nonLessonResult->errors()->has('lesson_hour_id'));

        $wrongDayResult = $validate(['lesson_hour_id' => $otherDayLessonHour->id]);
        $this->assertTrue($wrongDayResult->fails());
        $this->assertTrue($wrongDayResult->errors()->has('lesson_hour_id'));

        $deletedHourResult = $validate(['lesson_hour_id' => $deletedLessonHour->id]);
        $this->assertTrue($deletedHourResult->fails());
        $this->assertTrue($deletedHourResult->errors()->has('lesson_hour_id'));
    }
}
