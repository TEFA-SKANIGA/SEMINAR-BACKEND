<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\StoreAttendanceRuleRequest;
use App\Http\Requests\Operator\UpdateAttendanceRuleByDayRequest;
use App\Http\Resources\Operator\AttendanceRuleAllResource;
use App\Http\Resources\Operator\AttendanceRuleResource;
use App\Services\Operator\AttendanceRuleService;

/**
 * @group Operator - Aturan Absensi & RFID
 *
 * Pengelolaan aturan jam masuk/pulang dan hari libur absensi harian.
 */
class AttendanceRuleController extends Controller
{
    private AttendanceRuleService $attendanceRuleService;

    public function __construct(AttendanceRuleService $attendanceRuleService)
    {
        $this->attendanceRuleService = $attendanceRuleService;
    }

    /**
     * Ambil seluruh aturan jam absensi (Publik)
     *
     * Mengembalikan daftar aturan jam check-in dan check-out seluruh hari untuk kebutuhan perangkat/mesin RFID.
     *
     * @group Publik & Mesin RFID
     *
     * @unauthenticated
     *
     * @response 200 {"status":true,"message":"Data List aturan kehadiran berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000030","day":"monday","checkin_start":"06:00:00","checkin_end":"07:15:00","checkout_start":"15:00:00","checkout_end":"17:00:00","is_holiday":false}],"errors":null}
     */
    public function index()
    {
        try {
            $data = $this->attendanceRuleService->index();

            return ResponseHelper::success(
                AttendanceRuleAllResource::collection($data),
                'Data List aturan kehadiran berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('List data aturan kehadiran gagal diambil');
        }
    }

    /**
     * Buat aturan absensi harian
     *
     * Menyimpan aturan jam absensi untuk satu hari tertentu. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam day string required Nama hari (`monday`, `tuesday`, `wednesday`, `thursday`, `friday`, `saturday`, `sunday`). Example: monday
     * @bodyParam is_holiday boolean optional Penanda hari libur (`true` atau `false`). Example: false
     * @bodyParam checkin_start string nullable Jam mulai check-in (`HH:MM`, wajib jika `is_holiday=false`). Example: 06:00
     * @bodyParam checkin_end string nullable Jam akhir check-in (`HH:MM`, setelah `checkin_start`). Example: 07:15
     * @bodyParam checkout_start string nullable Jam mulai check-out (`HH:MM`, setelah `checkin_end`). Example: 15:00
     * @bodyParam checkout_end string nullable Jam akhir check-out (`HH:MM`, setelah `checkout_start`). Example: 17:00
     *
     * @response 201 {"status":true,"message":"Data aturan kehadiran berhasil disimpan","data":{"id":"9d6f4b12-0000-4000-8000-000000000030","day":{"value":"monday","label":"Senin"},"checkin_start":"06:00:00","checkin_end":"07:15:00","checkout_start":"15:00:00","checkout_end":"17:00:00","is_holiday":false},"errors":null}
     * @response 409 {"status":false,"message":"Aturan kehadiran untuk hari tersebut sudah ada","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Waktu mulai check-out harus setelah waktu akhir check-in","data":null,"errors":null}
     */
    public function store(StoreAttendanceRuleRequest $request)
    {
        try {
            $data = $this->attendanceRuleService->store($request);

            return ResponseHelper::success(
                new AttendanceRuleResource($data),
                'Data aturan kehadiran berhasil disimpan',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Perbarui aturan absensi per hari
     *
     * Memperbarui aturan jam check-in/check-out atau status libur berdasarkan nama hari. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam day string required Nama hari (`monday`..`sunday`). Example: monday
     *
     * @bodyParam is_holiday boolean optional Penanda hari libur (`true` atau `false`). Example: false
     * @bodyParam checkin_start string nullable Jam mulai check-in (`HH:MM`, wajib jika `is_holiday=false`). Example: 06:15
     * @bodyParam checkin_end string nullable Jam akhir check-in (`HH:MM`, setelah `checkin_start`). Example: 07:30
     * @bodyParam checkout_start string nullable Jam mulai check-out (`HH:MM`, setelah `checkin_end`). Example: 15:00
     * @bodyParam checkout_end string nullable Jam akhir check-out (`HH:MM`, setelah `checkout_start`). Example: 17:00
     *
     * @response 200 {"status":true,"message":"Data aturan kehadiran berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000030","day":{"value":"monday","label":"Senin"},"checkin_start":"06:15:00","checkin_end":"07:30:00","checkout_start":"15:00:00","checkout_end":"17:00:00","is_holiday":false},"errors":null}
     * @response 404 {"status":false,"message":"Aturan kehadiran untuk hari tersebut tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Semua field waktu harus diisi ketika bukan hari libur","data":null,"errors":null}
     */
    public function updateByDay(UpdateAttendanceRuleByDayRequest $request, string $day)
    {
        try {
            $data = $this->attendanceRuleService->updateByDay($request, $day);

            return ResponseHelper::success(
                new AttendanceRuleResource($data),
                'Data aturan kehadiran berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Detail aturan absensi per hari
     *
     * Mengambil aturan jam absensi berdasarkan nama hari. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam day string required Nama hari (`monday`..`sunday`). Example: monday
     *
     * @response 200 {"status":true,"message":"Data aturan kehadiran berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000030","day":{"value":"monday","label":"Senin"},"checkin_start":"06:00:00","checkin_end":"07:15:00","checkout_start":"15:00:00","checkout_end":"17:00:00","is_holiday":false},"errors":null}
     * @response 404 {"status":false,"message":"Aturan kehadiran untuk hari tersebut tidak ditemukan","data":null,"errors":null}
     */
    public function getByDay(string $day)
    {
        try {
            $data = $this->attendanceRuleService->getByDay($day);

            return ResponseHelper::success(
                new AttendanceRuleResource($data),
                'Data aturan kehadiran berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('Aturan kehadiran untuk hari tersebut tidak ditemukan');
        }
    }
}
