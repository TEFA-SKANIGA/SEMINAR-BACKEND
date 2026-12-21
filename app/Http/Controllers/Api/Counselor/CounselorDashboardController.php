<?php

namespace App\Http\Controllers\Api\Counselor;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Counselor\HighAlphaStudentsRequest;
use App\Http\Resources\Counselor\Dashboard\CounselorAttendanceCountResource;
use App\Http\Resources\Counselor\Dashboard\CounselorHighAlphaStudentResource;
use App\Services\Counselor\CounselorDashboardService;
use Illuminate\Http\Request;

/**
 * @group Guru BK (Counselor)
 *
 * Ringkasan kehadiran harian dan daftar siswa dengan tingkat alpha tinggi (`counselor`).
 */
class CounselorDashboardController extends Controller
{
    private CounselorDashboardService $service;

    public function __construct(CounselorDashboardService $service)
    {
        $this->service = $service;
    }

    /**
     * Jumlah status kehadiran hari ini
     *
     * Menampilkan total status kehadiran siswa hari ini (`hadir`, `telat`, `izin`, `alpha`, `total_students_recorded`). Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Statistic attendance","data":{"hadir":410,"telat":15,"izin":10,"alpha":15,"total_students_recorded":450},"errors":null}
     */
    public function index(Request $request)
    {
        try {
            $data = $this->service->getAttendanceCounts($request->user(), $request);

            return ResponseHelper::success(
                new CounselorAttendanceCountResource($data),
                'Statistic attendance'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Daftar siswa dengan alpha tinggi
     *
     * Menampilkan siswa dengan jumlah `alpha >= 3` diurutkan dari yang tertinggi. Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @queryParam limit integer Batas jumlah siswa yang ditampilkan (default: 10). Example: 10
     *
     * @response 200 {"status":true,"message":"Students with high alpha","data":[{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","classroom":"X RPL 1","status":"Alpha","total_alpha":5}],"errors":null}
     */
    public function highAlphaStudents(HighAlphaStudentsRequest $request)
    {
        try {
            $data = $this->service->getHighAlphaStudents($request->user(), $request);

            return ResponseHelper::success(
                CounselorHighAlphaStudentResource::collection($data),
                'Students with high alpha'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }
}
