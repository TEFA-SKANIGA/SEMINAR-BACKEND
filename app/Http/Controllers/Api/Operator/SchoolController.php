<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\UpdateSchoolRequest;
use App\Http\Resources\Operator\SchoolLogoResource;
use App\Http\Resources\Operator\SchoolResource;
use App\Services\Operator\SchoolService;

/**
 * @group Operator - Sekolah & Master Data
 *
 * Pengelolaan profil sekolah (role `school_operator`) serta endpoint publik logo sekolah.
 */
class SchoolController extends Controller
{
    private SchoolService $schoolService;

    public function __construct(SchoolService $schoolService)
    {
        $this->schoolService = $schoolService;
    }

    /**
     * Ambil informasi sekolah
     *
     * Menampilkan profil lengkap data sekolah. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Data sekolah berhasil diambil","data":[{"id":"01j00000000000000000000001","logo":"http://localhost/storage/logo/school.png","name":"SMKN 3 Pamekasan","principal_name":"Kepala Sekolah","npsn":"20527173","phone":"0324322222","email":"info@smkn3pamekasan.sch.id","school_type":{"value":"smk","label":"SMK"},"accreditation":{"value":"a","label":"A"},"address":"Jl. Kabupaten No. 103 Pamekasan"}],"errors":null}
     */
    public function index()
    {
        try {
            $data = $this->schoolService->get();

            return ResponseHelper::success(
                SchoolResource::collection($data),
                'Data sekolah berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('Data Sekolah gagal diambil');
        }
    }

    /**
     * Perbarui informasi sekolah
     *
     * Memperbarui profil sekolah termasuk upload logo (gunakan `POST` dengan `multipart/form-data`). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam logo file nullable File gambar logo (jpeg, png, jpg, gif, svg; maks. 4MB).
     * @bodyParam name string sometimes Nama sekolah (maks. 255 karakter). Example: SMKN 3 Pamekasan
     * @bodyParam principal_name string sometimes Nama kepala sekolah (maks. 255 karakter). Example: Drs. Ahmad
     * @bodyParam npsn string sometimes NPSN 8 digit angka unik. Example: 20527173
     * @bodyParam phone string nullable Nomor telepon (maks. 15 karakter). Example: 0324322222
     * @bodyParam email string nullable Email sekolah (maks. 100 karakter). Example: info@smkn3pamekasan.sch.id
     * @bodyParam school_type string nullable Jenis sekolah (`sd`, `smp`, `sma`, `smk`, `ma`). Example: smk
     * @bodyParam accreditation string nullable Akreditasi (`a`, `b`, `c`, `not_accredited`). Example: a
     * @bodyParam address string nullable Alamat sekolah (maks. 500 karakter). Example: Jl. Kabupaten No. 103
     *
     * @response 200 {"status":true,"message":"Data sekolah berhasil diperbarui","data":{"id":"01j00000000000000000000001","logo":"http://localhost/storage/logo/school.png","name":"SMKN 3 Pamekasan","principal_name":"Drs. Ahmad","npsn":"20527173","phone":"0324322222","email":"info@smkn3pamekasan.sch.id","school_type":{"value":"smk","label":"SMK"},"accreditation":{"value":"a","label":"A"},"address":"Jl. Kabupaten No. 103"},"errors":null}
     */
    public function update(UpdateSchoolRequest $request)
    {
        try {
            $school = $this->schoolService->get()->first();

            if (! $school) {
                return ResponseHelper::notFound('Data Sekolah tidak ditemukan');
            }

            $data = $this->schoolService->update($school->id, $request->validated());

            return ResponseHelper::success(
                new SchoolResource($data),
                'Data sekolah berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Ambil logo sekolah (Publik)
     *
     * Mengembalikan logo dan nama sekolah tanpa autentikasi.
     *
     * @group Publik & Mesin RFID
     *
     * @unauthenticated
     *
     * @response 200 {"status":true,"message":"Logo sekolah berhasil diambil","data":[{"logo":"http://localhost/storage/logo/school.png","name":"SMKN 3 Pamekasan"}],"errors":null}
     */
    public function publicLogo()
    {
        try {
            $data = $this->schoolService->get();

            return ResponseHelper::success(
                SchoolLogoResource::collection($data),
                'Logo sekolah berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('Logo sekolah gagal diambil');
        }
    }
}
