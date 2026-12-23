<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\CrossCheckAttendanceRequest;
use App\Http\Requests\Teacher\GetCrossCheckDataRequest;
use App\Http\Resources\Teacher\TeacherClassroomResource;
use App\Http\Resources\Teacher\TeacherCrossCheckDataResource;
use App\Http\Resources\Teacher\TeacherScheduleResource;
use App\Services\Teacher\TeacherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Guru Pengajar
 *
 * Jadwal mengajar guru serta form dan submit cross-check absensi siswa per jam pelajaran (`teacher`).
 */
class TeachersController extends Controller
{
    private TeacherService $teacherService;

    public function __construct(TeacherService $teacherService)
    {
        $this->teacherService = $teacherService;
    }

    /**
     * Jadwal mengajar hari ini
     *
     * Menampilkan daftar jadwal mengajar guru yang login pada hari ini beserta status cross-check. Hanya dapat diakses oleh role `teacher`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Jadwal mengajar hari ini berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000140","day":{"value":"monday","label":"Senin"},"lesson_order":1,"time":"07:00 - 07:45","lesson_hour":{"id":"9d6f4b12-0000-4000-8000-000000000130","name":"Jam ke - 1","is_lesson":true},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"subject":{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Matematika"},"has_cross_checked":false,"can_cross_check":true}],"errors":null}
     */
    public function getTodaySchedule(Request $request): JsonResponse
    {
        try {
            $schedules = $this->teacherService->getTodaySchedule($request->user(), $request);

            return ResponseHelper::success(
                TeacherScheduleResource::collection($schedules),
                'Jadwal mengajar hari ini berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Jadwal mengajar per hari
     *
     * Menampilkan jadwal mengajar guru pada hari kerja tertentu (`monday` sampai `friday`). Hanya dapat diakses oleh role `teacher`.
     *
     * @authenticated
     *
     * @urlParam day string required Nama hari kerja (`monday`, `tuesday`, `wednesday`, `thursday`, `friday`). Example: monday
     *
     * @response 200 {"status":true,"message":"Jadwal mengajar berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000140","day":{"value":"monday","label":"Senin"},"lesson_order":1,"time":"07:00 - 07:45","lesson_hour":{"id":"9d6f4b12-0000-4000-8000-000000000130","name":"Jam ke - 1","is_lesson":true},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"subject":{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Matematika"},"has_cross_checked":false,"can_cross_check":true}],"errors":null}
     * @response 400 {"status":false,"message":"Invalid day. Use: monday, tuesday, wednesday, thursday, or friday","data":null,"errors":null}
     */
    public function getScheduleByDay(Request $request, string $day): JsonResponse
    {
        try {
            $schedules = $this->teacherService->getScheduleByDay($request->user(), $request, $day);

            return ResponseHelper::success(
                TeacherScheduleResource::collection($schedules),
                'Jadwal mengajar berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Daftar kelas mengajar hari ini
     *
     * Menampilkan daftar kelas yang diajar guru pada hari ini beserta rentang jam pelajaran dan status cross-check. Hanya dapat diakses oleh role `teacher`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Daftar kelas mengajar hari ini berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1","school_year":"2025/2026","day":{"value":"monday","label":"Senin"},"homeroom_teacher":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso"},"lesson":{"order":2,"order_display":"1 - 2","date":"2026-01-15"},"has_cross_checked":false,"students":{"total":32}}],"errors":null}
     */
    public function getTodayClassrooms(Request $request): JsonResponse
    {
        try {
            $classrooms = $this->teacherService->getTodayClassrooms($request->user(), $request);

            return ResponseHelper::success(
                TeacherClassroomResource::collection($classrooms),
                'Daftar kelas mengajar hari ini berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Daftar kelas mengajar per hari
     *
     * Menampilkan daftar kelas yang diajar guru pada hari kerja tertentu (`monday` sampai `friday`). Hanya dapat diakses oleh role `teacher`.
     *
     * @authenticated
     *
     * @urlParam day string required Nama hari kerja (`monday`, `tuesday`, `wednesday`, `thursday`, `friday`). Example: monday
     *
     * @response 200 {"status":true,"message":"Daftar kelas mengajar berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1","school_year":"2025/2026","day":{"value":"monday","label":"Senin"},"homeroom_teacher":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso"},"lesson":{"order":2,"order_display":"1 - 2","date":"2026-01-15"},"has_cross_checked":false,"students":{"total":32}}],"errors":null}
     * @response 400 {"status":false,"message":"Invalid day. Use: monday, tuesday, wednesday, thursday, or friday","data":null,"errors":null}
     */
    public function getClassroomsByDay(Request $request, string $day): JsonResponse
    {
        try {
            $classrooms = $this->teacherService->getClassroomsByDay($request->user(), $request, $day);

            return ResponseHelper::success(
                TeacherClassroomResource::collection($classrooms),
                'Daftar kelas mengajar berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Ambil form cross-check absensi kelas
     *
     * Mengambil data kelas, jadwal mengajar, status submit, dan daftar siswa beserta status tap RFID/absensi saat ini. Hanya dapat diakses oleh role `teacher`.
     *
     * @authenticated
     *
     * @queryParam classroom_id string required UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     * @queryParam date string required Tanggal (format `Y-m-d`). Example: 2026-01-15
     * @queryParam lesson_order integer required Urutan jam pelajaran. Example: 1
     * @queryParam search string optional Filter nama atau NISN siswa (maks. 100 karakter). Example: Ahmad
     * @queryParam limit integer optional Jumlah siswa per halaman (1–50, default: 20). Example: 20
     *
     * @response 200 {"status":true,"message":"Data absensi kelas berhasil diambil","data":{"date":"2026-01-15","lesson_order":1,"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1","level":"X","major":"RPL","school_year":"2025/2026","homeroom_teacher":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso"}},"lesson_schedule":{"id":"9d6f4b12-0000-4000-8000-000000000140","day":"monday","day_label":"Senin","subject":{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Matematika"},"teacher":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso"},"lesson_hour":{"id":"9d6f4b12-0000-4000-8000-000000000130","start_time":"07:00:00","end_time":"07:45:00","name":"Jam ke - 1"}},"submission_status":{"has_submitted":false,"submitted_at":null,"can_resubmit":true},"students":[{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","nisn":"0081234567","is_locked":false,"attendance_status":{"code":null,"label":"Belum Absen","is_final":false,"proof":null},"arrival_info":{"status":"hadir","checkin_time":"06:55:00","checkout_time":null}}],"pagination":{"current_page":1,"last_page":1,"per_page":20,"total":1}},"errors":null}
     * @response 404 {"status":false,"message":"Jadwal mengajar tidak ditemukan","data":null,"errors":null}
     */
    public function getAttendanceForm(GetCrossCheckDataRequest $request): JsonResponse
    {
        try {
            $data = $this->teacherService->getCrossCheckData($request->user(), $request);

            return ResponseHelper::success(
                new TeacherCrossCheckDataResource($data),
                'Data absensi kelas berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Submit cross-check absensi kelas
     *
     * Menyimpan hasil cross-check absensi siswa oleh guru untuk seluruh jam pelajaran guru tersebut di kelas dan tanggal terkait (melewati siswa yang absensinya terkunci oleh izin BK). Hanya dapat diakses oleh role `teacher`.
     *
     * @authenticated
     *
     * @bodyParam classroom_id string required UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     * @bodyParam lesson_schedule_id string required UUID jadwal pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000140
     * @bodyParam subject_id string required UUID mata pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000090
     * @bodyParam date string required Tanggal (format `Y-m-d`). Example: 2026-01-15
     * @bodyParam lesson_order integer required Urutan jam pelajaran (min. 1). Example: 1
     * @bodyParam attendances object[] required Daftar status kehadiran siswa (minimal 1 item).
     * @bodyParam attendances[].student_id string required UUID siswa. Example: 9d6f4b12-0000-4000-8000-000000000041
     * @bodyParam attendances[].status string required Status kehadiran (`hadir`, `terlambat`, `izin`, `sakit`, `alpha`). Example: hadir
     *
     * @response 201 {"status":true,"message":"Absensi berhasil disimpan","data":[{"id":"9d6f4b12-0000-4000-8000-000000000160","student_id":"9d6f4b12-0000-4000-8000-000000000041","date":"2026-01-15","lesson_order":1,"attendance_type":"cross_check","status":"hadir","proof":"class","is_final":true}],"errors":null}
     */
    public function submitAttendance(CrossCheckAttendanceRequest $request): JsonResponse
    {
        try {
            $result = $this->teacherService->submitCrossCheck($request->user(), $request);

            return ResponseHelper::success(
                $result,
                'Absensi berhasil disimpan',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }
}
