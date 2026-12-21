<?php

namespace App\Http\Controllers\Api\Operator;

use App\Contracts\Repositories\Operator\MajorRepository;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operator\MajorResource;

/**
 * @group Operator - Sekolah & Master Data
 *
 * Data master jurusan.
 */
class MajorController extends Controller
{
    private MajorRepository $majorRepository;

    public function __construct(MajorRepository $majorRepository)
    {
        $this->majorRepository = $majorRepository;
    }

    /**
     * Daftar jurusan
     *
     * Menampilkan seluruh daftar jurusan/kompetensi keahlian. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"List data jurusan berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000070","name":"Rekayasa Perangkat Lunak","code":"RPL"}],"errors":null}
     */
    public function index()
    {
        try {
            $data = $this->majorRepository->get();

            return ResponseHelper::success(
                MajorResource::collection($data),
                'List data jurusan berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('List data jurusan gagal diambil');
        }
    }
}
