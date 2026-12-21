<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\IndexStudentRequest;
use App\Http\Requests\Operator\StoreStudentRequest;
use App\Http\Requests\Operator\UpdateStudentRequest;
use App\Http\Resources\Operator\StudentResource;
use App\Models\Student;
use App\Services\Operator\StudentService;

/**
 * @group Operator - Siswa
 *
 * Pengelolaan CRUD data induk siswa (`school_operator`).
 */
class StudentController extends Controller
{
    private StudentService $studentService;

    public function __construct(StudentService $studentService)
    {
        $this->studentService = $studentService;
    }

    /**
     * Daftar siswa
     *
     * Menampilkan daftar siswa dengan paginasi, pencarian, dan filter kelas, jurusan, serta tahun ajaran. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @queryParam search string Filter nama siswa, NISN, nama kelas, jurusan, atau tahun ajaran. Example: Ahmad
     * @queryParam classroom string Filter nama kelas (bisa beberapa dipisah koma). Example: X-RPL-1
     * @queryParam major string Filter nama jurusan (bisa beberapa dipisah koma). Example: Rekayasa Perangkat Lunak
     * @queryParam school_year string Filter nama tahun ajaran (bisa beberapa dipisah koma). Example: 2025/2026
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"List data siswa berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","email":"0081234567@skaniga.com","image":"http://localhost/storage/default_image/student-boy.png","nisn":"0081234567","gender":{"value":"male","label":"Laki-laki"},"religion":{"id":"9d6f4b12-0000-4000-8000-000000000060","name":"Islam"},"birth_date":"2009-05-12","birth_place":"Pamekasan","number_kk":"3528010101000001","number_akta":"3528-LT-01012009-0001","order_child":1,"count_siblings":2,"address":"Jl. Trunojoyo No. 5","classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X-RPL-1","schoolYear":"2025/2026"},"rfid":{"id":"9d6f4b12-0000-4000-8000-000000000040","rfid":"0012345678"}}],"errors":null,"meta":{"current_page":1,"per_page":15,"total":1,"last_page":1}}
     */
    public function index(IndexStudentRequest $request)
    {
        try {
            $data = $this->studentService->getWithFilter($request);

            return ResponseHelper::pagination(
                $data,
                StudentResource::class,
                'List data siswa berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('List data siswa gagal diambil');
        }
    }

    /**
     * Tambah siswa baru
     *
     * Membuat akun user (role `student`, password awal = NISN) dan data siswa baru. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam name string required Nama lengkap siswa (maks. 255 karakter). Example: Ahmad Fauzi
     * @bodyParam email string required Email unik berdomain @skaniga.com. Example: 0081234567@skaniga.com
     * @bodyParam image file nullable Foto profil (png, jpeg, jpg; maks. 1MB).
     * @bodyParam nisn string required NISN 10 digit angka unik. Example: 0081234567
     * @bodyParam religion_id string required UUID agama. Example: 9d6f4b12-0000-4000-8000-000000000060
     * @bodyParam gender string required Jenis kelamin (`male` atau `female`). Example: male
     * @bodyParam birth_date string required Tanggal lahir (sebelum hari ini). Example: 2009-05-12
     * @bodyParam birth_place string required Tempat lahir (maks. 255 karakter). Example: Pamekasan
     * @bodyParam address string required Alamat siswa (maks. 500 karakter). Example: Jl. Trunojoyo No. 5
     * @bodyParam number_kk string nullable Nomor KK (16 digit angka). Example: 3528010101000001
     * @bodyParam number_akta string nullable Nomor Akta (10–20 digit angka). Example: 123456789012
     * @bodyParam order_child integer nullable Anak ke- (min. 0). Example: 1
     * @bodyParam count_siblings integer nullable Jumlah saudara (min. 0). Example: 2
     *
     * @response 201 {"status":true,"message":"Data siswa berhasil dibuat","data":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","email":"0081234567@skaniga.com","image":"http://localhost/storage/default_image/student-boy.png","nisn":"0081234567","gender":{"value":"male","label":"Laki-laki"},"religion":{"id":"9d6f4b12-0000-4000-8000-000000000060","name":"Islam"},"birth_date":"2009-05-12","birth_place":"Pamekasan","number_kk":"3528010101000001","number_akta":"123456789012","order_child":1,"count_siblings":2,"address":"Jl. Trunojoyo No. 5","classroom":{"message":"Siswa belum memiliki kelas aktif"},"rfid":{"message":"Siswa belum memiliki kartu RFID"}},"errors":null}
     */
    public function store(StoreStudentRequest $request)
    {
        try {
            $data = $this->studentService->store($request);

            return ResponseHelper::success(
                new StudentResource($data),
                'Data siswa berhasil dibuat',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Detail siswa
     *
     * Menampilkan detail siswa beserta kelas aktif dan kartu RFID-nya. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam student string required UUID siswa. Example: 9d6f4b12-0000-4000-8000-000000000041
     *
     * @response 200 {"status":true,"message":"Detail data siswa berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","email":"0081234567@skaniga.com","image":"http://localhost/storage/default_image/student-boy.png","nisn":"0081234567","gender":{"value":"male","label":"Laki-laki"},"religion":{"id":"9d6f4b12-0000-4000-8000-000000000060","name":"Islam"},"birth_date":"2009-05-12","birth_place":"Pamekasan","number_kk":"3528010101000001","number_akta":"123456789012","order_child":1,"count_siblings":2,"address":"Jl. Trunojoyo No. 5","classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X-RPL-1","schoolYear":"2025/2026"},"rfid":{"id":"9d6f4b12-0000-4000-8000-000000000040","rfid":"0012345678"}},"errors":null}
     * @response 404 {"status":false,"message":"detail data siswa tidak ditemukan","data":null,"errors":null}
     */
    public function show(string $id)
    {
        try {
            $data = $this->studentService->show($id);

            return ResponseHelper::success(
                new StudentResource($data),
                'Detail data siswa berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('detail data siswa tidak ditemukan');
        }
    }

    /**
     * Perbarui data siswa
     *
     * Memperbarui data siswa dan akun user terkait. Jika NISN berubah, password user ikut diperbarui ke NISN baru. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam student string required UUID siswa. Example: 9d6f4b12-0000-4000-8000-000000000041
     *
     * @bodyParam name string required Nama lengkap siswa (maks. 255 karakter). Example: Ahmad Fauzi
     * @bodyParam email string required Email unik berdomain @skaniga.com. Example: 0081234567@skaniga.com
     * @bodyParam image file nullable Foto profil (png, jpeg, jpg; maks. 2MB).
     * @bodyParam nisn string sometimes NISN 10 digit angka unik. Example: 0081234567
     * @bodyParam religion_id string required UUID agama. Example: 9d6f4b12-0000-4000-8000-000000000060
     * @bodyParam gender string required Jenis kelamin (`male` atau `female`). Example: male
     * @bodyParam birth_date string required Tanggal lahir (sebelum hari ini). Example: 2009-05-12
     * @bodyParam birth_place string required Tempat lahir (maks. 255 karakter). Example: Pamekasan
     * @bodyParam address string required Alamat siswa (maks. 500 karakter). Example: Jl. Trunojoyo No. 5
     * @bodyParam number_kk string nullable Nomor KK (16 digit angka). Example: 3528010101000001
     * @bodyParam number_akta string nullable Nomor Akta (10–20 digit angka). Example: 123456789012
     * @bodyParam order_child integer nullable Anak ke- (min. 1). Example: 1
     * @bodyParam count_siblings integer nullable Jumlah saudara (min. 0). Example: 2
     *
     * @response 200 {"status":true,"message":"Data siswa berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","email":"0081234567@skaniga.com","image":"http://localhost/storage/default_image/student-boy.png","nisn":"0081234567","gender":{"value":"male","label":"Laki-laki"},"religion":{"id":"9d6f4b12-0000-4000-8000-000000000060","name":"Islam"},"birth_date":"2009-05-12","birth_place":"Pamekasan","number_kk":"3528010101000001","number_akta":"123456789012","order_child":1,"count_siblings":2,"address":"Jl. Trunojoyo No. 5","classroom":{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X-RPL-1","schoolYear":"2025/2026"},"rfid":{"id":"9d6f4b12-0000-4000-8000-000000000040","rfid":"0012345678"}},"errors":null}
     */
    public function update(UpdateStudentRequest $request, Student $student)
    {
        try {
            $data = $this->studentService->update($student->id, $request);

            return ResponseHelper::success(
                new StudentResource($data),
                'Data siswa berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Hapus data siswa
     *
     * Melakukan soft-delete data siswa dan user terkait serta menghapus foto profil siswa. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam student string required UUID siswa. Example: 9d6f4b12-0000-4000-8000-000000000041
     *
     * @response 200 {"status":true,"message":"Data siswa berhasil dihapus","data":null,"errors":null}
     */
    public function destroy(Student $student)
    {
        try {
            $this->studentService->delete($student->id);

            return ResponseHelper::success(
                null,
                'Data siswa berhasil dihapus'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }
}
