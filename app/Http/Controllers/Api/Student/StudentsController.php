<?php

namespace App\Http\Controllers\Api\Student;

use App\Enums\PermissionStatusEnum;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAttendancePermissionRequest;
use App\Http\Requests\Student\StudentPermissionFilterRequest;
use App\Http\Resources\AttendancePermissionDetailResource;
use App\Http\Resources\AttendancePermissionPendingResource;
use App\Http\Resources\AttendancePermissionResource;
use App\Http\Resources\Student\StudentAttendanceHistoryResource;
use App\Http\Resources\Student\StudentClassroomInfoResource;
use App\Http\Resources\Student\StudentLessonScheduleResource;
use App\Services\AttendancePermissionService;
use App\Services\Student\StudentService;
use Illuminate\Http\Request;

/**
 * @group Siswa
 *
 * Pengajuan izin siswa, informasi kelas, riwayat absensi RFID, dan jadwal pelajaran siswa (`student`).
 */
class StudentsController extends Controller
{
    private StudentService $studentService;

    private AttendancePermissionService $attendancePermissionService;

    public function __construct(StudentService $studentService, AttendancePermissionService $attendancePermissionService)
    {
        $this->studentService = $studentService;
        $this->attendancePermissionService = $attendancePermissionService;
    }

    /**
     * Daftar pengajuan izin siswa
     *
     * Menampilkan daftar pengajuan izin siswa yang login dengan filter status dan rentang tanggal. Paginasi kondisional: default **15** item/halaman tanpa filter `status` (atau jika `status` tidak valid), **3** item/halaman untuk `status=pending`, dan **5** item/halaman untuk `status=approved`/`rejected`. Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @queryParam status string Filter status izin (`pending`, `approved`, `rejected`; nilai tidak valid diabaikan). Example: approved
     * @queryParam start_date string Filter tanggal mulai minimal (YYYY-MM-DD). Example: 2026-01-01
     * @queryParam end_date string Filter tanggal selesai maksimal (YYYY-MM-DD). Example: 2026-01-31
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"Data izin berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000150","student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","image":"http://localhost/storage/default_image/student-boy.png"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Jan-2026","end":"16-Jan-2026"},"counselor":{"id":"9d6f4b12-0000-4000-8000-000000000112","name":"Guru BK","verified_at":"15-Jan-2026"},"status":{"value":"approved","label":"Disetujui"},"reason":"Demam tinggi dan perlu istirahat di rumah."}],"errors":null,"meta":{"current_page":1,"per_page":5,"total":1,"last_page":1}}
     */
    public function index(StudentPermissionFilterRequest $request)
    {
        try {
            $data = $this->attendancePermissionService->studentIndex($request->user(), $request);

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
     * Ajukan izin kehadiran
     *
     * Mengajukan permohonan izin (`sick`, `permission`, `dispensation`) beserta bukti opsional (`multipart/form-data`). Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @bodyParam type string required Jenis izin (`sick`, `permission`, `dispensation`). Example: sick
     * @bodyParam start_date string required Tanggal mulai (>= hari ini, YYYY-MM-DD). Example: 2026-12-15
     * @bodyParam end_date string required Tanggal selesai (>= start_date, YYYY-MM-DD). Example: 2026-12-16
     * @bodyParam reason string required Alasan izin (10–500 karakter). Example: Sakit demam dan harus beristirahat sesuai saran dokter.
     * @bodyParam proof file nullable Bukti pendukung (jpg, jpeg, png, pdf; maks. 2MB).
     *
     * @response 201 {"status":true,"message":"Izin berhasil diajukan","data":{"id":"9d6f4b12-0000-4000-8000-000000000150","proof":"http://localhost/storage/proof/surat.jpg","student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","image":"http://localhost/storage/default_image/student-boy.png"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Dec-2026","end":"16-Dec-2026"},"counselor":{"message":"Menunggu verifikasi oleh konselor","status":"pending"},"status":{"value":"pending","label":"Menunggu"},"reason":"Sakit demam dan harus beristirahat sesuai saran dokter."},"errors":null}
     */
    public function store(StoreAttendancePermissionRequest $request)
    {
        try {
            $data = $this->attendancePermissionService->store($request->user(), $request);

            return ResponseHelper::success(
                new AttendancePermissionDetailResource($data),
                'Izin berhasil diajukan',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Detail pengajuan izin siswa
     *
     * Menampilkan detail satu pengajuan izin berdasarkan ID. Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @urlParam attendance_permission string required UUID pengajuan izin. Example: 9d6f4b12-0000-4000-8000-000000000150
     *
     * @response 200 {"status":true,"message":"Detail izin berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000150","proof":"http://localhost/storage/proof/surat.jpg","student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","image":"http://localhost/storage/default_image/student-boy.png"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Dec-2026","end":"16-Dec-2026"},"counselor":{"message":"Menunggu verifikasi oleh konselor","status":"pending"},"status":{"value":"pending","label":"Menunggu"},"reason":"Sakit demam dan harus beristirahat sesuai saran dokter."},"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     */
    public function show(Request $request, string $id)
    {
        try {
            $data = $this->attendancePermissionService->showForStudent($request->user(), $id);

            return ResponseHelper::success(
                new AttendancePermissionDetailResource($data),
                'Detail izin berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 404);
        }
    }

    /**
     * Batalkan pengajuan izin siswa
     *
     * Menghapus pengajuan izin milik siswa yang statusnya masih `pending`. Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @urlParam attendance_permission string required UUID pengajuan izin. Example: 9d6f4b12-0000-4000-8000-000000000150
     *
     * @response 200 {"status":true,"message":"Izin berhasil dihapus","data":null,"errors":null}
     * @response 404 {"status":false,"message":"Data izin tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Izin yang sudah diproses tidak dapat dihapus","data":null,"errors":{"student":["Izin yang sudah diproses tidak dapat dihapus"]}}
     */
    public function destroy(string $id, Request $request)
    {
        try {
            $this->attendancePermissionService->delete($id, $request->user());

            return ResponseHelper::success(
                null,
                'Izin berhasil dihapus'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Daftar izin berstatus pending
     *
     * Menampilkan pengajuan izin milik siswa login yang masih menunggu verifikasi (`pending`, 3 item per halaman). Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"Data izin pending berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000150","student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"date":{"start":"15-Dec-2026","end":"16-Dec-2026"},"type":{"value":"sick","label":"Sakit"},"status":{"value":"pending","label":"Menunggu"},"reason":"Sakit demam dan harus beristirahat sesuai saran dokter."}],"errors":null,"meta":{"current_page":1,"per_page":3,"total":1,"last_page":1}}
     */
    public function pending(StudentPermissionFilterRequest $request)
    {
        try {
            // Ensure query bag carries pending status so studentIndex filters correctly
            $request->query->set('status', PermissionStatusEnum::PENDING->value);
            $data = $this->attendancePermissionService->studentIndex($request->user(), $request);

            return ResponseHelper::pagination(
                $data,
                AttendancePermissionPendingResource::class,
                'Data izin pending berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Informasi kelas & teman sekelas siswa
     *
     * Mengembalikan info kelas aktif, wali kelas, dan daftar teman sekelas (12 siswa per halaman). Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @queryParam page integer Nomor halaman daftar teman sekelas. Example: 1
     *
     * @response 200 {"status":true,"message":"Informasi kelas berhasil diambil","data":{"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1","school_year":"2025/2026","homeroom_teacher":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso","image":"http://localhost/storage/default_image/teacher-boy.png"},"total_students":32},"classmates":{"Students":[{"id":"9d6f4b12-0000-4000-8000-000000000042","name":"Siti Aminah","image":"http://localhost/storage/default_image/student-girl.png"}],"pagination":{"current_page":1,"per_page":12,"total":31,"last_page":3,"from":1,"to":12}}},"errors":null}
     * @response 404 {"status":false,"message":"Student is not assigned to any active classroom","data":null,"errors":null}
     */
    public function getStudentClassroom(Request $request)
    {
        try {
            $data = $this->studentService->getClassroomInfo($request->user(), $request);

            return ResponseHelper::success(
                new StudentClassroomInfoResource($data),
                'Informasi kelas berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Riwayat absensi RFID siswa
     *
     * Mengembalikan riwayat absensi harian siswa (10 item per halaman) dengan jam check-in dan check-out. Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"Riwayat absensi berhasil diambil","data":[{"day":{"value":"monday","label":"Senin"},"date":"2026-01-15","status":{"value":"hadir","label":"Hadir"},"check_in":"06:55","check_out":"15:10"}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}
     */
    public function getStudentHistory(Request $request)
    {
        try {
            $data = $this->studentService->getStudentHistory($request->user(), $request);

            return ResponseHelper::pagination(
                $data,
                StudentAttendanceHistoryResource::class,
                'Riwayat absensi berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Jadwal pelajaran siswa per hari
     *
     * Menampilkan jadwal pelajaran kelas aktif siswa pada hari tertentu. Hanya dapat diakses oleh role `student`.
     *
     * @authenticated
     *
     * @urlParam day string required Nama hari (`monday`..`sunday`). Example: monday
     *
     * @response 200 {"status":true,"message":"Jadwal pelajaran berhasil diambil","data":{"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"day":{"value":"monday","label":"Senin"},"schedules":[{"id":"9d6f4b12-0000-4000-8000-000000000140","lesson_hour":{"name":"Jam ke - 1","time":"07:00 - 07:45"},"subject":"Matematika","teacher":"Budi Santoso"}]},"errors":null}
     */
    public function getStudentSchedule(Request $request, string $day)
    {
        try {
            $data = $this->studentService->getStudentScheduleByDay($request->user(), $request, $day);

            return ResponseHelper::success(
                new StudentLessonScheduleResource($data),
                'Jadwal pelajaran berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }
}
