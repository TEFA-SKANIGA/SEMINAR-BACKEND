<?php

namespace App\Http\Controllers\Api\Student;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Student\AttendanceMonthlyRequest;
use App\Http\Resources\Student\Dashboard\StudentAttendanceMonthlyResource;
use App\Http\Resources\Student\Dashboard\StudentAttendanceSummaryResource;
use App\Services\Student\StudentDashboardService;
use Illuminate\Http\Request;

/**
 * @group Siswa
 *
 * Ringkasan absensi dan statistik bulanan pada dashboard siswa (`student`).
 */
class StudentDashboardController extends Controller
{
    private StudentDashboardService $studentDashboardService;

    public function __construct(StudentDashboardService $studentDashboardService)
    {
        $this->studentDashboardService = $studentDashboardService;
    }

    /**
     * Ringkasan absensi siswa
     *
     * Menampilkan total jumlah `hadir`, `telat`, `izin`, dan `alpha` milik siswa yang login. Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Ringkasan absensi","data":{"hadir":45,"telat":3,"izin":2,"alpha":1},"errors":null}
     */
    public function attendanceSummary(Request $request)
    {
        try {
            $data = $this->studentDashboardService->getAttendanceSummary($request->user(), $request);

            return ResponseHelper::success(
                new StudentAttendanceSummaryResource($data),
                'Ringkasan absensi'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Statistik absensi bulanan siswa
     *
     * Menampilkan rekap jumlah `hadir`, `telat`, dan `alpha` per bulan (1–12) pada tahun tertentu. Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @queryParam year integer Tahun kalender (default: tahun berjalan). Example: 2026
     *
     * @response 200 {"status":true,"message":"Statistik absensi bulanan","data":[{"month":1,"label":"Januari","hadir":20,"telat":1,"alpha":0}],"errors":null}
     */
    public function attendanceMonthly(AttendanceMonthlyRequest $request)
    {
        try {
            $data = $this->studentDashboardService->getMonthlyAttendance($request->user(), $request);

            return ResponseHelper::success(
                StudentAttendanceMonthlyResource::collection($data),
                'Statistik absensi bulanan'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }
}
