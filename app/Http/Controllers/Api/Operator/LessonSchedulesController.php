<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\StoreLessonSchedulesRequest;
use App\Http\Requests\Operator\UpdateLessonSchedulesRequest;
use App\Http\Resources\Operator\LessonScheduleClassroomAndDayResource;
use App\Http\Resources\Operator\LessonScheduleResource;
use App\Services\Operator\LessonScheduleService;

/**
 * @group Operator - Jam & Jadwal Pelajaran
 *
 * Pengelolaan jadwal pelajaran per kelas, guru, mata pelajaran, dan jam pelajaran (`school_operator`).
 */
class LessonSchedulesController extends Controller
{
    private LessonScheduleService $lessonScheduleService;

    public function __construct(LessonScheduleService $lessonScheduleService)
    {
        $this->lessonScheduleService = $lessonScheduleService;
    }

    /**
     * Buat jadwal pelajaran
     *
     * Menambahkan jadwal pelajaran dengan validasi bentrok kelas maupun bentrok jadwal guru pada hari dan jam yang sama. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam classroom_id string required UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     * @bodyParam day string required Nama hari (`monday`..`sunday`). Example: monday
     * @bodyParam subject_id string required UUID mata pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000090
     * @bodyParam teacher_id string required UUID karyawan (guru pengajar). Example: 9d6f4b12-0000-4000-8000-000000000110
     * @bodyParam lesson_hour_id string required UUID jam pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000130
     *
     * @response 201 {"status":true,"message":"Data Jadwal pelajaran berhasil disimpan","data":{"id":"9d6f4b12-0000-4000-8000-000000000140","day":{"value":"monday","label":"Senin"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"lesson_hour":{"id":"9d6f4b12-0000-4000-8000-000000000130","name":"Jam ke - 1","time":"07:00 - 07:45"},"subject":{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Matematika"},"teacher":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso"}},"errors":null}
     * @response 422 {"status":false,"message":"Kelas sudah memiliki jadwal di hari dan jam yang sama.","data":null,"errors":null}
     */
    public function store(StoreLessonSchedulesRequest $request)
    {
        try {
            $data = $this->lessonScheduleService->store($request);

            return ResponseHelper::success(
                new LessonScheduleResource($data),
                'Data Jadwal pelajaran berhasil disimpan',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Perbarui jadwal pelajaran
     *
     * Memperbarui jadwal pelajaran tertentu dengan validasi bentrok kelas dan guru. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam lesson_schedule string required UUID jadwal pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000140
     *
     * @bodyParam classroom_id string sometimes UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     * @bodyParam day string sometimes Nama hari (`monday`..`sunday`). Example: tuesday
     * @bodyParam subject_id string sometimes UUID mata pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000090
     * @bodyParam teacher_id string sometimes UUID guru pengajar. Example: 9d6f4b12-0000-4000-8000-000000000110
     * @bodyParam lesson_hour_id string sometimes UUID jam pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000130
     *
     * @response 200 {"status":true,"message":"Data Jadwal pelajaran berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000140","day":{"value":"tuesday","label":"Selasa"},"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"lesson_hour":{"id":"9d6f4b12-0000-4000-8000-000000000130","name":"Jam ke - 1","time":"07:00 - 07:45"},"subject":{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Matematika"},"teacher":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso"}},"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Guru sudah memiliki jadwal mengajar di hari dan jam yang sama.","data":null,"errors":null}
     */
    public function update(UpdateLessonSchedulesRequest $request, string $id)
    {
        try {
            $data = $this->lessonScheduleService->update($id, $request);

            return ResponseHelper::success(
                new LessonScheduleResource($data),
                'Data Jadwal pelajaran berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Hapus jadwal pelajaran
     *
     * Menghapus jadwal pelajaran berdasarkan ID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam lesson_schedule string required UUID jadwal pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000140
     *
     * @response 200 {"status":true,"message":"Data Jadwal pelajaran berhasil dihapus","data":null,"errors":null}
     */
    public function destroy(string $id)
    {
        try {
            $this->lessonScheduleService->delete($id);

            return ResponseHelper::success(
                null,
                'Data Jadwal pelajaran berhasil dihapus'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Jadwal pelajaran kelas per hari
     *
     * Menampilkan seluruh jadwal pelajaran suatu kelas pada hari tertentu. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam classroomId string required UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     * @urlParam day string required Nama hari (`monday`..`sunday`). Example: monday
     *
     * @response 200 {"status":true,"message":"Data jadwal pelajaran kelas per hari berhasil diambil","data":{"classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1"},"day":{"value":"monday","label":"Senin"},"schedules":[{"id":"9d6f4b12-0000-4000-8000-000000000140","lesson_hour":{"id":"9d6f4b12-0000-4000-8000-000000000130","name":"Jam ke - 1","time":"07:00 - 07:45"},"subject":{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Matematika"},"teacher":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso"}}]},"errors":null}
     */
    public function getLessonScheduleClassroomAndDay(string $classroomId, string $day)
    {
        try {
            $data = $this->lessonScheduleService->getLessonScheduleClassroomAndDay($classroomId, $day);

            return ResponseHelper::success(
                new LessonScheduleClassroomAndDayResource($data),
                'Data jadwal pelajaran kelas per hari berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }
}
