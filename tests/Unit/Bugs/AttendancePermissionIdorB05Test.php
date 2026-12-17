<?php

namespace Tests\Unit\Bugs;

use App\Contracts\Repositories\AttendancePermissionRepository;
use App\Enums\GenderEnum;
use App\Enums\PermissionStatusEnum;
use App\Enums\PermissionTypeEnum;
use App\Enums\RoleEnum;
use App\Enums\StudentStatusEnum;
use App\Models\AttendancePermission;
use App\Models\Religion;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendancePermissionService;
use App\Services\Counselor\CounselorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class AttendancePermissionIdorB05Test extends TestCase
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

    private function seedStudentRole(): void
    {
        Role::firstOrCreate(
            ['name' => RoleEnum::STUDENT->value],
            ['id' => (string) Str::uuid(), 'guard_name' => 'web']
        );
    }

    private function createStudentWithUser(string $name, string $religionId): Student
    {
        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::random(6),
            'email' => Str::slug($name) . '.' . Str::random(6) . '@skaniga.com',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole(RoleEnum::STUDENT->value);

        return Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'image' => 'default_image/student-boy.png',
            'nisn' => (string) random_int(1000000000, 9999999999),
            'religion_id' => $religionId,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2009-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);
    }

    public function test_b05_show_for_student_queries_repository_scoped_by_student_id(): void
    {
        $student = new Student();
        $student->id = 'stu-owner-1';

        $user = new User();
        $user->id = 'user-owner-1';
        $user->setRelation('student', $student);

        $permission = new AttendancePermission([
            'student_id' => 'stu-owner-1',
            'type' => PermissionTypeEnum::SICK->value,
            'status' => PermissionStatusEnum::PENDING->value,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'reason' => 'Sakit demam',
            'proof' => 'proof/surat-izin.jpg',
        ]);
        $permission->id = 'perm-owner-1';

        $repository = Mockery::mock(AttendancePermissionRepository::class);
        $repository->shouldNotReceive('show');
        $repository->shouldReceive('findByIdAndStudent')
            ->once()
            ->with('perm-owner-1', 'stu-owner-1')
            ->andReturn($permission);

        $counselorService = Mockery::mock(CounselorService::class);
        $service = new AttendancePermissionService($repository, $counselorService);

        $result = $service->showForStudent($user, 'perm-owner-1');

        $this->assertSame($permission, $result);
    }

    public function test_b05_show_for_student_returns_null_when_permission_belongs_to_another_student(): void
    {
        $student = new Student();
        $student->id = 'stu-attacker-2';

        $user = new User();
        $user->id = 'user-attacker-2';
        $user->setRelation('student', $student);

        $repository = Mockery::mock(AttendancePermissionRepository::class);
        $repository->shouldNotReceive('show');
        $repository->shouldReceive('findByIdAndStudent')
            ->once()
            ->with('perm-victim-1', 'stu-attacker-2')
            ->andReturn(null);

        $counselorService = Mockery::mock(CounselorService::class);
        $service = new AttendancePermissionService($repository, $counselorService);

        $result = $service->showForStudent($user, 'perm-victim-1');

        $this->assertNull($result);
    }

    public function test_b05_repository_find_by_id_and_student_enforces_ownership(): void
    {
        $this->seedStudentRole();
        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);

        $owner = $this->createStudentWithUser('Siswa Pemilik', $religion->id);
        $otherStudent = $this->createStudentWithUser('Siswa Lain', $religion->id);

        $permission = AttendancePermission::create([
            'id' => (string) Str::uuid(),
            'student_id' => $owner->id,
            'type' => PermissionTypeEnum::SICK->value,
            'status' => PermissionStatusEnum::PENDING->value,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'reason' => 'Sakit demam',
            'proof' => 'proof/surat-rahasia.jpg',
        ]);

        $repository = app(AttendancePermissionRepository::class);

        $ownedResult = $repository->findByIdAndStudent($permission->id, $owner->id);
        $otherResult = $repository->findByIdAndStudent($permission->id, $otherStudent->id);

        $this->assertNotNull($ownedResult);
        $this->assertSame($permission->id, $ownedResult->id);
        $this->assertNull($otherResult);
    }

    public function test_b05_student_can_view_own_attendance_permission_detail(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('proof/surat-pemilik.jpg', 'dummy-proof-content');

        $this->seedStudentRole();
        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);
        $owner = $this->createStudentWithUser('Siswa Pemilik', $religion->id);

        $permission = AttendancePermission::create([
            'id' => (string) Str::uuid(),
            'student_id' => $owner->id,
            'type' => PermissionTypeEnum::SICK->value,
            'status' => PermissionStatusEnum::PENDING->value,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'reason' => 'Sakit demam tinggi',
            'proof' => 'proof/surat-pemilik.jpg',
        ]);

        Sanctum::actingAs($owner->user, ['*']);

        $response = $this->getJson('/api/student/attendance-permissions/' . $permission->id);

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.id', $permission->id)
            ->assertJsonPath('data.student.id', $owner->id)
            ->assertJsonPath('data.reason', 'Sakit demam tinggi');

        $this->assertStringContainsString('surat-pemilik.jpg', (string) $response->json('data.proof'));
    }

    public function test_b05_student_cannot_view_other_students_attendance_permission_detail(): void
    {
        $this->seedStudentRole();
        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);

        $victim = $this->createStudentWithUser('Siswa Korban', $religion->id);
        $attacker = $this->createStudentWithUser('Siswa Penyerang', $religion->id);

        $victimPermission = AttendancePermission::create([
            'id' => (string) Str::uuid(),
            'student_id' => $victim->id,
            'type' => PermissionTypeEnum::PERMISSION->value,
            'status' => PermissionStatusEnum::APPROVED->value,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'reason' => 'Urusan keluarga rahasia',
            'proof' => 'proof/surat-korban.jpg',
        ]);

        Sanctum::actingAs($attacker->user, ['*']);

        $response = $this->getJson('/api/student/attendance-permissions/' . $victimPermission->id);

        $response->assertStatus(404)
            ->assertJsonPath('status', false)
            ->assertJsonPath('data', null);
    }
}
