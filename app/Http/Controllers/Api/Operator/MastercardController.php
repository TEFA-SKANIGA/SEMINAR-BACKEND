<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\CheckMastercardRequest;
use App\Http\Requests\Operator\SearchRequest;
use App\Http\Requests\Operator\StoreMastercardRequest;
use App\Http\Requests\Operator\UpdateMastercardRequest;
use App\Http\Resources\Operator\MastercardResource;
use App\Services\Operator\MastercardService;

/**
 * @group Operator - Aturan Absensi & RFID
 *
 * Pengelolaan mastercard RFID (`school_operator`) serta validasi kartu mastercard (`POST /api/attendance/mastercards-check`, publik).
 */
class MastercardController extends Controller
{
    private MastercardService $mastercardService;

    public function __construct(MastercardService $mastercardService)
    {
        $this->mastercardService = $mastercardService;
    }

    /**
     * Daftar mastercard
     *
     * Menampilkan daftar mastercard dengan paginasi dan pencarian nomor RFID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @queryParam search string Filter berdasarkan nomor RFID mastercard. Example: 001234
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"List mastercard berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000020","rfid":"0012345678","created_at":"2026-01-15 08:00:00","updated_at":"2026-01-15 08:00:00"}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}
     */
    public function index(SearchRequest $request)
    {
        try {
            $data = $this->mastercardService->getWithFilter($request);

            return ResponseHelper::pagination(
                $data,
                MastercardResource::class,
                'List mastercard berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('List mastercard gagal diambil');
        }
    }

    /**
     * Tambah mastercard baru
     *
     * Mendaftarkan nomor RFID 10 digit sebagai mastercard (divalidasi terhadap API eksternal `ValidRfidNumber` jika diaktifkan). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam rfid string required Nomor RFID 10 digit angka unik. Example: 0012345678
     *
     * @response 201 {"status":true,"message":"Mastercard berhasil ditambahkan","data":{"id":"9d6f4b12-0000-4000-8000-000000000020","rfid":"0012345678","created_at":"2026-01-15 08:00:00","updated_at":"2026-01-15 08:00:00"},"errors":null}
     */
    public function store(StoreMastercardRequest $request)
    {
        try {
            $data = $this->mastercardService->store($request);

            return ResponseHelper::success(
                new MastercardResource($data),
                'Mastercard berhasil ditambahkan',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Detail mastercard
     *
     * Menampilkan detail satu mastercard berdasarkan ID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam mastercard string required UUID mastercard. Example: 9d6f4b12-0000-4000-8000-000000000020
     *
     * @response 200 {"status":true,"message":"Detail mastercard berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000020","rfid":"0012345678","created_at":"2026-01-15 08:00:00","updated_at":"2026-01-15 08:00:00"},"errors":null}
     * @response 404 {"status":false,"message":"Mastercard tidak ditemukan","data":null,"errors":null}
     */
    public function show(string $id)
    {
        try {
            $data = $this->mastercardService->show($id);

            return ResponseHelper::success(
                new MastercardResource($data),
                'Detail mastercard berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('Mastercard tidak ditemukan');
        }
    }

    /**
     * Perbarui mastercard
     *
     * Memperbarui nomor RFID mastercard (10 digit angka unik). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam mastercard string required UUID mastercard. Example: 9d6f4b12-0000-4000-8000-000000000020
     *
     * @bodyParam rfid string required Nomor RFID 10 digit angka unik. Example: 0098765432
     *
     * @response 200 {"status":true,"message":"Mastercard berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000020","rfid":"0098765432","created_at":"2026-01-15 08:00:00","updated_at":"2026-01-15 08:05:00"},"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Form validation errors","errors":{"rfid":["Nomor RFID sudah terdaftar"]}}
     */
    public function update(UpdateMastercardRequest $request, string $id)
    {
        try {
            $data = $this->mastercardService->update($request, $id);

            return ResponseHelper::success(
                new MastercardResource($data),
                'Mastercard berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Hapus mastercard
     *
     * Melakukan soft-delete data mastercard berdasarkan ID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam mastercard string required UUID mastercard. Example: 9d6f4b12-0000-4000-8000-000000000020
     *
     * @response 200 {"status":true,"message":"Mastercard berhasil dihapus","data":null,"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     */
    public function destroy(string $id)
    {
        try {
            $this->mastercardService->delete($id);

            return ResponseHelper::success(null, 'Mastercard berhasil dihapus');
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Cek validitas mastercard
     *
     * Memeriksa apakah nomor RFID terdaftar sebagai mastercard. Dapat diakses tanpa autentikasi.
     *
     * @group Publik & Mesin RFID
     *
     * @unauthenticated
     *
     * @bodyParam rfid string required Nomor RFID mastercard. Example: 0012345678
     *
     * @response 200 {"status":"success","message":"Mastercard valid","data":null,"errors":null}
     * @response 400 {"status":false,"message":"Mastercard tidak valid atau tidak ditemukan","data":null,"errors":null}
     */
    public function check(CheckMastercardRequest $request)
    {
        try {
            $isValid = $this->mastercardService->checkRfid($request->rfid);

            if ($isValid) {
                return ResponseHelper::success(null, 'Mastercard valid', 200, 'success');
            } else {
                return ResponseHelper::error('Mastercard tidak valid atau tidak ditemukan', 400);
            }
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }
}
