<?php

namespace App\Http\Controllers\Api\Homeroom_teacher;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Homeroom_teacher\Dashboard\HomeroomDailyStatsResource;
use App\Http\Resources\Homeroom_teacher\Dashboard\HomeroomRfidLogResource;
use App\Services\Homeroom_Teacher\HomeroomTeacherDashboardService;
use Illuminate\Http\Request;

/**
 * @group Wali Kelas (Homeroom Teacher)
 *
 * Statistik kehadiran harian kelas binaan dan log tap RFID siswa hari ini (`homeroom_teacher`).
 */
class HomeroomTeacherDashboardController extends Controller
{
    protected HomeroomTeacherDashboardService $service;

    public function __construct(HomeroomTeacherDashboardService $service)
    {
        $this->service = $service;
    }

    /**
     * Statistik kehadiran kelas hari ini
     *
     * Menampilkan rekap jumlah kehadiran siswa pada kelas yang diampu wali kelas hari ini. Hanya dapat diakses oleh role `homeroom_teacher`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Statistic attendance today","data":{"date":"2026-01-15","day_name":"Kamis","classroom":"X RPL 1","total_students":32,"count":{"present":29,"late":1,"permission":1,"alpha":1},"attendance_percentage":96.88},"errors":null}
     * @response 404 {"status":false,"message":"Anda tidak memiliki kelas sebagai wali kelas","data":null,"errors":null}
     */
    public function indexStats(Request $request)
    {
        try {
            $data = $this->service->getDailyStats($request->user(), $request);

            return ResponseHelper::success(
                new HomeroomDailyStatsResource($data),
                'Statistic attendance today'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Log tap RFID siswa kelas hari ini
     *
     * Menampilkan daftar siswa kelas binaan yang melakukan tap RFID hari ini beserta waktu check-in dan check-out. Hanya dapat diakses oleh role `homeroom_teacher`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"RFID logs today","data":[{"student_name":"Ahmad Fauzi","nisn":"0081234567","checkin_time":"06:55:00","checkout_time":"15:05:00"}],"errors":null}
     * @response 404 {"status":false,"message":"Anda tidak memiliki kelas sebagai wali kelas","data":null,"errors":null}
     */
    public function rfidLogs(Request $request)
    {
        try {
            $data = $this->service->getTodaysRfidLog($request->user(), $request);

            return ResponseHelper::success(
                HomeroomRfidLogResource::collection($data),
                'RFID logs today'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }
}
