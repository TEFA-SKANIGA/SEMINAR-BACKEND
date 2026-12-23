<?php

namespace App\Http\Controllers\Api\Operator;

use App\Contracts\Repositories\Operator\SubjectRepository;
use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\SearchRequest;
use App\Http\Requests\Operator\StoreSubjectRequest;
use App\Http\Requests\Operator\UpdateSubjectRequest;
use App\Http\Resources\Operator\SubjectResource;

/**
 * @group Operator - Sekolah & Master Data
 *
 * Pengelolaan data master mata pelajaran (`school_operator`).
 */
class SubjectController extends Controller
{
    private SubjectRepository $subjectRepository;

    public function __construct(SubjectRepository $subjectRepository)
    {
        $this->subjectRepository = $subjectRepository;
    }

    /**
     * Daftar mata pelajaran
     *
     * Menampilkan daftar mata pelajaran dengan paginasi dan pencarian nama. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @queryParam search string Filter nama mata pelajaran. Example: Matematika
     * @queryParam page integer Nomor halaman. Example: 1
     *
     * @response 200 {"status":true,"message":"List data mata pelajaran berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Matematika"}],"errors":null,"meta":{"current_page":1,"per_page":12,"total":1,"last_page":1}}
     */
    public function index(SearchRequest $request)
    {
        try {
            $data = $this->subjectRepository->search($request);

            return ResponseHelper::pagination(
                $data,
                SubjectResource::class,
                'List data mata pelajaran berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('List data mata pelajaran gagal diambil');
        }
    }

    /**
     * Tambah mata pelajaran
     *
     * Menyimpan mata pelajaran baru atau me-restore jika sebelumnya di-soft-delete. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam name string required Nama mata pelajaran (unik, maks. 20 karakter). Example: Pemrograman Web
     *
     * @response 201 {"status":true,"message":"Data Mata pelajaran berhasil ditambahkan","data":{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Pemrograman Web"},"errors":null}
     * @response 422 {"status":false,"message":"Form validation errors","errors":{"name":["Nama mapel tidak boleh kosong."]}}
     */
    public function store(StoreSubjectRequest $request)
    {
        try {
            $data = $this->subjectRepository->storeOrRestore($request->validated());

            return ResponseHelper::success(
                new SubjectResource($data),
                'Data Mata pelajaran berhasil ditambahkan',
                201
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Detail mata pelajaran
     *
     * Menampilkan detail satu mata pelajaran berdasarkan ID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam subject string required UUID mata pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000090
     *
     * @response 200 {"status":true,"message":"Detail data mata pelajaran berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Pemrograman Web"},"errors":null}
     * @response 404 {"status":false,"message":"detail data mata pelajaran tidak ditemukan","data":null,"errors":null}
     */
    public function show(string $id)
    {
        try {
            $data = $this->subjectRepository->show($id);

            return ResponseHelper::success(
                new SubjectResource($data),
                'Detail data mata pelajaran berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::notFound('detail data mata pelajaran tidak ditemukan');
        }
    }

    /**
     * Perbarui mata pelajaran
     *
     * Mengubah nama mata pelajaran berdasarkan ID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam subject string required UUID mata pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000090
     *
     * @bodyParam name string required Nama mata pelajaran (maks. 20 karakter). Example: Basis Data
     *
     * @response 200 {"status":true,"message":"Data mata pelajaran berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Basis Data"},"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Form validation errors","errors":{"name":["Nama mapel sudah digunakan."]}}
     */
    public function update(UpdateSubjectRequest $request, string $id)
    {
        try {
            $updated = $this->subjectRepository->update($id, $request->validated());
            $data = $this->subjectRepository->show($id);

            return ResponseHelper::success(
                new SubjectResource($data),
                'Data mata pelajaran berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }

    /**
     * Hapus mata pelajaran
     *
     * Melakukan soft-delete mata pelajaran berdasarkan ID. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @urlParam subject string required UUID mata pelajaran. Example: 9d6f4b12-0000-4000-8000-000000000090
     *
     * @response 200 {"status":true,"message":"Data mata pelajaran berhasil dihapus","data":null,"errors":null}
     * @response 404 {"status":false,"message":"Data tidak ditemukan","data":null,"errors":null}
     */
    public function destroy(string $id)
    {
        try {
            $this->subjectRepository->delete($id);

            return ResponseHelper::success(
                null,
                'Data mata pelajaran berhasil dihapus'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::fromException($th, 500);
        }
    }
}
