<?php

namespace App\Http\Controllers\Api\Operator;

use App\Contracts\Repositories\Operator\RoleRepository;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Operator\RoleResource;

/**
 * @group Operator - Sekolah & Master Data
 *
 * Data master role sistem.
 */
class RoleController extends Controller
{
    private RoleRepository $roleRepository;

    public function __construct(RoleRepository $roleRepository)
    {
        $this->roleRepository = $roleRepository;
    }

    /**
     * Daftar role pengguna
     *
     * Menampilkan seluruh daftar role yang tersedia di sistem. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"List data role berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000003","name":"school_operator"},{"id":"9d6f4b12-0000-4000-8000-000000000004","name":"teacher"}],"errors":null}
     */
    public function index()
    {
        try {
            $data = $this->roleRepository->get();

            return ResponseHelper::success(
                RoleResource::collection($data),
                'List data role berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('List data role gagal diambil');
        }
    }
}
