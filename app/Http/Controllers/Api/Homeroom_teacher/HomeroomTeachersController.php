<?php

namespace App\Http\Controllers\Api\Homeroom_teacher;

use App\Exports\AttendanceRecapExport;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Homeroom_teacher\AttendanceRecapRequest;
use App\Http\Requests\Homeroom_teacher\StudentAttendanceListRequest;
use App\Http\Resources\Homeroom_teacher\StudentAttendanceListResource;
use App\Http\Resources\Homeroom_teacher\SummaryClassResource;
use App\Services\Homeroom_Teacher\HomeroomTeacherService;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * @group Wali Kelas (Homeroom Teacher)
 *
 * Informasi header kelas, daftar kehadiran siswa harian, dan ekspor Excel rekap kehadiran kelas (`homeroom_teacher`).
 */
class HomeroomTeachersController extends Controller
{
    private HomeroomTeacherService $service;

    public function __construct(HomeroomTeacherService $service)
    {
        $this->service = $service;
    }

    /**
     * Header informasi kelas binaan
     *
     * Mengembalikan informasi kelas yang diampu oleh wali kelas yang login. Hanya dapat diakses oleh role `homeroom_teacher`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Header kelas berhasil diambil","data":{"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"tahun_ajaran":"2025/2026","total_students":32},"errors":null}
     * @response 404 {"status":false,"message":"Anda tidak memiliki kelas sebagai wali kelas","data":null,"errors":null}
     */
    public function getHeaderClass()
    {
        try {
            $teacher = auth()->user();
            $data = $this->service->getClassroomHeader($teacher);

            return ResponseHelper::success(
                new SummaryClassResource($data),
                'Header kelas berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Daftar kehadiran harian siswa kelas
     *
     * Menampilkan daftar siswa di kelas binaan beserta status kehadiran pada tanggal tertentu dengan filter pencarian, status, dan paginasi. Hanya dapat diakses oleh role `homeroom_teacher`.
     *
     * @authenticated
     *
     * @queryParam date string optional Tanggal kehadiran (format `Y-m-d`, <= hari ini, default: hari ini). Example: 2026-01-15
     * @queryParam search string optional Filter nama atau NISN siswa (maks. 255 karakter). Example: Ahmad
     * @queryParam status string optional Filter status (`hadir`, `terlambat`, `alpha`, `izin`, `sakit`). Example: hadir
     * @queryParam per_page integer optional Jumlah item per halaman (1–100, default: 10). Example: 10
     * @queryParam page integer optional Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"Daftar kehadiran siswa berhasil diambil","data":{"students":[{"student_image":"http://localhost/storage/default_image/student-boy.png","student_name":"Ahmad Fauzi","nisn":"0081234567","status":"hadir","date":"2026-01-15"}],"pagination":{"current_page":1,"per_page":10,"total":32,"last_page":4}},"errors":null}
     * @response 404 {"status":false,"message":"Anda tidak memiliki kelas sebagai wali kelas","data":null,"errors":null}
     */
    public function getStudentAttendanceList(StudentAttendanceListRequest $request)
    {
        try {
            $data = $this->service->getDailyAttendance($request->user(), $request);

            return ResponseHelper::success([
                'students' => StudentAttendanceListResource::collection($data['students']),
                'pagination' => $data['pagination'],
            ], 'Daftar kehadiran siswa berhasil diambil');
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Unduh rekap absensi kelas (Excel)
     *
     * Menghasilkan dan mengunduh file Excel `.xlsx` (`rekap-absensi-{slug_kelas}-{tanggal}.xlsx`, nama kelas disanitasi dengan `Str::slug`) untuk kelas binaan pada tanggal tertentu. Hanya dapat diakses oleh role `homeroom_teacher`.
     *
     * @authenticated
     *
     * @queryParam date string optional Tanggal rekap (format `Y-m-d`, <= hari ini, default: hari ini). Example: 2026-01-15
     * @queryParam status string optional Filter status kehadiran (`hadir`, `terlambat`, `alpha`, `izin`, `sakit`). Example: hadir
     *
     * @response 200 scenario="File Excel (.xlsx)" Binary Excel download (application/vnd.openxmlformats-officedocument.spreadsheetml.sheet)
     * @response 404 {"status":false,"message":"Anda tidak memiliki kelas sebagai wali kelas","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Form validation errors","errors":{"date":["Tanggal tidak boleh melebihi hari ini"]}}
     */
    public function generateAttendanceRecap(AttendanceRecapRequest $request)
    {
        try {
            $recap = $this->service->generateAttendanceRecap($request->user(), $request);

            if (class_exists(Excel::class)) {
                $export = new AttendanceRecapExport($recap);
                $classroomSlug = Str::slug($recap['classroom']['name'] ?? '') ?: 'kelas';
                $filename = 'rekap-absensi-'.$classroomSlug.'-'.$recap['date'].'.xlsx';

                return Excel::download($export, $filename);
            }

            return ResponseHelper::success($recap, 'Rekap absensi berhasil dibuat');
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }
}
