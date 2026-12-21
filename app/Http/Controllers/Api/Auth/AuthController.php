<?php

namespace App\Http\Controllers\Api\Auth;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Profile\UpdateEmailRequest;
use App\Http\Requests\Profile\UpdatePhotoRequest;
use App\Http\Resources\Auth\LoginResource;
use App\Http\Resources\Profile\ProfileResource;
use App\Services\Auth\ChangePasswordService;
use App\Services\Auth\LoginService;
use App\Services\Auth\LogoutService;
use App\Services\Auth\ResetPasswordService;
use App\Services\Profile\UpdateEmailService;
use App\Services\Profile\UpdatePhotoService;

/**
 * @group Autentikasi & Profil
 *
 * Endpoint untuk login, logout, pengelolaan profil pengguna, dan reset password.
 */
class AuthController extends Controller
{
    private LoginService $loginService;

    private LogoutService $logoutService;

    private ChangePasswordService $changePasswordService;

    private ResetPasswordService $resetPasswordService;

    private UpdateEmailService $updateEmailService;

    private UpdatePhotoService $updatePhotoService;

    public function __construct(
        LoginService $loginService,
        LogoutService $logoutService,
        ChangePasswordService $changePasswordService,
        ResetPasswordService $resetPasswordService,
        UpdateEmailService $updateEmailService,
        UpdatePhotoService $updatePhotoService
    ) {
        $this->loginService = $loginService;
        $this->logoutService = $logoutService;
        $this->changePasswordService = $changePasswordService;
        $this->resetPasswordService = $resetPasswordService;
        $this->updateEmailService = $updateEmailService;
        $this->updatePhotoService = $updatePhotoService;
    }

    /**
     * Login pengguna
     *
     * Mengautentikasi pengguna menggunakan email dan password serta mengembalikan Bearer token Sanctum. Terdapat pembatasan maksimal 5 percobaan per 30 detik per email.
     *
     * @unauthenticated
     *
     * @bodyParam email string required Email pengguna yang terdaftar (maks. 255 karakter). Example: operator@skaniga.com
     * @bodyParam password string required Password akun (6–100 karakter). Example: password123
     *
     * @response 200 {"status":true,"message":"Login berhasil","data":{"user":{"id":"9d6f4b12-0000-4000-8000-000000000001","name":"Operator Sekolah","email":"operator@skaniga.com","image":"http://localhost/storage/default_image/teacher-boy.png","employee_id":"9d6f4b12-0000-4000-8000-000000000002","student_id":null,"roles":[{"id":"9d6f4b12-0000-4000-8000-000000000003","value":"school_operator","label":"Operator Sekolah"}]},"role":"school_operator","token":"1|dummySanctumTokenExample"},"errors":null}
     * @response 422 {"status":false,"message":"Form validation errors","errors":{"email":["Email harus diisi."]}}
     * @response 429 {"status":false,"message":"Terlalu banyak percobaan login. Coba lagi dalam 30 detik.","data":null,"errors":null}
     */
    public function login(LoginRequest $request)
    {
        try {
            $result = $this->loginService->execute($request);

            return ResponseHelper::success(new LoginResource($result), 'Login berhasil');
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Logout pengguna
     *
     * Menghapus token Sanctum yang sedang digunakan pada request saat ini. Membutuhkan autentikasi Bearer token.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Logout berhasil","data":null,"errors":null}
     * @response 401 {"message":"Unauthenticated."}
     */
    public function logout()
    {
        try {
            $this->logoutService->execute();

            return ResponseHelper::success(null, 'Logout berhasil');
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Ubah password mandiri
     *
     * Mengubah password pengguna yang sedang login. Membutuhkan autentikasi Bearer token.
     *
     * @authenticated
     *
     * @bodyParam current_password string required Password lama pengguna. Example: oldpassword123
     * @bodyParam new_password string required Password baru (minimal 8 karakter). Example: newpassword123
     * @bodyParam new_password_confirmation string required Konfirmasi password baru (harus sama dengan new_password). Example: newpassword123
     *
     * @response 200 {"status":true,"message":"Password berhasil diubah","data":null,"errors":null}
     * @response 422 {"status":false,"message":"Form validation errors","errors":{"new_password":["Konfirmasi password tidak sesuai"]}}
     */
    public function changePassword(ChangePasswordRequest $request)
    {
        try {
            $this->changePasswordService->execute($request);

            return ResponseHelper::success(null, 'Password berhasil diubah');
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Reset password pengguna (Operator)
     *
     * Mereset password pengguna lain berdasarkan email. Hanya dapat diakses oleh role `school_operator`.
     *
     * @authenticated
     *
     * @bodyParam email string required Email pengguna terdaftar di sistem. Example: siswa@skaniga.com
     * @bodyParam new_password string required Password baru (minimal 8 karakter). Example: resetpass123
     * @bodyParam new_password_confirmation string required Konfirmasi password baru. Example: resetpass123
     *
     * @response 200 {"status":true,"message":"Password berhasil direset","data":null,"errors":null}
     * @response 403 {"message":"User does not have the right roles."}
     */
    public function resetPassword(ResetPasswordRequest $request)
    {
        try {
            $this->resetPasswordService->execute($request);

            return ResponseHelper::success(null, 'Password berhasil direset');
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Ubah email pengguna
     *
     * Memperbarui alamat email pengguna yang sedang login. Email wajib menggunakan domain `@skaniga.com`.
     *
     * @authenticated
     *
     * @bodyParam email string required Email baru berdomain @skaniga.com (unik, maks. 255 karakter). Example: baru@skaniga.com
     *
     * @response 200 {"status":true,"message":"Email berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000001","name":"Budi Santoso","email":"baru@skaniga.com","photo":null,"profile_type":"student","gender":{"value":"male","label":"Laki-laki"},"address":"Jl. Pendidikan No. 1","is_student":true,"is_employee":false},"errors":null}
     */
    public function changeEmail(UpdateEmailRequest $request)
    {
        try {
            $this->updateEmailService->execute($request);

            return ResponseHelper::success(
                new ProfileResource(auth()->user()->fresh()),
                'Email berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Ubah foto profil pengguna
     *
     * Mengunggah foto profil baru untuk user yang login (student atau employee). Gunakan `multipart/form-data`.
     *
     * @authenticated
     *
     * @bodyParam photo file required File gambar (jpeg, jpg, png, maks. 1048 KB).
     *
     * @response 200 {"status":true,"message":"Foto profil berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000001","name":"Budi Santoso","email":"budi@skaniga.com","photo":"http://localhost/storage/photos/avatar.jpg","profile_type":"student","gender":{"value":"male","label":"Laki-laki"},"address":"Jl. Pendidikan No. 1","is_student":true,"is_employee":false},"errors":null}
     */
    public function changePhoto(UpdatePhotoRequest $request)
    {
        try {
            $this->updatePhotoService->execute($request);

            return ResponseHelper::success(
                new ProfileResource(auth()->user()->fresh(['student', 'employee'])),
                'Foto profil berhasil diperbarui'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }

    /**
     * Ambil profil pengguna login
     *
     * Mengembalikan informasi profil pengguna yang sedang terautentikasi.
     *
     * @authenticated
     *
     * @response 200 {"status":true,"message":"Profil berhasil diambil","data":{"id":"9d6f4b12-0000-4000-8000-000000000001","name":"Budi Santoso","email":"budi@skaniga.com","photo":"http://localhost/storage/photos/avatar.jpg","profile_type":"student","gender":{"value":"male","label":"Laki-laki"},"address":"Jl. Pendidikan No. 1","is_student":true,"is_employee":false},"errors":null}
     */
    public function profile()
    {
        try {
            $user = auth()->user()->fresh(['student', 'employee']);

            return ResponseHelper::success(
                new ProfileResource($user),
                'Profil berhasil diambil'
            );
        } catch (\Throwable $th) {
            return ResponseHelper::error($th->getMessage(), $th->getCode() ?: 400);
        }
    }
}
