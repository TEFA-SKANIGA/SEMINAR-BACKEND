<?php

namespace App\Http\Controllers\Api\Operator;

use App\Enums\TapStatusEnum;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\LogStudentTapRequest;
use App\Http\Requests\Operator\RfidTapHistoryRequest;
use App\Http\Requests\Operator\TapRfidRequest;
use App\Http\Resources\Operator\LogStudentTapResource;
use App\Http\Resources\Operator\RfidTapHistoryResource;
use App\Http\Resources\Operator\TapResultResource;
use App\Services\Operator\RfidTapService;
use Illuminate\Http\JsonResponse;

/**
 * @group Publik & Mesin RFID
 *
 * Endpoint sinkronisasi tap RFID dari perangkat absensi serta riwayat tap RFID untuk operator.
 */
class RfidTapController extends Controller
{
    private RfidTapService $rfidTapService;

    public function __construct(RfidTapService $rfidTapService)
    {
        $this->rfidTapService = $rfidTapService;
    }

    public function tap(TapRfidRequest $request)
    {
        try {
            $result = $this->rfidTapService->processTap($request);
            $status = ($result['status'] ?? 'invalid') === TapStatusEnum::VALID->value ? 200 : 400;

            return ResponseHelper::success(new TapResultResource($result), $result['message'] ?? 'OK', $status);
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Upload batch tap absensi RFID (Publik)
     *
     * Mengunggah log tap RFID siswa secara batch untuk tanggal tertentu (biasanya dipanggil perangkat/mesin RFID tanpa token auth).
     *
     * @group Publik & Mesin RFID
     *
     * @unauthenticated
     *
     * @bodyParam date string required Tanggal absensi (format tanggal valid, mis. YYYY-MM-DD). Example: 2026-01-15
     * @bodyParam attendances object[] required Daftar log tap RFID (minimal 1 item).
     * @bodyParam attendances[].rfid string required Nomor kartu RFID siswa. Example: 0012345678
     * @bodyParam attendances[].type string required Tipe pengguna (wajib `student`). Example: student
     * @bodyParam attendances[].time string required Waktu tap (format `H:i:s`). Example: 06:55:10
     *
     * @response 200 {"data":{"status":"success","message":"Data absensi berhasil diupload","summary":{"total":1,"saved":1,"skipped":0},"details":[{"rfid":"0012345678","student_name":"Ahmad Fauzi","date":"2026-01-15","time":"06:55:10","type":"checkin","status":"hadir","status_label":"Hadir","result":"upload_created"}]}}
     * @response 422 {"status":false,"message":"Form validation errors","errors":{"date":["Tanggal absensi wajib diisi"]}}
     */
    public function add(LogStudentTapRequest $request): JsonResponse
    {
        try {
            $result = $this->rfidTapService->processBulkUpload(
                $request->validated('attendances'),
                $request->validated('date')
            );

            return (new LogStudentTapResource($result))->response()->setStatusCode(200);
        } catch (\Throwable $e) {
            return ResponseHelper::error($e->getMessage(), $e->getCode() ?: 500);
        }
    }

    /**
     * Riwayat tap RFID (Operator)
     *
     * Menampilkan daftar riwayat absensi tap RFID dengan paginasi dan filter. Hanya dapat diakses oleh role `school_operator`.
     *
     * @group Operator - Aturan Absensi & RFID
     *
     * @authenticated
     *
     * @queryParam per_page integer Jumlah item per halaman (default: 10). Example: 10
     * @queryParam page integer Nomor halaman. Example: 1
     * @queryParam search string Filter nama siswa atau nama kelas. Example: Ahmad
     * @queryParam status string Filter status absensi (`hadir`, `terlambat`, `alpha`, `izin`, `sakit`). Example: hadir
     *
     * @response 200 {"status":true,"message":"History Tap RFID","data":[{"id":"9d6f4b12-0000-4000-8000-000000000010","student_name":"Ahmad Fauzi","classroom":"X-RPL-1","date":"2026-01-15","status":"hadir","status_label":"Hadir","checkin_time":"06:55"}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}
     */
    public function history(RfidTapHistoryRequest $request)
    {
        try {
            $perPage = $request->get('per_page', 10);
            $search = $request->get('search');
            $status = $request->get('status');

            $data = $this->rfidTapService->getHistory($perPage, $search, $status);

            return ResponseHelper::pagination(
                $data,
                RfidTapHistoryResource::class,
                'History Tap RFID'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }
}
