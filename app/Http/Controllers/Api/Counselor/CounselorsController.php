<?php

namespace App\Http\Controllers\Api\Counselor;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Counselor\CounselorPermissionFilterRequest;
use App\Http\Requests\Counselor\GlobalAttendanceRequest;
use App\Http\Requests\Counselor\MonthlyStatsRequest;
use App\Http\Resources\AttendancePermissionDetailResource;
use App\Http\Resources\AttendancePermissionResource;
use App\Http\Resources\Counselor\AttendanceGlobalResource;
use App\Http\Resources\Counselor\AttendanceMonitoringResource;
use App\Http\Resources\Counselor\AttendanceMonthlyResource;
use App\Services\AttendancePermissionService;
use App\Services\Counselor\CounselorService;
use Illuminate\Http\Request;

/**
 * @group Guru BK (Counselor)
 *
 * Validasi pengajuan izin siswa serta monitoring dan statistik kehadiran global (`counselor`).
 */
class CounselorsController extends Controller
{
    private CounselorService $counselorService;

    private AttendancePermissionService $attendancePermissionService;

    public function __construct(CounselorService $counselorService, AttendancePermissionService $attendancePermissionService)
    {
        $this->counselorService = $counselorService;
        $this->attendancePermissionService = $attendancePermissionService;
    }

    /**
     * Daftar semua pengajuan izin siswa
     *
     * Menampilkan seluruh pengajuan izin siswa dengan paginasi (10 item/halaman) serta filter nama, kelas, tipe, dan status. Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @queryParam search string Filter nama siswa. Example: Ahmad
     * @queryParam classroom string Filter nama kelas (bisa beberapa dipisah koma). Example: X RPL 1
     * @queryParam type string Filter jenis izin (`sick`, `permission`, `dispensation`). Example: sick
     * @queryParam status string Filter status izin (`pending`, `approved`, `rejected`). Example: pending
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"Data izin berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000150","student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","image":"http://localhost/storage/default_image/student-boy.png"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Jan-2026","end":"16-Jan-2026"},"counselor":{"message":"Menunggu verifikasi oleh konselor","status":"pending"},"status":{"value":"pending","label":"Menunggu"},"reason":"Demam tinggi."}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}
     */
    public function index(CounselorPermissionFilterRequest $request)
    {
        try {
            $data = $this->attendancePermissionService->counselorIndex($request->user(), $request);

            return ResponseHelper::pagination(
                $data,
                AttendancePermissionResource::class,
                'Data izin berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Detail pengajuan izin (BK)
     *
     * Menampilkan detail lengkap pengajuan izin siswa termasuk URL bukti dokumen. Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @urlParam attendance_permission string required UUID pengajuan izin. Example: 9d6f4b12-0000-4000-8000-000000000150
     *
     * @response 200 {"status":true,"message":"Detail izin berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000150","proof":"http://localhost/storage/proof/surat.jpg","student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","image":"http://localhost/storage/default_image/student-boy.png"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Jan-2026","end":"16-Jan-2026"},"counselor":{"message":"Menunggu verifikasi oleh konselor","status":"pending"},"status":{"value":"pending","label":"Menunggu"},"reason":"Demam tinggi."},"errors":null}
     */
    public function show(string $id)
    {
        try {
            $data = $this->attendancePermissionService->show($id);

            return ResponseHelper::success(
                new AttendancePermissionDetailResource($data),
                'Detail izin berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 404);
        }
    }

    /**
     * Daftar izin menunggu validasi
     *
     * Menampilkan daftar pengajuan izin berstatus `pending` (5 item/halaman). Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"Data izin pending berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000150","student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","image":"http://localhost/storage/default_image/student-boy.png"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Jan-2026","end":"16-Jan-2026"},"counselor":{"message":"Menunggu verifikasi oleh konselor","status":"pending"},"status":{"value":"pending","label":"Menunggu"},"reason":"Demam tinggi."}],"errors":null,"meta":{"current_page":1,"per_page":5,"total":1,"last_page":1}}
     */
    public function pending(Request $request)
    {
        try {
            $data = $this->attendancePermissionService->getPending($request->user(), $request);

            return ResponseHelper::pagination(
                $data,
                AttendancePermissionResource::class,
                'Data izin pending berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Setujui pengajuan izin
     *
     * Mengubah status izin menjadi `approved` dan mengunci absensi siswa pada rentang tanggal izin. Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @urlParam id string required UUID pengajuan izin. Example: 9d6f4b12-0000-4000-8000-000000000150
     *
     * @response 200 {"status":true,"message":"Izin berhasil disetujui","data":{"id":"9d6f4b12-0000-4000-8000-000000000150","student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","image":"http://localhost/storage/default_image/student-boy.png"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Jan-2026","end":"16-Jan-2026"},"counselor":{"id":"9d6f4b12-0000-4000-8000-000000000112","name":"Guru BK","verified_at":"15-Jan-2026"},"status":{"value":"approved","label":"Disetujui"},"reason":"Demam tinggi."},"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Izin ini sudah sdiproses sebelumnya","data":null,"errors":{"student":["Izin ini sudah sdiproses sebelumnya"]}}
     */
    public function approve(string $id, Request $request)
    {
        try {
            $data = $this->attendancePermissionService->approve($id, $request->user());

            return ResponseHelper::success(
                new AttendancePermissionResource($data),
                'Izin berhasil disetujui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Tolak pengajuan izin
     *
     * Mengubah status izin menjadi `rejected` beserta catatan verifikator dan timestamp. Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @urlParam id string required UUID pengajuan izin. Example: 9d6f4b12-0000-4000-8000-000000000150
     *
     * @response 200 {"status":true,"message":"Izin berhasil ditolak","data":{"id":"9d6f4b12-0000-4000-8000-000000000150","student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","image":"http://localhost/storage/default_image/student-boy.png"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Jan-2026","end":"16-Jan-2026"},"counselor":{"id":"9d6f4b12-0000-4000-8000-000000000112","name":"Guru BK","verified_at":"15-Jan-2026"},"status":{"value":"rejected","label":"Ditolak"},"reason":"Demam tinggi."},"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Izin ini sudah sdiproses sebelumnya","data":null,"errors":{"student":["Izin ini sudah sdiproses sebelumnya"]}}
     */
    public function reject(string $id, Request $request)
    {
        try {
            $data = $this->attendancePermissionService->reject($id, $request->user());

            return ResponseHelper::success(
                new AttendancePermissionResource($data),
                'Izin berhasil ditolak'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Monitoring kehadiran siswa global
     *
     * Menampilkan daftar siswa aktif lintas kelas beserta rekap bulanan (`hadir`, `izin`, `sakit`, `alpha`) dengan filter tanggal/status/pencarian. Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @queryParam date string Tanggal acuan (YYYY-MM-DD, default: hari ini). Example: 2026-01-15
     * @queryParam search string Filter nama atau NISN siswa. Example: Ahmad
     * @queryParam status string Filter status pada tanggal acuan (`hadir`, `terlambat`, `izin`, `sakit`, `alpha`). Example: alpha
     * @queryParam per_page integer Jumlah data per halaman (default: 10). Example: 10
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"Monitoring kehadiran global berhasil diambil","data":{"students":[{"student_name":"Ahmad Fauzi","classroom":"X RPL 1","hadir":18,"izin":1,"sakit":1,"alpha":0}],"pagination":{"current_page":1,"per_page":10,"total":1,"last_page":1}},"errors":null}
     */
    public function attendanceMonitoringGlobal(GlobalAttendanceRequest $request)
    {
        try {
            $data = $this->counselorService->getGlobalDailyAttendance($request);

            return ResponseHelper::success([
                'students' => AttendanceMonitoringResource::collection($data['students']),
                'pagination' => $data['pagination'],
            ], 'Monitoring kehadiran global berhasil diambil');
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Statistik kehadiran global
     *
     * Menampilkan total jumlah dan persentase kehadiran seluruh siswa secara global. Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Statistik kehadiran global berhasil diambil","data":{"counts":{"hadir":4200,"terlambat":150,"izin":120,"alpha":80,"total":4550},"percentages":{"hadir":92.31,"terlambat":3.3,"izin":2.64,"alpha":1.76}},"errors":null}
     */
    public function attendanceGlobalStats()
    {
        try {
            $data = $this->counselorService->getGlobalAttendanceStats();

            return ResponseHelper::success(
                new AttendanceGlobalResource($data),
                'Statistik kehadiran global berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Statistik kehadiran bulanan (BK)
     *
     * Menampilkan statistik kehadiran bulanan (bulan 1–12) seluruh sekolah pada tahun tertentu. Hanya dapat diakses oleh role `counselor`.
     *
     * @authenticated
     *
     * @queryParam year integer Tahun kalender (default: tahun berjalan). Example: 2026
     *
     * @response 200 {"status":true,"message":"Statistik kehadiran bulanan berhasil diambil","data":[{"month":1,"hadir":410,"terlambat":12,"izin":8,"alpha":5}],"errors":null}
     */
    public function attendanceMonthlyStats(MonthlyStatsRequest $request)
    {
        try {
            $data = $this->counselorService->getMonthlyAttendanceStats($request);

            return ResponseHelper::success(
                AttendanceMonthlyResource::collection($data),
                'Statistik kehadiran bulanan berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }
}
