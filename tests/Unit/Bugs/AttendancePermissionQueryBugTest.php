<?php

namespace Tests\Unit\Bugs;

use App\Contracts\Repositories\AttendancePermissionRepository;
use App\Enums\GenderEnum;
use App\Enums\PermissionStatusEnum;
use App\Enums\PermissionTypeEnum;
use App\Enums\StudentStatusEnum;
use App\Models\AttendancePermission;
use App\Models\Religion;
use App\Models\Student;
use App\Models\User;
use App\Services\AttendancePermissionService;
use App\Services\Counselor\CounselorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class AttendancePermissionQueryBugTest extends TestCase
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

    private function createStudent(): Student
    {
        $religion = Religion::create(['id' => (string) Str::uuid(), 'name' => 'Islam']);

        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Siswa Izin',
            'slug' => 'siswa-izin-' . Str::random(6),
            'email' => 'siswa.izin.' . Str::random(6) . '@skaniga.com',
            'password' => Hash::make('password123'),
        ]);

        return Student::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'image' => 'default_image/student-boy.png',
            'nisn' => (string) random_int(1000000000, 9999999999),
            'religion_id' => $religion->id,
            'gender' => GenderEnum::MALE->value,
            'birth_date' => '2009-01-01',
            'birth_place' => 'Pamekasan',
            'address' => 'Jl. Siswa',
            'status' => StudentStatusEnum::ACTIVE->value,
        ]);
    }

    public function test_m10_get_with_conditional_pagination_includes_pending_and_does_not_shrink_per_page(): void
    {
        $student = $this->createStudent();

        $pending = AttendancePermission::create([
            'id' => (string) Str::uuid(),
            'student_id' => $student->id,
            'type' => PermissionTypeEnum::SICK->value,
            'status' => PermissionStatusEnum::PENDING->value,
            'start_date' => '2026-01-15',
            'end_date' => '2026-01-15',
            'reason' => 'Sakit',
        ]);

        for ($i = 1; $i <= 6; $i++) {
            AttendancePermission::create([
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'type' => PermissionTypeEnum::PERMISSION->value,
                'status' => PermissionStatusEnum::APPROVED->value,
                'start_date' => '2026-01-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'end_date' => '2026-01-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'reason' => 'Izin ke-' . $i,
            ]);
        }

        $repo = app(AttendancePermissionRepository::class);
        $paginator = $repo->getWithConditionalPagination($student->id, new Request());

        $this->assertSame(7, $paginator->total());
        $this->assertGreaterThan(5, $paginator->perPage());

        $returnedIds = collect($paginator->items())->pluck('id')->all();
        $this->assertContains($pending->id, $returnedIds);
    }

    public function test_m10_student_index_handles_invalid_status_without_value_error(): void
    {
        $student = new Student();
        $student->id = 'stu-1';

        $user = new User();
        $user->id = 'user-stu-1';
        $user->setRelation('student', $student);

        $request = Request::create('/api/student/permissions', 'GET', ['status' => 'invalid-status']);
        $expectedPaginator = new LengthAwarePaginator([], 0, 15);

        $repository = Mockery::mock(AttendancePermissionRepository::class);
        $repository->shouldNotReceive('getByStatus');
        $repository->shouldReceive('getWithConditionalPagination')
            ->once()
            ->with('stu-1', $request)
            ->andReturn($expectedPaginator);

        $counselorService = Mockery::mock(CounselorService::class);
        $service = new AttendancePermissionService($repository, $counselorService);

        $result = $service->studentIndex($user, $request);
        $this->assertSame($expectedPaginator, $result);
    }

    public function test_m10_student_index_filters_valid_permission_status_query(): void
    {
        $student = new Student();
        $student->id = 'stu-1';

        $user = new User();
        $user->id = 'user-stu-1';
        $user->setRelation('student', $student);

        $request = Request::create('/api/student/permissions', 'GET', ['status' => PermissionStatusEnum::PENDING->value]);
        $expectedPaginator = new LengthAwarePaginator([], 0, 3);

        $repository = Mockery::mock(AttendancePermissionRepository::class);
        $repository->shouldReceive('getByStatus')
            ->once()
            ->with('stu-1', PermissionStatusEnum::PENDING->value, $request)
            ->andReturn($expectedPaginator);
        $repository->shouldNotReceive('getWithConditionalPagination');

        $counselorService = Mockery::mock(CounselorService::class);
        $service = new AttendancePermissionService($repository, $counselorService);

        $result = $service->studentIndex($user, $request);
        $this->assertSame($expectedPaginator, $result);
    }
}
