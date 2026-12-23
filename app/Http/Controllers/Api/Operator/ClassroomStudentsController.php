<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\AddStudentToClassroomRequest;
use App\Http\Requests\Operator\ImportClassroomStudentRequest;
use App\Http\Requests\Operator\PromoteClassRequest;
use App\Http\Requests\Operator\SearchWithLimitRequest;
use App\Http\Resources\Operator\AvailableStudentResource;
use App\Http\Resources\Operator\ClassroomStudentsResource;
use App\Http\Resources\Operator\PromotionResource;
use App\Services\Operator\ClassroomStudentsService;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * @group Operator - Kelas & Siswa Kelas
 *
 * Pengelolaan anggota siswa dalam kelas, import Excel siswa kelas, dan kenaikan kelas (`school_operator`).
 */
class ClassroomStudentsController extends Controller
{
    private ClassroomStudentsService $classroomStudentsService;

    public function __construct(ClassroomStudentsService $classroomStudentsService)
    {
        $this->classroomStudentsService = $classroomStudentsService;
    }

    /**
     * Daftar siswa di kelas
     *
     * Menampilkan daftar siswa aktif pada suatu kelas dengan paginasi dan pencarian. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam classroomId string required UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     *
     * @queryParam search string Filter nama atau NISN siswa. Example: Ahmad
     * @queryParam limit integer Jumlah data per halaman (default: 10). Example: 10
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"List data siswa kelas berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000041","image":"http://localhost/storage/default_image/student-boy.png","name":"Ahmad Fauzi","nisn":"0081234567","gender":"male","status":{"value":"active","label":"Aktif"},"rfid":{"id":"9d6f4b12-0000-4000-8000-000000000040","rfid":"0012345678"}}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}
     */
    public function index(SearchWithLimitRequest $request, string $classroomId)
    {
        try {
            $data = $this->classroomStudentsService->getByClassroom($classroomId, $request);

            return ResponseHelper::pagination(
                $data,
                ClassroomStudentsResource::class,
                'List data siswa kelas berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Daftar siswa yang tersedia untuk ditambahkan ke kelas
     *
     * Menampilkan siswa aktif yang belum tergabung di kelas aktif mana pun. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam classroomId string required UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     *
     * @queryParam search string Filter nama atau NISN siswa. Example: Siti
     * @queryParam limit integer Batas jumlah hasil (default: 10). Example: 10
     *
     * @response 200 {"status":true,"message":"Data siswa tersedia berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000042","name":"Siti Aminah"}],"errors":null}
     */
    public function getAvailableStudents(SearchWithLimitRequest $request, string $classroomId)
    {
        try {
            $data = $this->classroomStudentsService->getAvailableStudents($classroomId, $request);

            return ResponseHelper::success(
                AvailableStudentResource::collection($data),
                'Data siswa tersedia berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Tambahkan siswa ke kelas
     *
     * Menambahkan satu atau beberapa siswa ke dalam kelas (siswa tidak boleh sedang aktif di kelas lain). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam classroomId string required UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     *
     * @bodyParam student_ids string[] required Daftar UUID siswa (minimal 1). Example: ["9d6f4b12-0000-4000-8000-000000000042"]
     *
     * @response 200 {"status":true,"message":"Siswa berhasil ditambahkan ke kelas","data":[{"id":"9d6f4b12-0000-4000-8000-000000000042","image":"http://localhost/storage/default_image/student-girl.png","name":"Siti Aminah","nisn":"0081234568","gender":"female","status":{"value":"active","label":"Aktif"},"rfid":{"id":null,"rfid":null,"message":"Siswa belum memiliki kartu RFID"}}],"errors":null}
     */
    public function store(AddStudentToClassroomRequest $request, string $classroomId)
    {
        try {
            $data = $this->classroomStudentsService->addStudents($classroomId, $request->student_ids);

            return ResponseHelper::success(
                ClassroomStudentsResource::collection($data),
                'Siswa berhasil ditambahkan ke kelas'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Keluarkan siswa dari kelas
     *
     * Menonaktifkan keanggotaan siswa dari kelas tertentu dan mengembalikan daftar siswa aktif yang tersisa di kelas tersebut. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam classroomId string required UUID kelas. Example: 9d6f4b12-0000-4000-8000-000000000120
     * @urlParam studentId string required UUID siswa. Example: 9d6f4b12-0000-4000-8000-000000000042
     *
     * @response 200 {"status":true,"message":"Siswa berhasil dihapus dari kelas","data":[],"errors":null}
     */
    public function destroy(string $classroomId, string $studentId)
    {
        try {
            $data = $this->classroomStudentsService->removeStudent($classroomId, $studentId);

            return ResponseHelper::success(
                ClassroomStudentsResource::collection($data),
                'Siswa berhasil dihapus dari kelas'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Proses kenaikan kelas
     *
     * Menaikkan seluruh siswa aktif di kelas asal ke kelas tujuan pada tingkat dan tahun ajaran berikutnya, serta mencatat log di `promotion_logs`. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam classroomId string required UUID kelas asal. Example: 9d6f4b12-0000-4000-8000-000000000120
     *
     * @bodyParam homeroom_teacher_id string required UUID karyawan yang memiliki role `homeroom_teacher` untuk kelas tujuan. Example: 9d6f4b12-0000-4000-8000-000000000110
     *
     * @response 200 {"status":true,"message":"Berhasil menaikkan 32 siswa dari X ke XI.","data":{"promotion":{"from_level":"X","to_level":"XI","from_school_year":"2025/2026","to_school_year":"2026/2027","students_promoted":32},"source_classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1","level":"X","major":"Rekayasa Perangkat Lunak","school_year":"2025/2026","homeroom_teacher":"Budi Santoso"},"destination_classroom":{"id":"9d6f4b12-0000-4000-8000-000000000121","name":"XI RPL 1","level":"XI","major":"Rekayasa Perangkat Lunak","school_year":"2026/2027","homeroom_teacher":"Budi Santoso"}},"errors":null}
     * @response 409 {"status":false,"message":"Siswa sudah pernah dinaikkan ke tahun ajaran ini. Tidak ada perubahan dilakukan.","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Tahun ajaran berikutnya belum tersedia untuk promosi.","data":null,"errors":null}
     */
    public function promote(PromoteClassRequest $request, string $classroomId)
    {
        try {
            $result = $this->classroomStudentsService->promoteClass(
                $classroomId,
                $request->validated('homeroom_teacher_id')
            );

            return ResponseHelper::success(
                new PromotionResource($result),
                "Berhasil menaikkan {$result['students_promoted']} siswa dari {$result['from_level']} ke {$result['to_level']}."
            );

        } catch (UniqueConstraintViolationException) {
            return ResponseHelper::error('Siswa sudah pernah dinaikkan ke tahun ajaran ini. Tidak ada perubahan dilakukan.', 409);
        } catch (\RuntimeException $e) {
            return ResponseHelper::error($e->getMessage(), $e->getCode() === 422 ? 422 : 400);
        } catch (\Throwable $th) {
            return ResponseHelper::error('Terjadi kesalahan saat memproses kenaikan kelas: '.$th->getMessage(), 500);
        }
    }

    /**
     * Import siswa ke kelas dari Excel
     *
     * Mengimpor siswa baru dari Excel/CSV sekaligus memasukkannya ke kelas target (kolom header: `nama`, `nisn`, `agama`, `jenis_kelamin` [L/P], `tempat_lahir`, `tanggal_lahir`, `alamat`, opsional: `nomor_kk`, `nomor_akta`, `anak_ke`, `jumlah_saudara`). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam classroomId string required UUID kelas target. Example: 9d6f4b12-0000-4000-8000-000000000120
     *
     * @bodyParam file file required File Excel/CSV (xlsx, xls, csv; maks. 5MB).
     *
     * @response 201 {"status":true,"message":"Berhasil mengimport 30 siswa ke kelas.","data":{"imported_count":30,"error_count":0,"errors":[]},"errors":null}
     */
    public function import(ImportClassroomStudentRequest $request, string $classroomId)
    {
        try {
            $result = $this->classroomStudentsService->importStudents($classroomId, $request->file('file'));

            return ResponseHelper::success(
                [
                    'imported_count' => $result['imported_count'],
                    'error_count' => count($result['errors']),
                    'errors' => $result['errors'],
                ],
                "Berhasil mengimport {$result['imported_count']} siswa ke kelas.",
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }
}
