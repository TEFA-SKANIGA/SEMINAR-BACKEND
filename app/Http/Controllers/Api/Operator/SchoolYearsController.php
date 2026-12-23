<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\SearchWithLimitRequest;
use App\Http\Resources\Operator\SchoolYearResource;
use App\Services\Operator\SchoolYearService;

/**
 * @group Operator - Tahun Ajaran & Semester
 *
 * Pengelolaan tahun ajaran dan informasi semester aktif (`school_operator`).
 */
class SchoolYearsController extends Controller
{
    private SchoolYearService $schoolYearService;

    public function __construct(SchoolYearService $schoolYearService)
    {
        $this->schoolYearService = $schoolYearService;
    }

    /**
     * Daftar tahun ajaran
     *
     * Menampilkan daftar tahun ajaran dengan paginasi dan pencarian nama. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @queryParam search string Filter nama tahun ajaran. Example: 2025/2026
     * @queryParam limit integer Jumlah data per halaman (default: 12). Example: 12
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"List data tahun ajaran berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000100","name":"2025/2026","active":true}],"errors":null,"meta":{"current_page":1,"per_page":12,"total":1,"last_page":1}}
     */
    public function index(SearchWithLimitRequest $request)
    {
        try {
            $data = $this->schoolYearService->paginate($request);

            return ResponseHelper::pagination(
                $data,
                SchoolYearResource::class,
                'List data tahun ajaran berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('List data tahun ajaran gagal diambil');
        }
    }

    /**
     * Buat tahun ajaran otomatis berikutnya
     *
     * Membuat tahun ajaran berikutnya secara otomatis (mis. dari `2025/2026` menjadi `2026/2027`) dan langsung mengaktifkannya. Tidak memerlukan body parameter. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 201 {"status":true,"message":"Data Tahun ajaran berhasil ditambahkan","data":{"id":"9d6f4b12-0000-4000-8000-000000000101","name":"2026/2027","active":true},"errors":null}
     */
    public function store()
    {
        try {
            $data = $this->schoolYearService->storeAuto();

            return ResponseHelper::success(
                new SchoolYearResource($data),
                'Data Tahun ajaran berhasil ditambahkan',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Hapus tahun ajaran
     *
     * Menghapus tahun ajaran non-aktif. Tahun ajaran yang sedang aktif tidak dapat dihapus (422). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam school_year string required UUID tahun ajaran. Example: 9d6f4b12-0000-4000-8000-000000000100
     *
     * @response 200 {"status":true,"message":"Data Tahun ajaran berhasil dihapus","data":null,"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Tidak dapat menghapus tahun ajaran aktif","data":null,"errors":null}
     */
    public function destroy($id)
    {
        try {
            $this->schoolYearService->delete($id);

            return ResponseHelper::success(
                null,
                'Data Tahun ajaran berhasil dihapus'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Aktifkan tahun ajaran
     *
     * Mengaktifkan satu tahun ajaran tertentu dan menonaktifkan tahun ajaran lainnya. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam id string required UUID tahun ajaran. Example: 9d6f4b12-0000-4000-8000-000000000101
     *
     * @response 200 {"status":true,"message":"Data Tahun ajaran berhasil diaktifkan","data":null,"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     */
    public function activate($id)
    {
        try {
            $this->schoolYearService->activate($id);

            return ResponseHelper::success(
                null,
                'Data Tahun ajaran berhasil diaktifkan'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Ambil tahun ajaran aktif
     *
     * Mengembalikan tahun ajaran yang saat ini berstatus aktif. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Data Tahun ajaran aktif berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000100","name":"2025/2026","active":true},"errors":null}
     */
    public function active()
    {
        try {
            $data = $this->schoolYearService->active();

            return ResponseHelper::success(
                new SchoolYearResource($data),
                'Data Tahun ajaran aktif berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('Data tahun ajaran aktif gagal diambil');
        }
    }
}
