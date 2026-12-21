<?php

namespace App\Http\Controllers\Api\Operator;

use App\Helpers\ResponseHelper;
use App\Helpers\SemesterHelper;
use App\Http\Controllers\Controller;

/**
 * @group Operator - Tahun Ajaran & Semester
 *
 * Informasi semester aktif berdasarkan bulan berjalan.
 */
class SemesterController extends Controller
{
    /**
     * Ambil semester aktif
     *
     * Mengembalikan semester aktif (`Ganjil` untuk bulan 7–12, `Genap` untuk bulan 1–6) beserta daftar bulannya. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Semester aktif berhasil diambil","data":{"semester":"Ganjil","month":[7,8,9,10,11,12]},"errors":null}
     */
    public function active()
    {
        $semester = SemesterHelper::getSemester();

        return ResponseHelper::success(
            $semester,
            'Semester aktif berhasil diambil'
        );
    }
}
