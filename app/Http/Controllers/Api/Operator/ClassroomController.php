<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\IndexClassroomRequest;
use App\Http\Requests\Operator\StoreClassroomRequest;
use App\Http\Resources\Operator\ClassroomResource;
use App\Services\Operator\ClassroomService;

/**
 * @group Operator - Kelas & Siswa Kelas
 *
 * Pengelolaan data kelas dan anggota siswa dalam kelas (`school_operator`).
 */
class ClassroomController extends Controller
{
    private ClassroomService $classroomService;

    public function __construct(ClassroomService $classroomService)
    {
        $this->classroomService = $classroomService;
    }

    /**
     * Daftar kelas
     *
     * Menampilkan daftar kelas aktif atau yang masih memiliki siswa aktif dengan paginasi dan filter. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @queryParam search string Filter nama kelas, nama/kode jurusan, tingkat kelas, atau nama wali kelas. Example: RPL
     * @queryParam major string Filter kode jurusan. Example: RPL
     * @queryParam level_class string Filter nama tingkat kelas. Example: X
     * @queryParam school_year string Filter nama tahun ajaran. Example: 2025/2026
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"List data kelas berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X-RPL-1","slug":"X-RPL-1","major":{"name":"Rekayasa Perangkat Lunak","code":"RPL"},"school_year":"2025/2026","homeroom_teacher":"Budi Santoso","total_students":32}],"errors":null,"meta":{"current_page":1,"per_page":9,"total":1,"last_page":1}}
     */
    public function index(IndexClassroomRequest $request)
    {
        try {
            $data = $this->classroomService->getWithFilter($request);

            return ResponseHelper::pagination(
                $data,
                ClassroomResource::class,
                'List data kelas berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Buat kelas baru
     *
     * Membuat data kelas baru untuk kombinasi jurusan, tingkatan, tahun ajaran, dan wali kelas. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam name string required Nomor/indeks kelas (maks. 2 karakter, mis. `1`). Example: 1
     * @bodyParam major_id string required UUID jurusan. Example: 9d6f4b12-0000-4000-8000-000000000070
     * @bodyParam level_class_id string required UUID tingkat kelas. Example: 9d6f4b12-0000-4000-8000-000000000080
     * @bodyParam school_year_id string required UUID tahun ajaran. Example: 9d6f4b12-0000-4000-8000-000000000100
     * @bodyParam homeroom_teacher_id string required UUID karyawan yang memiliki role `homeroom_teacher` dan belum menjadi wali kelas lain di tahun ajaran tersebut. Example: 9d6f4b12-0000-4000-8000-000000000110
     *
     * @response 201 {"status":true,"message":"Data kelas berhasil dibuat","data":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1","slug":"X-RPL-1","major":{"name":"Rekayasa Perangkat Lunak","code":"RPL"},"school_year":"2025/2026","homeroom_teacher":"Budi Santoso","total_students":0},"errors":null}
     */
    public function store(StoreClassroomRequest $request)
    {
        try {
            $data = $this->classroomService->store($request->validated());

            return ResponseHelper::success(
                new ClassroomResource($data),
                'Data kelas berhasil dibuat',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Detail kelas
     *
     * Menampilkan detail satu kelas berdasarkan ID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam classroom string required UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     *
     * @response 200 {"status":true,"message":"Detail data kelas berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1","slug":"X-RPL-1","major":{"name":"Rekayasa Perangkat Lunak","code":"RPL"},"school_year":"2025/2026","homeroom_teacher":"Budi Santoso","total_students":32},"errors":null}
     * @response 404 {"status":false,"message":"Detail data kelas tidak ditemukan","data":null,"errors":null}
     */
    public function show(string $id)
    {
        try {
            $data = $this->classroomService->show($id);

            return ResponseHelper::success(
                new ClassroomResource($data),
                'Detail data kelas berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('Detail data kelas tidak ditemukan');
        }
    }
}
