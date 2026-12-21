<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\ImportEmployeeRequest;
use App\Http\Requests\Operator\IndexEmployeeRequest;
use App\Http\Requests\Operator\StoreEmployeeRequest;
use App\Http\Requests\Operator\UpdateEmployeeRequest;
use App\Http\Resources\Operator\EmployeeResource;
use App\Models\Employee;
use App\Services\Operator\EmployeeService;

/**
 * @group Operator - Karyawan & Guru
 *
 * Pengelolaan CRUD dan import Excel data karyawan/guru (`school_operator`).
 */
class EmployeeController extends Controller
{
    private EmployeeService $employeeService;

    public function __construct(EmployeeService $employeeService)
    {
        $this->employeeService = $employeeService;
    }

    /**
     * Daftar karyawan/guru
     *
     * Menampilkan daftar karyawan/guru dengan paginasi, pencarian nama/NIP, dan filter role (bisa dipisah koma). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @queryParam search string Filter nama karyawan atau NIP. Example: Budi
     * @queryParam role string Filter nama role (bisa beberapa dipisah koma). Example: teacher,homeroom_teacher
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"Daftar karyawan berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso","email":"budi@skaniga.com","image":"http://localhost/storage/default_image/teacher-boy.png","gender":{"value":"male","label":"Laki-laki"},"phone_number":"081234567890","religion":{"id":"9d6f4b12-0000-4000-8000-000000000060","name":"Islam"},"nip":"198501012010011001","nik":"3528010101850001","birth_place":"Pamekasan","birth_date":"1985-01-01","address":"Jl. Jokotole No. 10","roles":[{"value":"teacher","label":"Guru Pengajar"}]}],"errors":null,"meta":{"current_page":1,"per_page":15,"total":1,"last_page":1}}
     */
    public function index(IndexEmployeeRequest $request)
    {
        try {
            $data = $this->employeeService->getWithFilter($request);

            return ResponseHelper::pagination(
                $data,
                EmployeeResource::class,
                'Daftar karyawan berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 500);
        }
    }

    /**
     * Tambah karyawan/guru baru
     *
     * Membuat akun user + data karyawan sekaligus (password awal diset sama dengan NIP). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam name string required Nama lengkap (maks. 255 karakter). Example: Budi Santoso
     * @bodyParam email string required Email unik berdomain @skaniga.com. Example: budi@skaniga.com
     * @bodyParam image file nullable Foto profil (png, jpg, jpeg; maks. 1MB).
     * @bodyParam nip string required NIP unik (maks. 18 karakter). Example: 198501012010011001
     * @bodyParam nik string nullable NIK (maks. 16 karakter). Example: 3528010101850001
     * @bodyParam religion_id string required UUID agama (harus ada di tabel `religions`). Example: 9d6f4b12-0000-4000-8000-000000000060
     * @bodyParam gender string required Jenis kelamin (`male` atau `female`). Example: male
     * @bodyParam birth_date string required Tanggal lahir (sebelum hari ini, format YYYY-MM-DD). Example: 1985-01-01
     * @bodyParam birth_place string required Tempat lahir (maks. 255 karakter). Example: Pamekasan
     * @bodyParam address string required Alamat (maks. 500 karakter). Example: Jl. Jokotole No. 10
     * @bodyParam phone_number string nullable Nomor HP (maks. 20 karakter). Example: 081234567890
     * @bodyParam roles string[] required Daftar role minimal 1 (`school_operator`, `teacher`, `homeroom_teacher`, `counselor`, `staff_tu`, `curriculum_coordinator`, `student`). Example: ["teacher"]
     *
     * @response 201 {"status":true,"message":"Data karyawan berhasil dibuat","data":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso","email":"budi@skaniga.com","image":"http://localhost/storage/default_image/teacher-boy.png","gender":{"value":"male","label":"Laki-laki"},"phone_number":"081234567890","religion":{"id":"9d6f4b12-0000-4000-8000-000000000060","name":"Islam"},"nip":"198501012010011001","nik":"3528010101850001","birth_place":"Pamekasan","birth_date":"1985-01-01","address":"Jl. Jokotole No. 10","roles":[{"value":"teacher","label":"Guru Pengajar"}]},"errors":null}
     */
    public function store(StoreEmployeeRequest $request)
    {
        try {
            $data = $this->employeeService->store($request);

            return ResponseHelper::success(
                new EmployeeResource($data),
                'Data karyawan berhasil dibuat',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Detail karyawan/guru
     *
     * Menampilkan detail satu karyawan/guru berdasarkan ID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam employee string required UUID karyawan. Example: 9d6f4b12-0000-4000-8000-000000000110
     *
     * @response 200 {"status":true,"message":"Detail data karyawan berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso","email":"budi@skaniga.com","image":"http://localhost/storage/default_image/teacher-boy.png","gender":{"value":"male","label":"Laki-laki"},"phone_number":"081234567890","religion":{"id":"9d6f4b12-0000-4000-8000-000000000060","name":"Islam"},"nip":"198501012010011001","nik":"3528010101850001","birth_place":"Pamekasan","birth_date":"1985-01-01","address":"Jl. Jokotole No. 10","roles":[{"value":"teacher","label":"Guru Pengajar"}]},"errors":null}
     * @response 404 {"status":false,"message":"Data karyawan tidak ditemukan","data":null,"errors":null}
     */
    public function show(string $id)
    {
        try {
            $data = $this->employeeService->show($id);

            return ResponseHelper::success(
                new EmployeeResource($data),
                'Detail data karyawan berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('Data karyawan tidak ditemukan');
        }
    }

    /**
     * Perbarui karyawan/guru
     *
     * Memperbarui profil, foto, dan sinkronisasi role karyawan/guru. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam employee string required UUID karyawan. Example: 9d6f4b12-0000-4000-8000-000000000110
     *
     * @bodyParam name string required Nama lengkap (maks. 255 karakter). Example: Budi Santoso
     * @bodyParam email string required Email unik berdomain @skaniga.com. Example: budi@skaniga.com
     * @bodyParam image file nullable Foto profil (png, jpg, jpeg; maks. 2MB).
     * @bodyParam nip string required NIP unik (maks. 18 karakter). Example: 198501012010011001
     * @bodyParam nik string nullable NIK (maks. 16 karakter). Example: 3528010101850001
     * @bodyParam religion_id string required UUID agama. Example: 9d6f4b12-0000-4000-8000-000000000060
     * @bodyParam gender string required Jenis kelamin (`male` atau `female`). Example: male
     * @bodyParam birth_date string required Tanggal lahir (sebelum hari ini). Example: 1985-01-01
     * @bodyParam birth_place string required Tempat lahir (maks. 255 karakter). Example: Pamekasan
     * @bodyParam address string required Alamat (maks. 500 karakter). Example: Jl. Jokotole No. 10
     * @bodyParam phone_number string nullable Nomor HP (maks. 20 karakter). Example: 081234567890
     * @bodyParam roles string[] required Daftar role minimal 1. Example: ["teacher","homeroom_teacher"]
     *
     * @response 200 {"status":true,"message":"Data karyawan berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso","email":"budi@skaniga.com","image":"http://localhost/storage/default_image/teacher-boy.png","gender":{"value":"male","label":"Laki-laki"},"phone_number":"081234567890","religion":{"id":"9d6f4b12-0000-4000-8000-000000000060","name":"Islam"},"nip":"198501012010011001","nik":"3528010101850001","birth_place":"Pamekasan","birth_date":"1985-01-01","address":"Jl. Jokotole No. 10","roles":[{"value":"teacher","label":"Guru Pengajar"}]},"errors":null}
     */
    public function update(UpdateEmployeeRequest $request, Employee $employee)
    {
        try {
            $data = $this->employeeService->update($employee->id, $request);

            return ResponseHelper::success(
                new EmployeeResource($data),
                'Data karyawan berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Hapus karyawan/guru
     *
     * Melakukan soft-delete data karyawan beserta user terkait dan menghapus foto tersimpan. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam employee string required UUID karyawan. Example: 9d6f4b12-0000-4000-8000-000000000110
     *
     * @response 200 {"status":true,"message":"Data karyawan berhasil dihapus","data":null,"errors":null}
     */
    public function destroy(Employee $employee)
    {
        try {
            $this->employeeService->delete($employee->id);

            return ResponseHelper::success(
                null,
                'Data karyawan berhasil dihapus'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Import data guru dari Excel
     *
     * Mengimpor data guru dari file Excel/CSV (kolom header: `nama`, `nip`, `agama`, `jenis_kelamin` [L/P], `tempat_lahir`, `tanggal_lahir`, `alamat`, opsional: `nik`, `nomor_hp`). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam file file required File Excel/CSV (xlsx, xls, csv; maks. 5MB).
     *
     * @response 201 {"status":true,"message":"Berhasil mengimport 10 guru ke sistem.","data":{"imported_count":10,"error_count":0,"errors":[]},"errors":null}
     */
    public function import(ImportEmployeeRequest $request)
    {
        try {
            $result = $this->employeeService->importEmployees($request->file('file'));

            $message = "Berhasil mengimport {$result['imported_count']} guru ke sistem.";

            if (! empty($result['errors'])) {
                return ResponseHelper::success(
                    [
                        'imported_count' => $result['imported_count'],
                        'error_count' => count($result['errors']),
                        'errors' => $result['errors'],
                    ],
                    $message.' Beberapa baris dilewati, cek bagian errors.',
                    201
                );
            }

            return ResponseHelper::success(
                [
                    'imported_count' => $result['imported_count'],
                    'error_count' => 0,
                    'errors' => [],
                ],
                $message,
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }
}
