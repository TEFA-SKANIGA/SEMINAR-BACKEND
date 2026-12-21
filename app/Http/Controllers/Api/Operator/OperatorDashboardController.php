<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operator\Dashboard\DashboardActivityResource;
use App\Http\Resources\Operator\Dashboard\DashboardCounterResource;
use App\Http\Resources\Operator\Dashboard\DashboardMonthlyAttendanceChartResource;
use App\Http\Resources\Operator\Dashboard\DashboardTodayAttendanceChartResource;
use App\Services\Operator\OperatorDashboardService;

/**
 * @group Operator - Dashboard
 *
 * Statistik ringkas, aktivitas tap RFID terbaru, dan grafik absensi untuk operator sekolah (`school_operator`).
 */
class OperatorDashboardController extends Controller
{
    private OperatorDashboardService $service;

    public function __construct(OperatorDashboardService $service)
    {
        $this->service = $service;
    }

    /**
     * Ambil ringkasan total data master
     *
     * Menampilkan jumlah total siswa, karyawan, jurusan, dan kelas aktif. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Counters dashboard","data":{"total_students":450,"total_employees":42,"total_majors":5,"total_classrooms":15},"errors":null}
     */
    public function getCounter()
    {
        try {
            $data = $this->service->getMaster();

            return ResponseHelper::success(
                new DashboardCounterResource($data),
                'Counters dashboard'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Aktivitas tap RFID hari ini
     *
     * Menampilkan 10 aktivitas tap RFID terbaru hari ini. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Aktivitas Tap RFID","data":[{"id":"9d6f4b12-0000-4000-8000-000000000050","student_name":"Ahmad Fauzi","classroom":"X-RPL-1","status":"hadir","status_label":"Hadir","checkin_time":"06:55"}],"errors":null}
     */
    public function getRfidHistory()
    {
        try {
            $data = $this->service->getRfidActivities();

            return ResponseHelper::success(
                DashboardActivityResource::collection($data),
                'Aktivitas Tap RFID'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Statistik kehadiran hari ini
     *
     * Mengembalikan jumlah dan persentase kehadiran siswa hari ini (`present`, `late`, `permission`, `absent`). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Statistik kehadiran hari ini","data":{"total_students":450,"present":{"count":410,"percentage":91.11},"late":{"count":15,"percentage":3.33},"permission":{"count":10,"percentage":2.22},"absent":{"count":15,"percentage":3.33}},"errors":null}
     */
    public function getStatisticsDay()
    {
        try {
            $data = $this->service->getTodayAttendanceSummary();

            return ResponseHelper::success(
                new DashboardTodayAttendanceChartResource($data),
                'Statistik kehadiran hari ini'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Statistik kehadiran bulanan
     *
     * Mengembalikan persentase kehadiran bulanan pada tahun berjalan untuk grafik dashboard. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Statistik kehadiran bulanan","data":[{"month":"January","attendance_percentage":92.5}],"errors":null}
     */
    public function getStatisticsMonthly()
    {
        try {
            $data = $this->service->getMonthlyAttendanceChart();

            return ResponseHelper::success(
                DashboardMonthlyAttendanceChartResource::collection($data),
                'Statistik kehadiran bulanan'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }
}
