<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\StoreLessonHourRequest;
use App\Http\Requests\Operator\UpdateLessonHourRequest;
use App\Http\Resources\Operator\LessonHourResource;
use App\Services\Operator\LessonHourService;

/**
 * @group Operator - Jam & Jadwal Pelajaran
 *
 * Pengelolaan jam pelajaran dan jam istirahat per hari (`school_operator`).
 */
class LessonHourController extends Controller
{
    private LessonHourService $lessonHourService;

    public function __construct(LessonHourService $lessonHourService)
    {
        $this->lessonHourService = $lessonHourService;
    }

    /**
     * Tambah jam pelajaran/istirahat
     *
     * Menambahkan slot jam pelajaran atau istirahat pada hari tertentu dengan validasi bentrok waktu dan penomoran urutan otomatis. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam day string required Nama hari (`monday`..`sunday`). Example: monday
     * @bodyParam start string required Waktu mulai (`HH:MM`, atau `HH.MM` akan dinormalisasi). Example: 07:00
     * @bodyParam end string required Waktu selesai (`HH:MM`, setelah `start`). Example: 07:45
     * @bodyParam is_lesson boolean required `true` untuk Jam Pelajaran, `false` untuk Istirahat. Example: true
     *
     * @response 201 {"status":true,"message":"Data jam pelajaran berhasil dibuat","data":{"id":"9d6f4b12-0000-4000-8000-000000000130","day":{"value":"monday","label":"Senin"},"name":"Jam ke - 1","start_time":"07:00","end_time":"07:45","time_range":"07:00 - 07:45","is_lesson":true,"order":1,"type_label":"Jam Pelajaran"},"errors":null}
     * @response 422 {"status":false,"message":"Waktu jam pelajaran bertabrakan dengan jam pelajaran lainnya di hari yang sama","data":null,"errors":null}
     */
    public function store(StoreLessonHourRequest $request)
    {
        try {
            $data = $this->lessonHourService->store($request);

            return ResponseHelper::success(
                new LessonHourResource($data),
                'Data jam pelajaran berhasil dibuat',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Perbarui jam pelajaran
     *
     * Memperbarui waktu mulai dan selesai jam pelajaran dengan validasi bentrok waktu. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam lesson_hour string required UUID jam pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000130
     *
     * @bodyParam start string required Waktu mulai (`HH:MM`). Example: 07:15
     * @bodyParam end string required Waktu selesai (`HH:MM`, setelah `start`). Example: 08:00
     *
     * @response 200 {"status":true,"message":"Data jam pelajaran berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000130","day":{"value":"monday","label":"Senin"},"name":"Jam ke - 1","start_time":"07:15","end_time":"08:00","time_range":"07:15 - 08:00","is_lesson":true,"order":1,"type_label":"Jam Pelajaran"},"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Waktu jam pelajaran bertabrakan dengan jam pelajaran lainnya di hari yang sama","data":null,"errors":null}
     */
    public function update(UpdateLessonHourRequest $request, string $id)
    {
        try {
            $data = $this->lessonHourService->update($id, $request);

            return ResponseHelper::success(
                new LessonHourResource($data),
                'Data jam pelajaran berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Hapus jam pelajaran
     *
     * Menghapus jam pelajaran jika belum dipakai pada jadwal pelajaran, lalu mengurutkan ulang slot di hari tersebut. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam lesson_hour string required UUID jam pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000130
     *
     * @response 200 {"status":true,"message":"Data jam pelajaran berhasil dihapus","data":null,"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Tidak dapat menghapus jam pelajaran karena sedang digunakan dalam jadwal","data":null,"errors":null}
     */
    public function destroy(string $id)
    {
        try {
            $this->lessonHourService->delete($id);

            return ResponseHelper::success(
                null,
                'Data jam pelajaran berhasil dihapus'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Daftar jam pelajaran per hari
     *
     * Mengambil seluruh slot jam pelajaran dan istirahat pada hari tertentu. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam day string required Nama hari (`monday`..`sunday`). Example: monday
     *
     * @response 200 {"status":true,"message":"Data jam pelajaran untuk hari monday berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000130","day":{"value":"monday","label":"Senin"},"name":"Jam ke - 1","start_time":"07:00","end_time":"07:45","time_range":"07:00 - 07:45","is_lesson":true,"order":1,"type_label":"Jam Pelajaran"}],"errors":null}
     */
    public function getByDay(string $day)
    {
        try {
            $data = $this->lessonHourService->getByDay($day);

            return ResponseHelper::success(
                LessonHourResource::collection($data),
                'Data jam pelajaran untuk hari '.$day.' berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('Detail data jam pelajaran tidak ditemukan');
        }
    }
}
