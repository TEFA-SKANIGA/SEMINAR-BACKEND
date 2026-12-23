<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\SearchRequest;
use App\Http\Requests\Operator\SearchWithLimitRequest;
use App\Http\Requests\Operator\StoreRfidRequest;
use App\Http\Requests\Operator\UpdateRfidRequest;
use App\Http\Resources\Operator\AvailableStudentResource;
use App\Http\Resources\Operator\RfidAllCardResource;
use App\Http\Resources\Operator\RfidResource;
use App\Models\Rfid;
use App\Services\Operator\RfidService;
use Illuminate\Http\Request;

/**
 * @group Operator - Aturan Absensi & RFID
 *
 * Pengelolaan kartu RFID siswa serta daftar seluruh kartu RFID untuk perangkat absensi.
 */
class RfidController extends Controller
{
    private RfidService $rfidService;

    public function __construct(RfidService $rfidService)
    {
        $this->rfidService = $rfidService;
    }

    /**
     * Daftar kartu RFID
     *
     * Menampilkan daftar kartu RFID dengan paginasi dan pencarian nomor RFID atau nama siswa. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @queryParam search string Filter nomor RFID atau nama siswa. Example: 001234
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"List data RFID berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000040","rfid":"0012345678","status":{"value":"active","label":"Aktif"},"student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi"}}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}
     */
    public function index(SearchRequest $request)
    {
        try {
            $data = $this->rfidService->index($request);

            return ResponseHelper::pagination(
                $data,
                RfidResource::class,
                'List data RFID berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Daftarkan kartu RFID siswa
     *
     * Mendaftarkan kartu RFID baru (7–15 karakter, divalidasi ke API eksternal) dan menautkannya ke siswa. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam rfid string required Nomor RFID (7–15 karakter, unik). Example: 0012345678
     * @bodyParam student_id string required UUID siswa. Example: 9d6f4b12-0000-4000-8000-000000000041
     * @bodyParam status string optional Status kartu (`active` atau `inactive`, default `active`). Example: active
     *
     * @response 201 {"status":true,"message":"Data RFID berhasil ditambahkan","data":{"id":"9d6f4b12-0000-4000-8000-000000000040","rfid":"0012345678","status":{"value":"active","label":"Aktif"},"student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi"}},"errors":null}
     * @response 422 {"status":false,"message":"Siswa sudah memiliki kartu RFID","data":null,"errors":null}
     */
    public function store(StoreRfidRequest $request)
    {
        try {
            $data = $this->rfidService->store($request);

            return ResponseHelper::success(
                new RfidResource($data),
                'Data RFID berhasil ditambahkan',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Tetapkan siswa ke kartu RFID
     *
     * Menautkan siswa ke kartu RFID yang belum memiliki pemilik. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam rfid string required UUID kartu RFID. Example: 9d6f4b12-0000-4000-8000-000000000040
     *
     * @bodyParam student_id string required UUID siswa. Example: 9d6f4b12-0000-4000-8000-000000000041
     *
     * @response 200 {"status":true,"message":"Data Siswa berhasil ditetapkan ke RFID","data":{"id":"9d6f4b12-0000-4000-8000-000000000040","rfid":"0012345678","status":{"value":"active","label":"Aktif"},"student":{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi"}},"errors":null}
     * @response 422 {"status":false,"message":"RFID ini sudah memiliki pengguna","data":null,"errors":null}
     */
    public function update(UpdateRfidRequest $request, Rfid $rfid)
    {
        try {
            $data = $this->rfidService->update($rfid->id, $request);

            return ResponseHelper::success(
                new RfidResource($data),
                'Data Siswa berhasil ditetapkan ke RFID'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Lepas pengguna kartu RFID
     *
     * Melepas relasi siswa dari kartu RFID dan mengubah status menjadi `inactive` (nomor RFID tetap tersimpan). Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam rfid string required UUID kartu RFID. Example: 9d6f4b12-0000-4000-8000-000000000040
     *
     * @response 200 {"status":true,"message":"Data Pengguna RFID berhasil dihapus, nomor RFID tetap tersimpan","data":{"id":"9d6f4b12-0000-4000-8000-000000000040","rfid":"0012345678","status":{"value":"inactive","label":"Tidak Aktif"},"student":null},"errors":null}
     */
    public function destroy(Rfid $rfid)
    {
        try {
            $data = $this->rfidService->delete($rfid->id);

            return ResponseHelper::success(
                new RfidResource($data),
                'Data Pengguna RFID berhasil dihapus, nomor RFID tetap tersimpan'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 400);
        }
    }

    /**
     * Daftar siswa tanpa kartu RFID
     *
     * Mengambil daftar siswa aktif yang belum memiliki kartu RFID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @queryParam search string Filter nama siswa. Example: Ahmad
     * @queryParam limit integer Batas jumlah data (default: 10). Example: 10
     *
     * @response 200 {"status":true,"message":"Data siswa yang tersedia berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi"}],"errors":null}
     */
    public function getAvailableStudents(SearchWithLimitRequest $request)
    {
        try {
            $data = $this->rfidService->getAvailableStudents($request);

            return ResponseHelper::success(
                AvailableStudentResource::collection($data),
                'Data siswa yang tersedia berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Ambil semua kartu RFID & Mastercard (Publik)
     *
     * Mengembalikan gabungan seluruh kartu RFID siswa dan mastercard untuk sinkronisasi perangkat mesin RFID tanpa autentikasi.
     *
     * @group Publik & Mesin RFID
     *
     * @unauthenticated
     *
     * @response 200 {"status":true,"message":"List data all RFID berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000041","rfid":"0012345678","classroom":"X-RPL-1","name":"Ahmad Fauzi","type":"student"},{"id":"9d6f4b12-0000-4000-8000-000000000020","rfid":"0099887766","classroom":null,"name":null,"type":"mastercard"}],"errors":null}
     */
    public function allCard(Request $request)
    {
        try {
            $data = $this->rfidService->allCard($request);

            return ResponseHelper::success(
                RfidAllCardResource::collection($data),
                'List data all RFID berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }
}
