<?php

namespace App\Http\Controllers\Api\Operator;

use App\Contracts\Repositories\Operator\LevelClassRepository;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operator\LevelClassResource;

/**
 * @group Operator - Sekolah & Master Data
 *
 * Data master tingkat kelas.
 */
class LevelClassController extends Controller
{
    private LevelClassRepository $levelClassRepository;

    public function __construct(LevelClassRepository $levelClassRepository)
    {
        $this->levelClassRepository = $levelClassRepository;
    }

    /**
     * Daftar tingkat kelas
     *
     * Menampilkan daftar tingkat kelas (mis. X, XI, XII) beserta urutan tingkatnya. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"List data tingkat kelas berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000080","name":"X","level_order":1}],"errors":null}
     */
    public function index()
    {
        try {
            $data = $this->levelClassRepository->get();

            return ResponseHelper::success(
                LevelClassResource::collection($data),
                'List data tingkat kelas berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('List data tingkat kelas gagal diambil');
        }
    }
}
