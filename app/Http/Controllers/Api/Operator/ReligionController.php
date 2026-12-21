<?php

namespace App\Http\Controllers\Api\Operator;

use App\Contracts\Repositories\Operator\ReligionRepository;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operator\ReligionResource;

/**
 * @group Operator - Sekolah & Master Data
 *
 * Data master agama.
 */
class ReligionController extends Controller
{
    private ReligionRepository $religionRepository;

    public function __construct(ReligionRepository $religionRepository)
    {
        $this->religionRepository = $religionRepository;
    }

    /**
     * Daftar agama
     *
     * Menampilkan seluruh daftar agama untuk referensi data karyawan dan siswa. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"List data agama berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000060","name":"Islam"}],"errors":null}
     */
    public function index()
    {
        try {
            $data = $this->religionRepository->get();

            return ResponseHelper::success(
                ReligionResource::collection($data),
                'List data agama berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('List data agama gagal diambil');
        }
    }
}
