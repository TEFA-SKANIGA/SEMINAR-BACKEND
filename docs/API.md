# Dokumentasi REST API — Tefa SMKN 3 Pamekasan

## 1. Overview

- **Tujuan API:** Backend REST API untuk Sistem Informasi Sekolah dan Absensi RFID SMKN 3 Pamekasan (manajemen master data sekolah, siswa, guru/karyawan, kelas, jadwal pelajaran, aturan & tap RFID, perizinan siswa, cross-check absensi guru, monitoring BK, serta rekap wali kelas).
- **Base URL:** `{{BASE_URL}}/api`
- **Versi API:** Tidak menggunakan prefix versi URL (`TODO: perlu konfirmasi` penentuan versi semantik API resmi; `composer.json` masih skeleton Laravel `^11.0`).
- **Format Data:** `application/json` (kecuali endpoint upload file menggunakan `multipart/form-data` dan endpoint ekspor rekap mengembalikan `.xlsx`).
- **Rate Limit:** Maksimal `60` request/menit per `user_id` (jika login) atau IP address (grup middleware `api`).

---

## 2. Autentikasi

API menggunakan **Laravel Sanctum** (Personal Access Token / Bearer Token).

1. **Login:** Kirim `POST {{BASE_URL}}/api/auth/login` dengan `email` dan `password`. Token dikembalikan pada field `data.token`.
   - Login dibatasi maksimal **5 percobaan per 30 detik** per email (jika berlebih mengembalikan HTTP `429`).
   - Saat login berhasil, seluruh token lama user dihapus (`$user->tokens()->delete()`) lalu token baru diterbitkan.
2. **Mengirim Token:** Sertakan header pada setiap endpoint terproteksi:
   ```http
   Authorization: Bearer <token>
   Accept: application/json
   ```
3. **Refresh Token:** Tidak tersedia endpoint refresh token di kode. Jika token dicabut/kedaluwarsa, lakukan login ulang (`sanctum.expiration` bernilai `null` pada `config/sanctum.php`).
4. **Logout:** Kirim `POST {{BASE_URL}}/api/auth/logout` dengan Bearer token aktif untuk menghapus token saat ini (`currentAccessToken()->delete()`).

---

## 3. Role & Hak Akses

Berdasarkan middleware `auth:sanctum` dan `role:...` (Spatie Permission) pada `routes/api.php`:

| Role (`RoleEnum`) | Label | Prefix / Endpoint yang Dapat Diakses |
|---|---|---|
| Publik (Tanpa Auth) | - | `GET /school-logo`, `POST /auth/login`, `GET /attendance/rfids`, `GET /attendance/hours`, `POST /attendance/add`, `POST /attendance/mastercards-check` |
| Semua User Terautentikasi | - | `POST /auth/logout`, `GET /auth/profile`, `POST /auth/change-password`, `POST /auth/change-email`, `POST /auth/change-photo` |
| `school_operator` | Operator Sekolah | `POST /auth/reset-password`, `/dashboard/*`, `/school-information*`, `/roles`, `/religions`, `/majors`, `/level-classes`, `/subjects*`, `/school-years*`, `/semesters/active`, `/employees*`, `/students*`, `/classrooms*`, `/lesson-hours*`, `/lesson-schedules*`, `/attendance-rules*`, `/rfids*`, `/rfid-tap-history`, `/attendance/mastercards*` |
| `student` | Siswa | `/student/dashboard/*`, `/student/classroom-info`, `/student/attendance-history`, `/student/lesson-schedule/{day}`, `/student/attendance-permissions*` |
| `teacher` | Guru Pengajar | `/teacher/dashboard/*`, `/teacher/schedules/*`, `/teacher/attendances/form`, `/teacher/attendances/submit` |
| `counselor` | Bimbingan Konseling | `/counselor/dashboard/*`, `/counselor/attendance/*`, `/counselor/attendance-permissions*` |
| `homeroom_teacher` | Wali Kelas | `/homeroom-teacher/dashboard/*`, `/homeroom-teacher/summary-class/*` |
| `staff_tu`, `curriculum_coordinator` | Staff TU / Waka Kurikulum | Terdaftar di `RoleEnum` dan seeder, namun route grupnya masih dikomentari di `routes/api.php` (belum memiliki endpoint khusus). |

---

## 4. Konvensi Response, Error, Pagination & Filter

### Format Response Sukses (`ResponseHelper::success`)
```json
{
  "status": true,
  "message": "Pesan sukses",
  "data": {},
  "errors": null
}
```
> Pengecualian: `POST /api/attendance/add` menggunakan `LogStudentTapResource` langsung (`{ "data": { "status": "success", "message": "...", "summary": {...}, "details": [...] } }`), dan `POST /api/attendance/mastercards-check` mengembalikan `"status": "success"` alih-alih boolean `true`.

### Format Pagination (`ResponseHelper::pagination`)
```json
{
  "status": true,
  "message": "List data berhasil diambil",
  "data": [],
  "errors": null,
  "meta": {
    "current_page": 1,
    "per_page": 10,
    "total": 25,
    "last_page": 3
  }
}
```
> Beberapa endpoint mengembalikan pagination di dalam `data.pagination` (`counselor/attendance/monitoring-global`, `homeroom-teacher/summary-class/students`, `teacher/attendances/form`, `student/classroom-info`).

### Format Error

- **Validasi Gagal (`422` dari `ApiRequest`):**
  ```json
  {
    "status": false,
    "message": "Form validation errors",
    "errors": {
      "email": ["Email harus diisi."]
    }
  }
  ```
- **Error Bisnis / Helper (`400`, `401`, `403`, `404`, `409`, `422`, `429`, `500` dari `ResponseHelper::error` / `ResponseHelper::fromException`):**
  ```json
  {
    "status": false,
    "message": "Pesan error",
    "data": null,
    "errors": null
  }
  ```
  - `ResponseHelper::fromException` memetakan `ValidationException` menjadi HTTP `422` (dengan field `errors`), `ModelNotFoundException` menjadi HTTP `404`, dan `HttpExceptionInterface` menjadi status HTTP aslinya (termasuk `429`).
  - Saat `APP_DEBUG=false`, kode `500`, SQLSTATE, atau kode exception non-HTTP disamarkan menjadi HTTP `500` dengan pesan `"Terjadi kesalahan pada server."` dan dicatat ke log.
- **Belum Terautentikasi (`401` default Laravel Sanctum):**
  ```json
  {
    "message": "Unauthenticated."
  }
  ```
- **Role Tidak Sesuai (`403` default Spatie Permission):**
  ```json
  {
    "message": "User does not have the right roles."
  }
  ```
- **Model Tidak Ditemukan (`404` route model binding) / Server Error (`500`):** Mengikuti JSON exception handler default Laravel (`{ "message": "..." }`) atau `ResponseHelper::notFound()` jika ditangani di blok `catch`.

### Filter & Sort
- Umumnya menggunakan query `search`, `page`, `per_page` atau `limit`, serta filter domain (`status`, `date`, `year`, `major`, `classroom`, `school_year`, `role`, `type`).
- Pengurutan default di repository adalah `latest()` (`created_at DESC`) atau urutan waktu/hari (`order` / `checkin_time DESC` / `date DESC`); tidak ada parameter sort dinamis dari query string.

---

## 5. Daftar Endpoint

### Grup A — Autentikasi & Profil

#### 1. `POST /api/auth/login` — Login pengguna
- **Auth/Role:** Publik (tanpa token). Rate limit: 5 percobaan/30 detik per email.
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `email` | string | Wajib | `required\|email\|max:255` (otomatis lowercase & trim) |
| `password` | string | Wajib | `required\|string\|min:6\|max:100` |

- **Contoh Request:**
```bash
curl -X POST "{{BASE_URL}}/api/auth/login" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"email":"operator@skaniga.com","password":"password123"}'
```
- **Response `200`:**
```json
{
  "status": true,
  "message": "Login berhasil",
  "data": {
    "user": {
      "id": "9d6f4b12-0000-4000-8000-000000000001",
      "name": "Operator Sekolah",
      "email": "operator@skaniga.com",
      "image": "http://localhost/storage/default_image/teacher-boy.png",
      "employee_id": "9d6f4b12-0000-4000-8000-000000000002",
      "student_id": null,
      "roles": [{"id": "9d6f4b12-0000-4000-8000-000000000003", "value": "school_operator", "label": "Operator Sekolah"}]
    },
    "role": "school_operator",
    "token": "1|dummySanctumTokenExample"
  },
  "errors": null
}
```
- **Error:** `422` validasi / kredensial salah, `403` user tidak memiliki role, `429` terlalu banyak percobaan login.

#### 2. `POST /api/auth/logout` — Logout pengguna
- **Auth/Role:** `auth:sanctum` (semua role).
- **Parameter:** Tidak ada.
- **Contoh Request:**
```bash
curl -X POST "{{BASE_URL}}/api/auth/logout" -H "Authorization: Bearer <token>" -H "Accept: application/json"
```
- **Response `200`:** `{"status":true,"message":"Logout berhasil","data":null,"errors":null}`
- **Error:** `401` Unauthenticated.

#### 3. `GET /api/auth/profile` — Ambil profil user login
- **Auth/Role:** `auth:sanctum` (semua role).
- **Parameter:** Tidak ada.
- **Contoh Request:**
```bash
curl -X GET "{{BASE_URL}}/api/auth/profile" -H "Authorization: Bearer <token>" -H "Accept: application/json"
```
- **Response `200`:**
```json
{
  "status": true,
  "message": "Profil berhasil diambil",
  "data": {
    "id": "9d6f4b12-0000-4000-8000-000000000001",
    "name": "Ahmad Fauzi",
    "email": "0081234567@skaniga.com",
    "photo": "http://localhost/storage/default_image/student-boy.png",
    "profile_type": "student",
    "gender": {"value": "male", "label": "Laki-laki"},
    "address": "Jl. Trunojoyo No. 5",
    "is_student": true,
    "is_employee": false
  },
  "errors": null
}
```
- **Error:** `401` Unauthenticated.

#### 4. `POST /api/auth/change-password` — Ubah password mandiri
- **Auth/Role:** `auth:sanctum` (semua role).
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `current_password` | string | Wajib | `required\|string` |
| `new_password` | string | Wajib | `required\|string\|min:8\|confirmed` |
| `new_password_confirmation` | string | Wajib | Harus sama dengan `new_password` |

- **Contoh Request:**
```json
{"current_password":"oldpassword123","new_password":"newpassword123","new_password_confirmation":"newpassword123"}
```
- **Response `200`:** `{"status":true,"message":"Password berhasil diubah","data":null,"errors":null}`
- **Error:** `422` validasi atau password lama tidak sesuai, `401` Unauthenticated.

#### 5. `POST /api/auth/change-email` — Ubah email user login
- **Auth/Role:** `auth:sanctum` (semua role).
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `email` | string | Wajib | `required\|email\|max:255\|regex:/^[a-zA-Z0-9._%+-]+@skaniga\.com$/\|unique:users,email` (ignore user login) |

- **Contoh Request:** `{"email":"baru@skaniga.com"}`
- **Response `200`:** Mengembalikan `ProfileResource` dengan `"message": "Email berhasil diperbarui"`.
- **Error:** `422` validasi domain/unik, `401` Unauthenticated.

#### 6. `POST /api/auth/change-photo` — Ubah foto profil (`multipart/form-data`)
- **Auth/Role:** `auth:sanctum` (semua role yang memiliki relasi `student` atau `employee`).
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `photo` | file | Wajib | `required\|image\|mimes:jpeg,jpg,png\|max:1048` |

- **Contoh Request:**
```bash
curl -X POST "{{BASE_URL}}/api/auth/change-photo" -H "Authorization: Bearer <token>" -F "photo=@avatar.jpg"
```
- **Response `200`:** Mengembalikan `ProfileResource` dengan `"message": "Foto profil berhasil diperbarui"`.
- **Error:** `422` validasi file, `401` Unauthenticated.

#### 7. `POST /api/auth/reset-password` — Reset password user lain
- **Auth/Role:** `auth:sanctum` + `role:school_operator`.
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `email` | string | Wajib | `required\|email\|exists:users,email` |
| `new_password` | string | Wajib | `required\|string\|min:8\|confirmed` |
| `new_password_confirmation` | string | Wajib | Harus sama dengan `new_password` |

- **Contoh Request:** `{"email":"siswa@skaniga.com","new_password":"resetpass123","new_password_confirmation":"resetpass123"}`
- **Response `200`:** `{"status":true,"message":"Password berhasil direset","data":null,"errors":null}`
- **Error:** `401`, `403`, `422`.

---

### Grup B — Publik & Mesin RFID

#### 8. `GET /api/school-logo` — Logo sekolah publik
- **Auth/Role:** Publik.
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/school-logo" -H "Accept: application/json"`
- **Response `200`:**
```json
{"status":true,"message":"Logo sekolah berhasil diambil","data":[{"logo":"http://localhost/storage/logo/school.png","name":"SMKN 3 Pamekasan"}],"errors":null}
```
- **Error:** `404` jika gagal mengambil data.

#### 9. `GET /api/attendance/rfids` — Daftar semua kartu RFID & Mastercard
- **Auth/Role:** Publik.
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/attendance/rfids" -H "Accept: application/json"`
- **Response `200`:**
```json
{"status":true,"message":"List data all RFID berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000041","rfid":"0012345678","classroom":"X-RPL-1","name":"Ahmad Fauzi","type":"student"},{"id":"9d6f4b12-0000-4000-8000-000000000020","rfid":"0099887766","classroom":null,"name":null,"type":"mastercard"}],"errors":null}
```
- **Error:** `500` jika gagal.

#### 10. `GET /api/attendance/hours` — Daftar aturan jam absensi
- **Auth/Role:** Publik.
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/attendance/hours" -H "Accept: application/json"`
- **Response `200`:**
```json
{"status":true,"message":"Data List aturan kehadiran berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000030","day":"monday","checkin_start":"06:00:00","checkin_end":"07:15:00","checkout_start":"15:00:00","checkout_end":"17:00:00","is_holiday":false}],"errors":null}
```
- **Error:** `404` jika gagal.

#### 11. `POST /api/attendance/add` — Upload batch tap RFID siswa
- **Auth/Role:** Publik.
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `date` | string | Wajib | `required\|date` |
| `attendances` | array | Wajib | `required\|array\|min:1` |
| `attendances.*.rfid` | string | Wajib | `required\|string` |
| `attendances.*.type` | string | Wajib | `required\|in:student` |
| `attendances.*.time` | string | Wajib | `required\|date_format:H:i:s` |

- **Contoh Request:**
```json
{"date":"2026-01-15","attendances":[{"rfid":"0012345678","type":"student","time":"06:55:10"}]}
```
- **Response `200`:**
```json
{"data":{"status":"success","message":"Data absensi berhasil diupload","summary":{"total":1,"saved":1,"skipped":0},"details":[{"rfid":"0012345678","student_name":"Ahmad Fauzi","date":"2026-01-15","time":"06:55:10","type":"checkin","status":"hadir","status_label":"Hadir","result":"upload_created"}]}}
```
- **Error:** `422` validasi, `500` kegagalan proses.

#### 12. `GET /api/attendance/mastercards` — Daftar mastercard
- **Auth/Role:** `auth:sanctum` + `role:school_operator`.
- **Query Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `search` | string | Opsional | Filter substring kolom `rfid` |
| `page` | integer | Opsional | Halaman pagination (10 item/halaman) |

- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/attendance/mastercards?search=0012" -H "Authorization: Bearer <token>" -H "Accept: application/json"`
- **Response `200`:**
```json
{"status":true,"message":"List mastercard berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000020","rfid":"0012345678","created_at":"2026-01-15 08:00:00","updated_at":"2026-01-15 08:00:00"}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}
```
- **Error:** `401`, `403`, `404` jika gagal.

#### 13. `POST /api/attendance/mastercards` — Tambah mastercard
- **Auth/Role:** `auth:sanctum` + `role:school_operator`.
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `rfid` | string | Wajib | `required\|digits:10\|unique:mastercards,rfid (whereNull deleted_at)\|ValidRfidNumber` (cek API eksternal) |

- **Contoh Request:** `{"rfid":"0012345678"}`
- **Response `201`:** `{"status":true,"message":"Mastercard berhasil ditambahkan","data":{"id":"...","rfid":"0012345678","created_at":"2026-01-15 08:00:00","updated_at":"2026-01-15 08:00:00"},"errors":null}`
- **Error:** `401`, `403`, `422` validasi / RFID tidak valid di API eksternal, `400` error lain.

#### 14. `GET /api/attendance/mastercards/{mastercard}` — Detail mastercard
- **Auth/Role:** `auth:sanctum` + `role:school_operator`.
- **Path Parameter:** `mastercard` (string/UUID, wajib).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/attendance/mastercards/{id}" -H "Authorization: Bearer <token>" -H "Accept: application/json"`
- **Response `200`:** `{"status":true,"message":"Detail mastercard berhasil diambil","data":{"id":"...","rfid":"0012345678","created_at":"...","updated_at":"..."},"errors":null}`
- **Error:** `401`, `403`, `404` Mastercard tidak ditemukan.

#### 15. `PUT|PATCH /api/attendance/mastercards/{mastercard}` — Update mastercard
- **Auth/Role:** `auth:sanctum` + `role:school_operator`.
- **Path Parameter:** `mastercard` (string/UUID, wajib).
- **Body Parameter:** `rfid` (string, wajib, `required|digits:10|unique:mastercards,rfid (ignore mastercard)|ValidRfidNumber`).
- **Contoh Request:** `{"rfid":"0098765432"}`
- **Response `200`:** `{"status":true,"message":"Mastercard berhasil diperbarui","data":{"id":"9d6f4b12-0000-4000-8000-000000000020","rfid":"0098765432","created_at":"2026-01-15 08:00:00","updated_at":"2026-01-15 08:05:00"},"errors":null}`
- **Error:** `401`, `403`, `404` jika mastercard tidak ditemukan, `422` validasi, `400` error update.

#### 16. `DELETE /api/attendance/mastercards/{mastercard}` — Hapus mastercard
- **Auth/Role:** `auth:sanctum` + `role:school_operator`.
- **Path Parameter:** `mastercard` (string/UUID, wajib).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/attendance/mastercards/{id}" -H "Authorization: Bearer <token>" -H "Accept: application/json"`
- **Response `200`:** `{"status":true,"message":"Mastercard berhasil dihapus","data":null,"errors":null}`
- **Error:** `401`, `403`, `404` jika mastercard tidak ditemukan, `400` jika gagal menghapus.

#### 17. `POST /api/attendance/mastercards-check` — Cek validitas mastercard
- **Auth/Role:** Publik.
- **Body Parameter:** `rfid` (string, wajib, `required|string`).
- **Contoh Request:** `{"rfid":"0012345678"}`
- **Response `200`:** `{"status":"success","message":"Mastercard valid","data":null,"errors":null}`
- **Error:** `400` Mastercard tidak valid atau tidak ditemukan, `422` validasi.

---

### Grup C — Operator: Dashboard (`role:school_operator`)

Semua endpoint pada grup ini memerlukan `auth:sanctum` dan `role:school_operator`.

#### 18. `GET /api/dashboard/counters` — Ringkasan total master
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/dashboard/counters" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Counters dashboard","data":{"total_students":450,"total_employees":42,"total_majors":5,"total_classrooms":15},"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 19. `GET /api/dashboard/tap-history` — Aktivitas tap RFID terbaru hari ini
- **Parameter:** Tidak ada (limit internal 10).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/dashboard/tap-history" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Aktivitas Tap RFID","data":[{"id":"...","student_name":"Ahmad Fauzi","classroom":"X RPL 1","status":"hadir","status_label":"Hadir","checkin_time":"06:55"}],"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 20. `GET /api/dashboard/statistic-today` — Statistik kehadiran hari ini
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/dashboard/statistic-today" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Statistik kehadiran hari ini","data":{"total_students":450,"present":{"count":410,"percentage":91.11},"late":{"count":15,"percentage":3.33},"permission":{"count":10,"percentage":2.22},"absent":{"count":15,"percentage":3.33}},"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 21. `GET /api/dashboard/statistic-monthly` — Statistik kehadiran bulanan
- **Parameter:** Tidak ada (tahun berjalan).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/dashboard/statistic-monthly" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Statistik kehadiran bulanan","data":[{"month":"January","attendance_percentage":92.5}],"errors":null}`
- **Error:** `401`, `403`, `400`.

---

### Grup D — Operator: Sekolah & Master Data (`role:school_operator`)

#### 22. `GET /api/school-information` — Ambil info sekolah
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/school-information" -H "Authorization: Bearer <token>"`
- **Response `200`:**
```json
{"status":true,"message":"Data sekolah berhasil diambil","data":[{"id":"01j00000000000000000000001","logo":"http://localhost/storage/logo/school.png","name":"SMKN 3 Pamekasan","principal_name":"Drs. Ahmad","npsn":"20527173","phone":"0324322222","email":"info@smkn3pamekasan.sch.id","school_type":{"value":"smk","label":"SMK"},"accreditation":{"value":"a","label":"A"},"address":"Jl. Kabupaten No. 103"}],"errors":null}
```
- **Error:** `401`, `403`, `404`.

#### 23. `POST /api/school-information/update` — Perbarui info sekolah (`multipart/form-data`)
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `logo` | file | Opsional | `nullable\|image\|mimes:jpeg,png,jpg,gif,svg\|max:4096` |
| `name` | string | Opsional | `sometimes\|required\|string\|max:255` |
| `principal_name` | string | Opsional | `sometimes\|required\|string\|max:255` |
| `npsn` | string | Opsional | `sometimes\|required\|numeric\|digits:8\|unique:schools,npsn` |
| `phone` | string | Opsional | `sometimes\|nullable\|string\|max:15` |
| `email` | string | Opsional | `sometimes\|nullable\|email\|max:100` |
| `school_type` | string | Opsional | `sometimes\|nullable\|in:sd,smp,sma,smk,ma` |
| `accreditation` | string | Opsional | `sometimes\|nullable\|in:a,b,c,not_accredited` |
| `address` | string | Opsional | `sometimes\|nullable\|string\|max:500` |

- **Contoh Request:** `curl -X POST "{{BASE_URL}}/api/school-information/update" -H "Authorization: Bearer <token>" -F "name=SMKN 3 Pamekasan"`
- **Response `200`:**
```json
{"status":true,"message":"Data sekolah berhasil diperbarui","data":{"id":"01j00000000000000000000001","logo":"http://localhost/storage/logo/school.png","name":"SMKN 3 Pamekasan","principal_name":"Drs. Ahmad","npsn":"20527173","phone":"0324322222","email":"info@smkn3pamekasan.sch.id","school_type":{"value":"smk","label":"SMK"},"accreditation":{"value":"a","label":"A"},"address":"Jl. Kabupaten No. 103"},"errors":null}
```
- **Error:** `401`, `403`, `422`, `400`.

#### 24. `GET /api/roles` — Daftar role
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/roles" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"List data role berhasil diambil","data":[{"id":"...","name":"school_operator"}],"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 25. `GET /api/religions` — Daftar agama
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/religions" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"List data agama berhasil diambil","data":[{"id":"...","name":"Islam"}],"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 26. `GET /api/majors` — Daftar jurusan
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/majors" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"List data jurusan berhasil diambil","data":[{"id":"...","name":"Rekayasa Perangkat Lunak","code":"RPL"}],"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 27. `GET /api/level-classes` — Daftar tingkat kelas
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/level-classes" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"List data tingkat kelas berhasil diambil","data":[{"id":"...","name":"X","level_order":1}],"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 28. `GET /api/subjects` — Daftar mata pelajaran
- **Query Parameter:** `search` (string, opsional), `page` (integer, opsional; default **12** item/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/subjects?search=Matematika" -H "Authorization: Bearer <token>"`
- **Response `200`:**
```json
{"status":true,"message":"List data mata pelajaran berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000090","name":"Matematika"}],"errors":null,"meta":{"current_page":1,"per_page":12,"total":1,"last_page":1}}
```
- **Error:** `401`, `403`, `404`.

#### 29. `POST /api/subjects` — Tambah mata pelajaran
- **Body Parameter:** `name` (string, wajib, `required|string|max:20|unique:subjects,name (whereNull deleted_at)`).
- **Contoh Request:** `{"name":"Pemrograman Web"}`
- **Response `201`:** `{"status":true,"message":"Data Mata pelajaran berhasil ditambahkan","data":{"id":"...","name":"Pemrograman Web"},"errors":null}`
- **Error:** `401`, `403`, `422`, `500`.

#### 30. `GET /api/subjects/{subject}` — Detail mata pelajaran
- **Path Parameter:** `subject` (string/UUID, wajib).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/subjects/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Detail data mata pelajaran berhasil diambil","data":{"id":"...","name":"Pemrograman Web"},"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 31. `PUT|PATCH /api/subjects/{subject}` — Perbarui mata pelajaran
- **Path Parameter:** `subject` (string/UUID, wajib).
- **Body Parameter:** `name` (string, wajib, `required|string|max:20|unique:subjects,name` dengan ignore route param `{subject}` dan `whereNull('deleted_at')`).
- **Contoh Request:** `{"name":"Basis Data"}`
- **Response `200`:** `{"status":true,"message":"Data mata pelajaran berhasil diperbarui","data":{"id":"...","name":"Basis Data"},"errors":null}`
- **Error:** `401`, `403`, `404`, `422`, `500`.

#### 32. `DELETE /api/subjects/{subject}` — Hapus mata pelajaran
- **Path Parameter:** `subject` (string/UUID, wajib).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/subjects/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data mata pelajaran berhasil dihapus","data":null,"errors":null}`
- **Error:** `401`, `403`, `404`, `500`.

---

### Grup E — Operator: Tahun Ajaran & Semester (`role:school_operator`)

#### 33. `GET /api/school-years` — Daftar tahun ajaran
- **Query Parameter:** `search` (string, opsional), `limit` (integer, opsional, default `12`), `page` (integer, opsional).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/school-years?limit=12" -H "Authorization: Bearer <token>"`
- **Response `200`:**
```json
{"status":true,"message":"List data tahun ajaran berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000100","name":"2025/2026","active":true}],"errors":null,"meta":{"current_page":1,"per_page":12,"total":1,"last_page":1}}
```
- **Error:** `401`, `403`, `404`.

#### 34. `POST /api/school-years` — Buat tahun ajaran berikutnya otomatis
- **Parameter:** Tidak ada body parameter (menambah +1 tahun dari tahun ajaran terakhir & langsung mengaktifkannya).
- **Contoh Request:** `curl -X POST "{{BASE_URL}}/api/school-years" -H "Authorization: Bearer <token>"`
- **Response `201`:** `{"status":true,"message":"Data Tahun ajaran berhasil ditambahkan","data":{"id":"...","name":"2026/2027","active":true},"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 35. `GET /api/school-years/active` — Ambil tahun ajaran aktif
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/school-years/active" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data Tahun ajaran aktif berhasil diambil","data":{"id":"...","name":"2025/2026","active":true},"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 36. `POST /api/school-years/{id}/activate` — Aktifkan tahun ajaran
- **Path Parameter:** `id` (string/UUID, wajib).
- **Contoh Request:** `curl -X POST "{{BASE_URL}}/api/school-years/{id}/activate" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data Tahun ajaran berhasil diaktifkan","data":null,"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 37. `DELETE /api/school-years/{school_year}` — Hapus tahun ajaran
- **Path Parameter:** `school_year` (string/UUID, wajib).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/school-years/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data Tahun ajaran berhasil dihapus","data":null,"errors":null}`
- **Error:** `401`, `403`, `422` (tidak dapat menghapus tahun ajaran aktif).

#### 38. `GET /api/semesters/active` — Ambil semester aktif
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/semesters/active" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Semester aktif berhasil diambil","data":{"semester":"Ganjil","month":[7,8,9,10,11,12]},"errors":null}`
- **Error:** `401`, `403`.

---

### Grup F — Operator: Karyawan & Guru (`role:school_operator`)

#### 39. `GET /api/employees` — Daftar karyawan/guru
- **Query Parameter:** `search` (string, opsional; nama/NIP), `role` (string, opsional; pisah koma), `page` (integer, opsional; 15 item/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/employees?role=teacher" -H "Authorization: Bearer <token>"`
- **Response `200`:**
```json
{"status":true,"message":"Daftar karyawan berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso","email":"budi@skaniga.com","image":"http://localhost/storage/default_image/teacher-boy.png","gender":{"value":"male","label":"Laki-laki"},"phone_number":"081234567890","religion":{"id":"...","name":"Islam"},"nip":"198501012010011001","nik":"3528010101850001","birth_place":"Pamekasan","birth_date":"1985-01-01","address":"Jl. Jokotole No. 10","roles":[{"value":"teacher","label":"Guru Pengajar"}]}],"errors":null,"meta":{"current_page":1,"per_page":15,"total":1,"last_page":1}}
```
- **Error:** `401`, `403`, `500`.

#### 40. `POST /api/employees` — Tambah karyawan/guru (`multipart/form-data` atau JSON)
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `name` | string | Wajib | `required\|string\|max:255` |
| `email` | string | Wajib | `required\|email\|regex:/^[a-zA-Z0-9._%+-]+@skaniga\.com$/\|unique:users,email` |
| `image` | file | Opsional | `nullable\|mimes:png,jpg,jpeg\|max:1024` |
| `nip` | string | Wajib | `required\|string\|max:18\|unique:employees,nip` (menjadi password default) |
| `nik` | string | Opsional | `nullable\|string\|max:16` |
| `religion_id` | string | Wajib | `required\|exists:religions,id` |
| `gender` | string | Wajib | `required\|in:male,female` |
| `birth_date` | string | Wajib | `required\|date\|before:today` |
| `birth_place` | string | Wajib | `required\|string\|max:255` |
| `address` | string | Wajib | `required\|string\|max:500` |
| `phone_number` | string | Opsional | `nullable\|string\|max:20` |
| `roles` | array | Wajib | `required\|array\|min:1`, tiap item `in:school_operator,student,teacher,homeroom_teacher,counselor,staff_tu,curriculum_coordinator` |

- **Contoh Request:**
```json
{"name":"Budi Santoso","email":"budi@skaniga.com","nip":"198501012010011001","religion_id":"9d6f4b12-0000-4000-8000-000000000060","gender":"male","birth_date":"1985-01-01","birth_place":"Pamekasan","address":"Jl. Jokotole No. 10","roles":["teacher"]}
```
- **Response `201`:**
```json
{"status":true,"message":"Data karyawan berhasil dibuat","data":{"id":"9d6f4b12-0000-4000-8000-000000000110","name":"Budi Santoso","email":"budi@skaniga.com","image":"http://localhost/storage/default_image/teacher-boy.png","gender":{"value":"male","label":"Laki-laki"},"phone_number":null,"religion":{"id":"...","name":"Islam"},"nip":"198501012010011001","nik":null,"birth_place":"Pamekasan","birth_date":"1985-01-01","address":"Jl. Jokotole No. 10","roles":[{"value":"teacher","label":"Guru Pengajar"}]},"errors":null}
```
- **Error:** `422`, `400`, `401`, `403`.

#### 41. `GET /api/employees/{employee}` — Detail karyawan/guru
- **Path Parameter:** `employee` (string/UUID, wajib).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/employees/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Detail data karyawan berhasil diambil","data":{"id":"...","name":"Budi Santoso","email":"budi@skaniga.com","nip":"198501012010011001","roles":[{"value":"teacher","label":"Guru Pengajar"}]},"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 42. `PUT|PATCH /api/employees/{employee}` — Perbarui karyawan/guru
- **Path Parameter:** `employee` (string/UUID, wajib).
- **Body Parameter:** Sama seperti `POST /api/employees`, kecuali `image` maksimal `2048` KB dan unique `email`/`nip` mengabaikan record saat ini. *(Jika upload `image`, gunakan `POST` + `_method=PUT`).*
- **Contoh Request:** `{"name":"Budi Santoso, S.Pd","email":"budi@skaniga.com","nip":"198501012010011001","religion_id":"...","gender":"male","birth_date":"1985-01-01","birth_place":"Pamekasan","address":"Jl. Jokotole No. 10","roles":["teacher","homeroom_teacher"]}`
- **Response `200`:** `{"status":true,"message":"Data karyawan berhasil diperbarui","data":{"id":"...","name":"Budi Santoso, S.Pd","roles":[{"value":"teacher","label":"Guru Pengajar"},{"value":"homeroom_teacher","label":"Wali Kelas"}]},"errors":null}`
- **Error:** `401`, `403`, `422`, `400`.

#### 43. `DELETE /api/employees/{employee}` — Hapus karyawan/guru
- **Path Parameter:** `employee` (string/UUID, wajib).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/employees/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data karyawan berhasil dihapus","data":null,"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 44. `POST /api/employees-import` — Import karyawan/guru dari Excel (`multipart/form-data`)
- **Body Parameter:** `file` (file, wajib, `required|file|mimes:xlsx,xls,csv|max:5120`).
- **Kolom Excel:** `nama`, `nip`, `agama`, `jenis_kelamin` (`L`/`P`), `tempat_lahir`, `tanggal_lahir`, `alamat`, opsional: `nik`, `nomor_hp`. Semua baris terimpor otomatis diberi role `teacher`.
- **Contoh Request:** `curl -X POST "{{BASE_URL}}/api/employees-import" -H "Authorization: Bearer <token>" -F "file=@guru.xlsx"`
- **Response `201`:**
```json
{"status":true,"message":"Berhasil mengimport 10 guru ke sistem.","data":{"imported_count":10,"error_count":0,"errors":[]},"errors":null}
```
- **Error:** `401`, `403`, `422`, `400`.

---

### Grup G — Operator: Siswa (`role:school_operator`)

#### 45. `GET /api/students` — Daftar siswa
- **Query Parameter:** `search` (nama/NISN/kelas/jurusan/tahun ajaran), `classroom` (pisah koma), `major` (pisah koma), `school_year` (pisah koma), `page` (15 item/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/students?search=Ahmad" -H "Authorization: Bearer <token>"`
- **Response `200`:**
```json
{"status":true,"message":"List data siswa berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000041","name":"Ahmad Fauzi","email":"0081234567@skaniga.com","image":"http://localhost/storage/default_image/student-boy.png","nisn":"0081234567","gender":{"value":"male","label":"Laki-laki"},"religion":{"id":"...","name":"Islam"},"birth_date":"2009-05-12","birth_place":"Pamekasan","number_kk":"3528010101000001","number_akta":"123456789012","order_child":1,"count_siblings":2,"address":"Jl. Trunojoyo No. 5","classroom":{"id":"...","name":"X RPL 1","schoolYear":"2025/2026"},"rfid":{"id":"...","rfid":"0012345678"}}],"errors":null,"meta":{"current_page":1,"per_page":15,"total":1,"last_page":1}}
```
- **Error:** `401`, `403`, `404`.

#### 46. `POST /api/students` — Tambah siswa
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `name` | string | Wajib | `required\|string\|max:255` |
| `email` | string | Wajib | `required\|email\|regex:/^[a-zA-Z0-9._%+-]+@skaniga\.com$/\|unique:users,email` |
| `image` | file | Opsional | `nullable\|mimes:png,jpeg,jpg\|max:1024` |
| `nisn` | string | Wajib | `required\|numeric\|digits:10\|unique:students,nisn` (menjadi password default) |
| `religion_id` | string | Wajib | `required\|exists:religions,id` |
| `gender` | string | Wajib | `required\|in:male,female` |
| `birth_date` | string | Wajib | `required\|date\|before:today` |
| `birth_place` | string | Wajib | `required\|string\|max:255` |
| `address` | string | Wajib | `required\|string\|max:500` |
| `number_kk` | string | Opsional | `nullable\|numeric\|digits:16` |
| `number_akta` | string | Opsional | `nullable\|numeric\|digits_between:10,20` |
| `order_child` | integer | Opsional | `nullable\|integer\|min:0` |
| `count_siblings` | integer | Opsional | `nullable\|integer\|min:0` |

- **Contoh Request:**
```json
{"name":"Ahmad Fauzi","email":"0081234567@skaniga.com","nisn":"0081234567","religion_id":"9d6f4b12-0000-4000-8000-000000000060","gender":"male","birth_date":"2009-05-12","birth_place":"Pamekasan","address":"Jl. Trunojoyo No. 5"}
```
- **Response `201`:** `{"status":true,"message":"Data siswa berhasil dibuat","data":{"id":"...","name":"Ahmad Fauzi","nisn":"0081234567","classroom":{"message":"Siswa belum memiliki kelas aktif"},"rfid":{"message":"Siswa belum memiliki kartu RFID"}},"errors":null}`
- **Error:** `401`, `403`, `422`, `400`.

#### 47. `GET /api/students/{student}` — Detail siswa
- **Path Parameter:** `student` (string/UUID, wajib).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/students/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Detail data siswa berhasil diambil","data":{"id":"...","name":"Ahmad Fauzi","nisn":"0081234567","classroom":{"id":"...","name":"X RPL 1","schoolYear":"2025/2026"},"rfid":{"id":"...","rfid":"0012345678"}},"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 48. `PUT|PATCH /api/students/{student}` — Perbarui siswa
- **Path Parameter:** `student` (string/UUID, wajib).
- **Body Parameter:** Sama seperti `POST /api/students`, dengan `nisn` rule `sometimes`, `image` maks. `2048` KB, `order_child` min. `1`, dan unique `email`/`nisn` mengabaikan record saat ini.
- **Contoh Request:** `{"name":"Ahmad Fauzi","email":"0081234567@skaniga.com","nisn":"0081234567","religion_id":"...","gender":"male","birth_date":"2009-05-12","birth_place":"Pamekasan","address":"Jl. Trunojoyo No. 10"}`
- **Response `200`:** `{"status":true,"message":"Data siswa berhasil diperbarui","data":{"id":"...","name":"Ahmad Fauzi","address":"Jl. Trunojoyo No. 10"},"errors":null}`
- **Error:** `401`, `403`, `422`, `400`.

#### 49. `DELETE /api/students/{student}` — Hapus siswa
- **Path Parameter:** `student` (string/UUID, wajib).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/students/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data siswa berhasil dihapus","data":null,"errors":null}`
- **Error:** `401`, `403`, `400`.

---

### Grup H — Operator: Kelas & Siswa Kelas (`role:school_operator`)

#### 50. `GET /api/classrooms` — Daftar kelas
- **Query Parameter:** `search`, `major` (kode jurusan, mis. `RPL`), `level_class` (nama tingkat, mis. `X`), `school_year` (mis. `2025/2026`), `page` (9 item/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/classrooms?major=RPL" -H "Authorization: Bearer <token>"`
- **Response `200`:**
```json
{"status":true,"message":"List data kelas berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000120","name":"X RPL 1","slug":"X-RPL-1","major":{"name":"Rekayasa Perangkat Lunak","code":"RPL"},"school_year":"2025/2026","homeroom_teacher":"Budi Santoso","total_students":32}],"errors":null,"meta":{"current_page":1,"per_page":9,"total":1,"last_page":1}}
```
- **Error:** `401`, `403`, `400`.

#### 51. `POST /api/classrooms` — Buat kelas baru
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `name` | string | Wajib | `required\|string\|max:2` + unik per kombinasi jurusan, tingkat, tahun ajaran |
| `major_id` | string | Wajib | `required\|exists:majors,id` |
| `level_class_id` | string | Wajib | `required\|exists:level_classes,id` |
| `school_year_id` | string | Wajib | `required\|exists:school_years,id` |
| `homeroom_teacher_id` | string | Wajib | `required\|exists:employees,id` (wajib punya role `homeroom_teacher` & belum mengampu kelas di tahun ajaran sama) |

- **Contoh Request:** `{"name":"1","major_id":"...","level_class_id":"...","school_year_id":"...","homeroom_teacher_id":"..."}`
- **Response `201`:** `{"status":true,"message":"Data kelas berhasil dibuat","data":{"id":"...","name":"X RPL 1","slug":"X-RPL-1","major":{"name":"Rekayasa Perangkat Lunak","code":"RPL"},"school_year":"2025/2026","homeroom_teacher":"Budi Santoso","total_students":0},"errors":null}`
- **Error:** `401`, `403`, `422`, `400`.

#### 52. `GET /api/classrooms/{classroom}` — Detail kelas
- **Path Parameter:** `classroom` (string/UUID, wajib).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/classrooms/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Detail data kelas berhasil diambil","data":{"id":"...","name":"X RPL 1","slug":"X-RPL-1","major":{"name":"Rekayasa Perangkat Lunak","code":"RPL"},"school_year":"2025/2026","homeroom_teacher":"Budi Santoso","total_students":32},"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 53. `GET /api/classrooms/{classroomId}/students` — Daftar siswa di kelas
- **Path Parameter:** `classroomId` (string/UUID, wajib).
- **Query Parameter:** `search` (nama/NISN), `limit` (default `10`), `page`.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/classrooms/{classroomId}/students?limit=10" -H "Authorization: Bearer <token>"`
- **Response `200`:**
```json
{"status":true,"message":"List data siswa kelas berhasil diambil","data":[{"id":"9d6f4b12-0000-4000-8000-000000000041","image":"http://localhost/storage/default_image/student-boy.png","name":"Ahmad Fauzi","nisn":"0081234567","gender":"male","status":{"value":"active","label":"Aktif"},"rfid":{"id":"...","rfid":"0012345678"}}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}
```
- **Error:** `401`, `403`, `400`.

#### 54. `GET /api/classrooms/{classroomId}/students-available` — Daftar siswa tersedia
- **Path Parameter:** `classroomId` (string/UUID, wajib).
- **Query Parameter:** `search` (nama/NISN), `limit` (default `10`).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/classrooms/{classroomId}/students-available?limit=10" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data siswa tersedia berhasil diambil","data":[{"id":"...","name":"Siti Aminah"}],"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 55. `POST /api/classrooms/{classroomId}/students-add` — Tambah siswa ke kelas
- **Path Parameter:** `classroomId` (string/UUID, wajib).
- **Body Parameter:** `student_ids` (array UUID, wajib, `required|array|min:1`, tiap item `exists:students,id` dan belum aktif di kelas lain).
- **Contoh Request:** `{"student_ids":["9d6f4b12-0000-4000-8000-000000000042"]}`
- **Response `200`:** `{"status":true,"message":"Siswa berhasil ditambahkan ke kelas","data":[{"id":"...","name":"Siti Aminah","nisn":"0081234568","gender":"female","status":{"value":"active","label":"Aktif"},"rfid":{"id":null,"rfid":null,"message":"Siswa belum memiliki kartu RFID"}}],"errors":null}`
- **Error:** `401`, `403`, `422`, `400`.

#### 56. `DELETE /api/classrooms/{classroomId}/student-remove/{studentId}` — Keluarkan siswa dari kelas
- **Path Parameter:** `classroomId` (UUID), `studentId` (UUID).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/classrooms/{classroomId}/student-remove/{studentId}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Siswa berhasil dihapus dari kelas","data":[],"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 57. `POST /api/classrooms/{classroomId}/students-import` — Import siswa ke kelas dari Excel (`multipart/form-data`)
- **Path Parameter:** `classroomId` (string/UUID, wajib).
- **Body Parameter:** `file` (file, wajib, `required|file|mimes:xlsx,xls,csv|max:5120`).
- **Kolom Excel:** `nama`, `nisn`, `agama`, `jenis_kelamin` (`L`/`P`), `tempat_lahir`, `tanggal_lahir`, `alamat`, opsional: `nomor_kk`, `nomor_akta`, `anak_ke`, `jumlah_saudara`.
- **Contoh Request:** `curl -X POST "{{BASE_URL}}/api/classrooms/{classroomId}/students-import" -H "Authorization: Bearer <token>" -F "file=@siswa.xlsx"`
- **Response `201`:** `{"status":true,"message":"Berhasil mengimport 30 siswa ke kelas.","data":{"imported_count":30,"error_count":0,"errors":[]},"errors":null}`
- **Error:** `401`, `403`, `422`, `400`.

#### 58. `POST /api/classrooms/{classroomId}/promote` — Kenaikan kelas
- **Path Parameter:** `classroomId` (string/UUID kelas asal, wajib).
- **Body Parameter:** `homeroom_teacher_id` (string/UUID, wajib, `required|uuid|exists:employees,id` dengan role `homeroom_teacher`).
- **Contoh Request:** `{"homeroom_teacher_id":"9d6f4b12-0000-4000-8000-000000000110"}`
- **Response `200`:**
```json
{"status":true,"message":"Berhasil menaikkan 32 siswa dari X ke XI.","data":{"promotion":{"from_level":"X","to_level":"XI","from_school_year":"2025/2026","to_school_year":"2026/2027","students_promoted":32},"source_classroom":{"id":"...","name":"X RPL 1","level":"X","major":"Rekayasa Perangkat Lunak","school_year":"2025/2026","homeroom_teacher":"Budi Santoso"},"destination_classroom":{"id":"...","name":"XI RPL 1","level":"XI","major":"Rekayasa Perangkat Lunak","school_year":"2026/2027","homeroom_teacher":"Budi Santoso"}},"errors":null}
```
- **Error:** `401`, `403`, `409` sudah pernah dinaikkan di tahun ajaran target, `422` tidak ada tahun ajaran/tingkat berikutnya, kelas kosong, atau wali kelas bentrok di tahun ajaran tujuan, `500`.

---

### Grup I — Operator: Jam & Jadwal Pelajaran (`role:school_operator`)

#### 59. `POST /api/lesson-hours` — Tambah jam pelajaran/istirahat
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `day` | string | Wajib | `required\|in:monday,tuesday,wednesday,thursday,friday,saturday,sunday` |
| `start` | string | Wajib | `required\|date_format:H:i` (`HH.MM` dinormalisasi ke `HH:MM`) |
| `end` | string | Wajib | `required\|date_format:H:i\|after:start` |
| `is_lesson` | boolean | Wajib | `required\|boolean` |

- **Contoh Request:** `{"day":"monday","start":"07:00","end":"07:45","is_lesson":true}`
- **Response `201`:** `{"status":true,"message":"Data jam pelajaran berhasil dibuat","data":{"id":"...","day":{"value":"monday","label":"Senin"},"name":"Jam ke - 1","start_time":"07:00","end_time":"07:45","time_range":"07:00 - 07:45","is_lesson":true,"order":1,"type_label":"Jam Pelajaran"},"errors":null}`
- **Error:** `401`, `403`, `422` validasi / waktu bentrok dengan jam pelajaran lain di hari yang sama, `400`.

#### 60. `GET /api/lesson-hours/{day}` — Daftar jam pelajaran per hari
- **Path Parameter:** `day` (`monday`..`sunday`).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/lesson-hours/monday" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data jam pelajaran untuk hari monday berhasil diambil","data":[{"id":"...","name":"Jam ke - 1","start_time":"07:00","end_time":"07:45","is_lesson":true,"order":1}],"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 61. `PUT|PATCH /api/lesson-hours/{lesson_hour}` — Perbarui jam pelajaran
- **Path Parameter:** `lesson_hour` (string/UUID, wajib).
- **Body Parameter:** `start` (`required|date_format:H:i`), `end` (`required|date_format:H:i|after:start`).
- **Contoh Request:** `{"start":"07:15","end":"08:00"}`
- **Response `200`:** `{"status":true,"message":"Data jam pelajaran berhasil diperbarui","data":{"id":"...","start_time":"07:15","end_time":"08:00"},"errors":null}`
- **Error:** `401`, `403`, `404`, `422` validasi / waktu bentrok dengan jam pelajaran lain di hari yang sama, `400`.

#### 62. `DELETE /api/lesson-hours/{lesson_hour}` — Hapus jam pelajaran
- **Path Parameter:** `lesson_hour` (string/UUID, wajib).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/lesson-hours/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data jam pelajaran berhasil dihapus","data":null,"errors":null}`
- **Error:** `401`, `403`, `404`, `422` jika jam pelajaran sedang dipakai di `lesson_schedules`, `400`.

#### 63. `POST /api/lesson-schedules` — Buat jadwal pelajaran
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `classroom_id` | string | Wajib | `required\|exists:classrooms,id` |
| `day` | string | Wajib | `required\|in:monday..sunday` |
| `subject_id` | string | Wajib | `required\|exists:subjects,id` |
| `teacher_id` | string | Wajib | `required\|exists:employees,id` |
| `lesson_hour_id` | string | Wajib | `required\|exists:lesson_hours,id` |

- **Contoh Request:** `{"classroom_id":"...","day":"monday","subject_id":"...","teacher_id":"...","lesson_hour_id":"..."}`
- **Response `201`:** `{"status":true,"message":"Data Jadwal pelajaran berhasil disimpan","data":{"id":"...","day":{"value":"monday","label":"Senin"},"classroom":{"id":"...","name":"X RPL 1"},"lesson_hour":{"id":"...","name":"Jam ke - 1","time":"07:00 - 07:45"},"subject":{"id":"...","name":"Matematika"},"teacher":{"id":"...","name":"Budi Santoso"}},"errors":null}`
- **Error:** `401`, `403`, `422` validasi / bentrok kelas atau guru di hari dan jam yang sama, `400`.

#### 64. `GET /api/lesson-schedules/{classroomId}/schedules/{day}` — Jadwal kelas per hari
- **Path Parameter:** `classroomId` (UUID), `day` (`monday`..`sunday`).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/lesson-schedules/{classroomId}/schedules/monday" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data jadwal pelajaran kelas per hari berhasil diambil","data":{"classroom":{"id":"...","name":"X RPL 1"},"day":{"value":"monday","label":"Senin"},"schedules":[{"id":"...","lesson_hour":{"id":"...","name":"Jam ke - 1","time":"07:00 - 07:45"},"subject":{"id":"...","name":"Matematika"},"teacher":{"id":"...","name":"Budi Santoso"}}]},"errors":null}`
- **Error:** `401`, `403`, `404`, `400`.

#### 65. `PUT|PATCH /api/lesson-schedules/{lesson_schedule}` — Perbarui jadwal pelajaran
- **Path Parameter:** `lesson_schedule` (string/UUID, wajib).
- **Body Parameter:** Sama seperti `POST /api/lesson-schedules` dengan rule `sometimes|required|...`.
- **Contoh Request:** `{"day":"tuesday"}`
- **Response `200`:** `{"status":true,"message":"Data Jadwal pelajaran berhasil diperbarui","data":{"id":"...","day":{"value":"tuesday","label":"Selasa"}},"errors":null}`
- **Error:** `401`, `403`, `404`, `422` validasi / bentrok kelas atau guru, `400`.

#### 66. `DELETE /api/lesson-schedules/{lesson_schedule}` — Hapus jadwal pelajaran
- **Path Parameter:** `lesson_schedule` (string/UUID, wajib).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/lesson-schedules/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data Jadwal pelajaran berhasil dihapus","data":null,"errors":null}`
- **Error:** `401`, `403`, `404`, `400`.

---

### Grup J — Operator: Aturan Absensi & RFID (`role:school_operator`)

#### 67. `POST /api/attendance-rules` — Buat aturan absensi harian
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `day` | string | Wajib | `required\|in:monday..sunday` |
| `is_holiday` | boolean | Opsional | `sometimes\|boolean` |
| `checkin_start` | string | Kondisional | `required_if:is_holiday,false\|nullable\|date_format:H:i` |
| `checkin_end` | string | Kondisional | `required_if:is_holiday,false\|nullable\|date_format:H:i\|after:checkin_start` |
| `checkout_start` | string | Kondisional | `required_if:is_holiday,false\|nullable\|date_format:H:i\|after:checkin_end` |
| `checkout_end` | string | Kondisional | `required_if:is_holiday,false\|nullable\|date_format:H:i\|after:checkout_start` |

- **Contoh Request:** `{"day":"monday","is_holiday":false,"checkin_start":"06:00","checkin_end":"07:15","checkout_start":"15:00","checkout_end":"17:00"}`
- **Response `201`:** `{"status":true,"message":"Data aturan kehadiran berhasil disimpan","data":{"id":"...","day":{"value":"monday","label":"Senin"},"checkin_start":"06:00:00","checkin_end":"07:15:00","checkout_start":"15:00:00","checkout_end":"17:00:00","is_holiday":false},"errors":null}`
- **Error:** `401`, `403`, `409` aturan kehadiran untuk hari tersebut sudah ada, `422` validasi / rentang waktu tidak valid, `400`.

#### 68. `GET /api/attendance-rules/{day}` — Detail aturan absensi per hari
- **Path Parameter:** `day` (`monday`..`sunday`).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/attendance-rules/monday" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data aturan kehadiran berhasil diambil","data":{"id":"...","day":{"value":"monday","label":"Senin"},"checkin_start":"06:00:00","checkin_end":"07:15:00","checkout_start":"15:00:00","checkout_end":"17:00:00","is_holiday":false},"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 69. `PUT /api/attendance-rules/{day}` — Update aturan absensi per hari
- **Path Parameter:** `day` (`monday`..`sunday`).
- **Body Parameter:** Sama seperti `POST /api/attendance-rules` tanpa `day`.
- **Contoh Request:** `{"is_holiday":false,"checkin_start":"06:15","checkin_end":"07:30","checkout_start":"15:00","checkout_end":"17:00"}`
- **Response `200`:** `{"status":true,"message":"Data aturan kehadiran berhasil diperbarui","data":{"id":"...","day":{"value":"monday","label":"Senin"},"checkin_start":"06:15:00","checkin_end":"07:30:00"},"errors":null}`
- **Error:** `401`, `403`, `404` aturan kehadiran untuk hari tersebut tidak ditemukan, `422` validasi / field waktu wajib diisi atau rentang waktu tidak valid, `400`.

#### 70. `GET /api/rfid-tap-history` — Riwayat tap RFID
- **Query Parameter:** `per_page` (default `10`), `search` (nama siswa/kelas), `status` (`hadir`, `terlambat`, `alpha`, `izin`, `sakit`), `page`.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/rfid-tap-history?per_page=10&status=hadir" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"History Tap RFID","data":[{"id":"...","student_name":"Ahmad Fauzi","classroom":"X RPL 1","date":"2026-01-15","status":"hadir","status_label":"Hadir","checkin_time":"06:55"}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}`
- **Error:** `401`, `403`, `400`.

#### 71. `GET /api/rfids` — Daftar kartu RFID
- **Query Parameter:** `search` (nomor RFID/nama siswa), `page` (10 item/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/rfids?search=0012" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"List data RFID berhasil diambil","data":[{"id":"...","rfid":"0012345678","status":{"value":"active","label":"Aktif"},"student":{"id":"...","name":"Ahmad Fauzi"}}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}`
- **Error:** `401`, `403`, `500`.

#### 72. `POST /api/rfids` — Daftarkan kartu RFID siswa
- **Body Parameter:** `rfid` (`required|min:7|max:15|unique:rfids,rfid|ValidRfidNumber`), `student_id` (`required|exists:students,id`), `status` (`sometimes|in:active,inactive`).
- **Contoh Request:** `{"rfid":"0012345678","student_id":"9d6f4b12-0000-4000-8000-000000000041","status":"active"}`
- **Response `201`:** `{"status":true,"message":"Data RFID berhasil ditambahkan","data":{"id":"...","rfid":"0012345678","status":{"value":"active","label":"Aktif"},"student":{"id":"...","name":"Ahmad Fauzi"}},"errors":null}`
- **Error:** `401`, `403`, `422` validasi / nomor RFID sudah terdaftar / siswa sudah memiliki kartu RFID, `400`.

#### 73. `GET /api/rfids/students-available` — Siswa tanpa kartu RFID
- **Query Parameter:** `search` (nama siswa), `limit` (default `10`).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/rfids/students-available?limit=10" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data siswa yang tersedia berhasil diambil","data":[{"id":"...","name":"Ahmad Fauzi"}],"errors":null}`
- **Error:** `401`, `403`, `500`.


#### 74. `PUT|PATCH /api/rfids/{rfid}` — Tetapkan siswa ke kartu RFID
- **Path Parameter:** `rfid` (string/UUID, wajib).
- **Body Parameter:** `student_id` (`required|exists:students,id`).
- **Contoh Request:** `{"student_id":"9d6f4b12-0000-4000-8000-000000000041"}`
- **Response `200`:** `{"status":true,"message":"Data Siswa berhasil ditetapkan ke RFID","data":{"id":"...","rfid":"0012345678","status":{"value":"active","label":"Aktif"},"student":{"id":"...","name":"Ahmad Fauzi"}},"errors":null}`
- **Error:** `401`, `403`, `404`, `422` validasi / RFID sudah memiliki pengguna / siswa sudah memiliki kartu RFID, `400`.

#### 75. `DELETE /api/rfids/{rfid}` — Lepas siswa dari kartu RFID
- **Path Parameter:** `rfid` (string/UUID, wajib).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/rfids/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data Pengguna RFID berhasil dihapus, nomor RFID tetap tersimpan","data":{"id":"...","rfid":"0012345678","status":{"value":"inactive","label":"Tidak Aktif"},"student":null},"errors":null}`
- **Error:** `401`, `403`, `400`.

---

### Grup K — Siswa (`role:student`)

Semua endpoint pada grup ini memerlukan `auth:sanctum` dan `role:student`.

#### 76. `GET /api/student/dashboard/attendance-summary` — Ringkasan absensi siswa
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/student/dashboard/attendance-summary" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Ringkasan absensi","data":{"hadir":45,"telat":3,"izin":2,"alpha":1},"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 77. `GET /api/student/dashboard/attendance-monthly` — Statistik bulanan siswa
- **Query Parameter:** `year` (integer, opsional, default tahun berjalan).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/student/dashboard/attendance-monthly?year=2026" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Statistik absensi bulanan","data":[{"month":1,"label":"Januari","hadir":20,"telat":1,"alpha":0}],"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 78. `GET /api/student/classroom-info` — Info kelas & teman sekelas
- **Query Parameter:** `page` (integer, opsional; 12 teman sekelas/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/student/classroom-info?page=1" -H "Authorization: Bearer <token>"`
- **Response `200`:**
```json
{"status":true,"message":"Informasi kelas berhasil diambil","data":{"classroom":{"id":"...","name":"X RPL 1","school_year":"2025/2026","homeroom_teacher":{"id":"...","name":"Budi Santoso","image":"..."},"total_students":32},"classmates":{"Students":[{"id":"...","name":"Siti Aminah","image":"..."}],"pagination":{"current_page":1,"per_page":12,"total":31,"last_page":3,"from":1,"to":12}}},"errors":null}
```
- **Error:** `401`, `403`, `404` siswa tidak memiliki kelas aktif, `400`.
- **Query Parameter:** `page` (integer, opsional; 10 item/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/student/attendance-history?page=1" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Riwayat absensi berhasil diambil","data":[{"day":{"value":"monday","label":"Senin"},"date":"2026-01-15","status":{"value":"hadir","label":"Hadir"},"check_in":"06:55","check_out":"15:10"}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}`
- **Error:** `401`, `403`, `500`.

#### 80. `GET /api/student/lesson-schedule/{day}` — Jadwal pelajaran siswa per hari
- **Path Parameter:** `day` (`monday`..`sunday`).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/student/lesson-schedule/monday" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Jadwal pelajaran berhasil diambil","data":{"classroom":{"id":"...","name":"X RPL 1"},"day":{"value":"monday","label":"Senin"},"schedules":[{"id":"...","lesson_hour":{"name":"Jam ke - 1","time":"07:00 - 07:45"},"subject":"Matematika","teacher":"Budi Santoso"}]},"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 81. `GET /api/student/attendance-permissions` — Daftar izin siswa
- **Query Parameter:** `status` (`pending`, `approved`, `rejected`; nilai tidak valid diabaikan), `start_date` (`YYYY-MM-DD`), `end_date` (`YYYY-MM-DD`), `page`.
- **Pagination Kondisional:** Default **15** item/halaman tanpa filter `status` (termasuk jika `status` tidak valid), **3** item/halaman saat `status=pending`, dan **5** item/halaman saat `status=approved` atau `status=rejected`.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/student/attendance-permissions?status=approved" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data izin berhasil diambil","data":[{"id":"...","student":{"id":"...","name":"Ahmad Fauzi","image":"..."},"classroom":{"id":"...","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Jan-2026","end":"16-Jan-2026"},"counselor":{"id":"...","name":"Guru BK","verified_at":"15-Jan-2026"},"status":{"value":"approved","label":"Disetujui"},"reason":"Demam tinggi."}],"errors":null,"meta":{"current_page":1,"per_page":5,"total":1,"last_page":1}}`
- **Error:** `401`, `403`, `422`, `500`.

#### 82. `POST /api/student/attendance-permissions` — Ajukan izin siswa (`multipart/form-data`)
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `type` | string | Wajib | `required`, enum `sick`, `permission`, `dispensation` |
| `start_date` | string | Wajib | `required\|date\|after_or_equal:today` |
| `end_date` | string | Wajib | `required\|date\|after_or_equal:start_date` |
| `reason` | string | Wajib | `required\|string\|min:10\|max:500` |
| `proof` | file | Opsional | `nullable\|file\|mimes:jpg,jpeg,png,pdf\|max:2048` |

- **Contoh Request:** `curl -X POST "{{BASE_URL}}/api/student/attendance-permissions" -H "Authorization: Bearer <token>" -F "type=sick" -F "start_date=2026-12-15" -F "end_date=2026-12-16" -F "reason=Sakit demam dan butuh istirahat."`
- **Response `201`:** `{"status":true,"message":"Izin berhasil diajukan","data":{"id":"...","proof":null,"student":{"id":"...","name":"Ahmad Fauzi","image":"..."},"classroom":{"id":"...","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Dec-2026","end":"16-Dec-2026"},"counselor":{"message":"Menunggu verifikasi oleh konselor","status":"pending"},"status":{"value":"pending","label":"Menunggu"},"reason":"Sakit demam dan butuh istirahat."},"errors":null}`
- **Error:** `401`, `403`, `422`, `400`.

#### 83. `GET /api/student/attendance-permissions/pending` — Daftar izin pending siswa
- **Query Parameter:** `page` (3 item/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/student/attendance-permissions/pending" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data izin pending berhasil diambil","data":[{"id":"...","student":{"id":"...","name":"Ahmad Fauzi"},"classroom":{"id":"...","name":"X RPL 1"},"date":{"start":"15-Dec-2026","end":"16-Dec-2026"},"type":{"value":"sick","label":"Sakit"},"status":{"value":"pending","label":"Menunggu"},"reason":"Sakit demam dan butuh istirahat."}],"errors":null,"meta":{"current_page":1,"per_page":3,"total":1,"last_page":1}}`
- **Error:** `401`, `403`, `500`.

#### 84. `GET /api/student/attendance-permissions/{attendance_permission}` — Detail izin siswa
- **Path Parameter:** `attendance_permission` (string/UUID, wajib).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/student/attendance-permissions/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Detail izin berhasil diambil","data":{"id":"...","proof":"http://localhost/storage/proof/surat.jpg","student":{"id":"...","name":"Ahmad Fauzi","image":"..."},"classroom":{"id":"...","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"date":{"start":"15-Dec-2026","end":"16-Dec-2026"},"counselor":{"message":"Menunggu verifikasi oleh konselor","status":"pending"},"status":{"value":"pending","label":"Menunggu"},"reason":"Sakit demam dan butuh istirahat."},"errors":null}`
- **Error:** `401`, `403`, `404` tidak ditemukan atau milik siswa lain.

#### 85. `DELETE /api/student/attendance-permissions/{attendance_permission}` — Hapus izin pending siswa
- **Path Parameter:** `attendance_permission` (string/UUID, wajib).
- **Contoh Request:** `curl -X DELETE "{{BASE_URL}}/api/student/attendance-permissions/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Izin berhasil dihapus","data":null,"errors":null}`
- **Error:** `401`, `403`, `404` tidak ditemukan atau milik siswa lain, `422` jika izin bukan berstatus `pending` (`ValidationException`), `400`.

---

### Grup L — Guru Pengajar (`role:teacher`)

Semua endpoint pada grup ini memerlukan `auth:sanctum` dan `role:teacher`.

#### 86. `GET /api/teacher/dashboard/schedule-today` — Jadwal mengajar hari ini
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/teacher/dashboard/schedule-today" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Jadwal mengajar hari ini berhasil diambil","data":[{"id":"...","day":{"value":"monday","label":"Senin"},"lesson_order":1,"time":"07:00 - 07:45","lesson_hour":{"id":"...","name":"Jam ke - 1","is_lesson":true},"classroom":{"id":"...","name":"X RPL 1"},"subject":{"id":"...","name":"Matematika"},"has_cross_checked":false,"can_cross_check":true}],"errors":null}`
- **Error:** `401`, `403`, `500`.

#### 87. `GET /api/teacher/dashboard/classrooms-today` — Kelas mengajar hari ini
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/teacher/dashboard/classrooms-today" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Daftar kelas mengajar hari ini berhasil diambil","data":[{"id":"...","name":"X RPL 1","school_year":"2025/2026","day":{"value":"monday","label":"Senin"},"homeroom_teacher":{"id":"...","name":"Budi Santoso"},"lesson":{"order":2,"order_display":"1 - 2","date":"2026-01-15"},"has_cross_checked":false,"students":{"total":32}}],"errors":null}`
- **Error:** `401`, `403`, `500`.

#### 88. `GET /api/teacher/schedules/{day}` — Jadwal mengajar per hari
- **Path Parameter:** `day` (`monday`, `tuesday`, `wednesday`, `thursday`, `friday`).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/teacher/schedules/monday" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Jadwal mengajar berhasil diambil","data":[{"id":"...","day":{"value":"monday","label":"Senin"},"lesson_order":1,"time":"07:00 - 07:45","lesson_hour":{"id":"...","name":"Jam ke - 1","is_lesson":true},"classroom":{"id":"...","name":"X RPL 1"},"subject":{"id":"...","name":"Matematika"},"has_cross_checked":false,"can_cross_check":true}],"errors":null}`
- **Error:** `401`, `403`, `400` jika hari tidak valid, `500`.

#### 89. `GET /api/teacher/schedules/classrooms/{day}` — Kelas mengajar per hari
- **Path Parameter:** `day` (`monday`, `tuesday`, `wednesday`, `thursday`, `friday`).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/teacher/schedules/classrooms/monday" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Daftar kelas mengajar berhasil diambil","data":[{"id":"...","name":"X RPL 1","school_year":"2025/2026","day":{"value":"monday","label":"Senin"},"homeroom_teacher":{"id":"...","name":"Budi Santoso"},"lesson":{"order":2,"order_display":"1 - 2","date":"2026-01-15"},"has_cross_checked":false,"students":{"total":32}}],"errors":null}`
- **Error:** `401`, `403`, `400` jika hari tidak valid, `500`.

#### 90. `GET /api/teacher/attendances/form` — Form cross-check absensi kelas
- **Query Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `classroom_id` | string | Wajib | `required\|exists:classrooms,id` |
| `date` | string | Wajib | `required\|date\|date_format:Y-m-d` |
| `lesson_order` | integer | Wajib | `required\|integer` |
| `search` | string | Opsional | `sometimes\|string\|max:100` |
| `limit` | integer | Opsional | `sometimes\|integer\|min:1\|max:50` (default `20`) |

- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/teacher/attendances/form?classroom_id={id}&date=2026-01-15&lesson_order=1" -H "Authorization: Bearer <token>"`
- **Response `200`:**
```json
{"status":true,"message":"Data absensi kelas berhasil diambil","data":{"date":"2026-01-15","lesson_order":1,"classroom":{"id":"...","name":"X RPL 1","level":"X","major":"RPL","school_year":"2025/2026","homeroom_teacher":{"id":"...","name":"Budi Santoso"}},"lesson_schedule":{"id":"...","day":"monday","day_label":"Senin","subject":{"id":"...","name":"Matematika"},"teacher":{"id":"...","name":"Budi Santoso"},"lesson_hour":{"id":"...","start_time":"07:00:00","end_time":"07:45:00","name":"Jam ke - 1"}},"submission_status":{"has_submitted":false,"submitted_at":null,"can_resubmit":true},"students":[{"id":"...","name":"Ahmad Fauzi","nisn":"0081234567","is_locked":false,"attendance_status":{"code":null,"label":"Belum Absen","is_final":false,"proof":null},"arrival_info":{"status":"hadir","checkin_time":"06:55:00","checkout_time":null}}],"pagination":{"current_page":1,"last_page":1,"per_page":20,"total":1}},"errors":null}
```
- **Error:** `401`, `403`, `422`, `404`.

#### 91. `POST /api/teacher/attendances/submit` — Submit cross-check absensi kelas
- **Body Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `classroom_id` | string | Wajib | `required\|exists:classrooms,id` |
| `lesson_schedule_id` | string | Wajib | `required\|exists:lesson_schedules,id` |
| `subject_id` | string | Wajib | `required\|exists:subjects,id` |
| `date` | string | Wajib | `required\|date\|date_format:Y-m-d` |
| `lesson_order` | integer | Wajib | `required\|integer\|min:1` |
| `attendances` | array | Wajib | `required\|array\|min:1` |
| `attendances.*.student_id` | string | Wajib | `required\|exists:students,id` |
| `attendances.*.status` | string | Wajib | `required\|in:hadir,terlambat,izin,sakit,alpha` |

- **Contoh Request:**
```json
{"classroom_id":"...","lesson_schedule_id":"...","subject_id":"...","date":"2026-01-15","lesson_order":1,"attendances":[{"student_id":"...","status":"hadir"}]}
```
- **Response `201`:** `{"status":true,"message":"Absensi berhasil disimpan","data":[{"id":"...","student_id":"...","date":"2026-01-15","lesson_order":1,"attendance_type":"cross_check","status":"hadir","proof":"class","is_final":true}],"errors":null}`
- **Error:** `401`, `403`, `422`, `500`.

---

### Grup M — Guru BK / Counselor (`role:counselor`)

Semua endpoint pada grup ini memerlukan `auth:sanctum` dan `role:counselor`.

#### 92. `GET /api/counselor/dashboard/attendance-counts` — Jumlah status kehadiran hari ini
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/counselor/dashboard/attendance-counts" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Statistic attendance","data":{"hadir":410,"telat":15,"izin":10,"alpha":15,"total_students_recorded":450},"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 93. `GET /api/counselor/dashboard/high-alpha-students` — Siswa dengan alpha >= 3
- **Query Parameter:** `limit` (integer, opsional, default `10`).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/counselor/dashboard/high-alpha-students?limit=10" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Students with high alpha","data":[{"id":"...","name":"Ahmad Fauzi","classroom":"X RPL 1","status":"Alpha","total_alpha":5}],"errors":null}`
- **Error:** `401`, `403`, `400`.

#### 94. `GET /api/counselor/attendance/monitoring-global` — Monitoring kehadiran global
- **Query Parameter:** `date` (default hari ini), `search` (nama/NISN), `status` (`hadir`, `terlambat`, `izin`, `sakit`, `alpha`), `per_page` (default `10`), `page`.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/counselor/attendance/monitoring-global?date=2026-01-15" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Monitoring kehadiran global berhasil diambil","data":{"students":[{"student_name":"Ahmad Fauzi","classroom":"X RPL 1","hadir":18,"izin":1,"sakit":1,"alpha":0}],"pagination":{"current_page":1,"per_page":10,"total":1,"last_page":1}},"errors":null}`
- **Error:** `401`, `403`, `500`.

#### 95. `GET /api/counselor/attendance/statistic-global` — Statistik kehadiran global
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/counselor/attendance/statistic-global" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Statistik kehadiran global berhasil diambil","data":{"counts":{"hadir":4200,"terlambat":150,"izin":120,"alpha":80,"total":4550},"percentages":{"hadir":92.31,"terlambat":3.3,"izin":2.64,"alpha":1.76}},"errors":null}`
- **Error:** `401`, `403`, `500`.

#### 96. `GET /api/counselor/attendance/statistic-monthly` — Statistik kehadiran bulanan
- **Query Parameter:** `year` (integer, opsional, default tahun berjalan).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/counselor/attendance/statistic-monthly?year=2026" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Statistik kehadiran bulanan berhasil diambil","data":[{"month":1,"hadir":410,"terlambat":12,"izin":8,"alpha":5}],"errors":null}`
- **Error:** `401`, `403`, `500`.

#### 97. `GET /api/counselor/attendance-permissions` — Daftar pengajuan izin siswa
- **Query Parameter:** `search` (nama siswa), `classroom` (pisah koma), `type` (`sick`, `permission`, `dispensation`), `status` (`pending`, `approved`, `rejected`), `page` (10 item/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/counselor/attendance-permissions?status=pending" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data izin berhasil diambil","data":[{"id":"...","student":{"id":"...","name":"Ahmad Fauzi","image":"..."},"classroom":{"id":"...","name":"X RPL 1"},"type":{"value":"sick","label":"Sakit"},"status":{"value":"pending","label":"Menunggu"},"reason":"Demam tinggi."}],"errors":null,"meta":{"current_page":1,"per_page":10,"total":1,"last_page":1}}`
- **Error:** `401`, `403`, `500`.

#### 98. `GET /api/counselor/attendance-permissions/pending` — Daftar izin pending
- **Query Parameter:** `page` (5 item/halaman).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/counselor/attendance-permissions/pending" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Data izin pending berhasil diambil","data":[{"id":"...","student":{"id":"...","name":"Ahmad Fauzi"},"status":{"value":"pending","label":"Menunggu"}}],"errors":null,"meta":{"current_page":1,"per_page":5,"total":1,"last_page":1}}`
- **Error:** `401`, `403`, `500`.

#### 99. `GET /api/counselor/attendance-permissions/{attendance_permission}` — Detail izin
- **Path Parameter:** `attendance_permission` (string/UUID, wajib).
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/counselor/attendance-permissions/{id}" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Detail izin berhasil diambil","data":{"id":"...","proof":"http://localhost/storage/proof/surat.jpg","type":{"value":"sick","label":"Sakit"},"status":{"value":"pending","label":"Menunggu"},"reason":"Demam tinggi."},"errors":null}`
- **Error:** `401`, `403`, `404`.

#### 100. `POST /api/counselor/attendance-permissions/{id}/approve` — Setujui izin
- **Path Parameter:** `id` (string/UUID, wajib).
- **Contoh Request:** `curl -X POST "{{BASE_URL}}/api/counselor/attendance-permissions/{id}/approve" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Izin berhasil disetujui","data":{"id":"...","status":{"value":"approved","label":"Disetujui"}},"errors":null}` (mengunci absensi siswa pada tanggal izin).
- **Error:** `401`, `403`, `404` izin tidak ditemukan, `422` izin sudah diproses sebelumnya atau siswa tidak memiliki kelas aktif (`ValidationException`), `400`.

#### 101. `POST /api/counselor/attendance-permissions/{id}/reject` — Tolak izin
- **Path Parameter:** `id` (string/UUID, wajib).
- **Contoh Request:** `curl -X POST "{{BASE_URL}}/api/counselor/attendance-permissions/{id}/reject" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Izin berhasil ditolak","data":{"id":"...","status":{"value":"rejected","label":"Ditolak"}},"errors":null}`
- **Error:** `401`, `403`, `404` izin tidak ditemukan, `422` izin sudah diproses sebelumnya (`ValidationException`), `400`.

---

### Grup N — Wali Kelas / Homeroom Teacher (`role:homeroom_teacher`)

Semua endpoint pada grup ini memerlukan `auth:sanctum` dan `role:homeroom_teacher`.

#### 102. `GET /api/homeroom-teacher/dashboard/attendance-counts` — Statistik kehadiran kelas hari ini
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/homeroom-teacher/dashboard/attendance-counts" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Statistic attendance today","data":{"date":"2026-01-15","day_name":"Kamis","classroom":"X RPL 1","total_students":32,"count":{"present":29,"late":1,"permission":1,"alpha":1},"attendance_percentage":96.88},"errors":null}`
- **Error:** `401`, `403`, `404` wali kelas tidak memiliki kelas aktif, `400`.

#### 103. `GET /api/homeroom-teacher/dashboard/rfid-logs` — Log tap RFID kelas hari ini
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/homeroom-teacher/dashboard/rfid-logs" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"RFID logs today","data":[{"student_name":"Ahmad Fauzi","nisn":"0081234567","checkin_time":"06:55:00","checkout_time":"15:05:00"}],"errors":null}`
- **Error:** `401`, `403`, `404` wali kelas tidak memiliki kelas aktif, `400`.

#### 104. `GET /api/homeroom-teacher/summary-class/header` — Header informasi kelas binaan
- **Parameter:** Tidak ada.
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/homeroom-teacher/summary-class/header" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Header kelas berhasil diambil","data":{"classroom":{"id":"...","name":"X RPL 1"},"tahun_ajaran":"2025/2026","total_students":32},"errors":null}`
- **Error:** `401`, `403`, `404` wali kelas tidak memiliki kelas aktif, `400`.

#### 105. `GET /api/homeroom-teacher/summary-class/students` — Daftar kehadiran siswa harian
- **Query Parameter:**

| Nama | Tipe | Wajib | Aturan Validasi |
|---|---|---|---|
| `date` | string | Opsional | `nullable\|date\|date_format:Y-m-d\|before_or_equal:today` |
| `search` | string | Opsional | `nullable\|string\|max:255` |
| `status` | string | Opsional | `nullable\|in:hadir,terlambat,alpha,izin,sakit` |
| `per_page` | integer | Opsional | `nullable\|integer\|min:1\|max:100` (default `10`) |
| `page` | integer | Opsional | Halaman pagination |

- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/homeroom-teacher/summary-class/students?date=2026-01-15&per_page=10" -H "Authorization: Bearer <token>"`
- **Response `200`:** `{"status":true,"message":"Daftar kehadiran siswa berhasil diambil","data":{"students":[{"student_image":"...","student_name":"Ahmad Fauzi","nisn":"0081234567","status":"hadir","date":"2026-01-15"}],"pagination":{"current_page":1,"per_page":10,"total":32,"last_page":4}},"errors":null}`
- **Error:** `401`, `403`, `404` wali kelas tidak memiliki kelas aktif, `422`, `400`.

#### 106. `GET /api/homeroom-teacher/summary-class/recap` — Unduh rekap absensi kelas (`.xlsx`)
- **Query Parameter:**
  - `date` (opsional, `nullable|date|date_format:Y-m-d|before_or_equal:today`, default hari ini)
  - `status` (opsional, `nullable|string|in:hadir,terlambat,alpha,izin,sakit`)
- **Contoh Request:** `curl -X GET "{{BASE_URL}}/api/homeroom-teacher/summary-class/recap?date=2026-01-15" -H "Authorization: Bearer <token>" -o rekap.xlsx`
- **Response `200`:** Binary file Excel `rekap-absensi-{slug_kelas}-{tanggal}.xlsx` (`Maatwebsite\Excel`). Nama kelas disanitasi dengan `Str::slug()` (fallback `kelas`).
- **Error:** `401`, `403`, `404` wali kelas tidak memiliki kelas aktif, `422` validasi query parameter, `400`.

---

## 6. Daftar Status Code

| Code | Makna di API |
|---|---|
| `200` | Permintaan berhasil / file berhasil diunduh |
| `201` | Resource baru berhasil dibuat atau data Excel berhasil diimpor |
| `400` | Kegagalan logika bisnis atau error umum (`ResponseHelper::error`) |
| `401` | Token tidak ada / tidak valid (`Unauthenticated`) |
| `403` | Role pengguna tidak memiliki izin (`role:...` middleware) atau user tanpa role saat login |
| `404` | Data atau resource tidak ditemukan (`ModelNotFoundException` atau `notFound`) |
| `409` | Konflik data unik (mis. kenaikan kelas ganda pada `promote` atau aturan absensi hari yang sama sudah ada) |
| `422` | Gagal validasi input (`ApiRequest` / `ValidationException`) atau pelanggaran aturan domain (bentrok jam/jadwal, RFID duplikat, izin sudah diproses, tahun ajaran aktif dihapus) |
| `429` | Melebihi rate limit (`60 req/menit`) atau throttle login (`5x/30 detik`), didukung penuh oleh `ResponseHelper::error` & `fromException` |
| `500` | Kesalahan internal server (disamarkan ke pesan generik saat `APP_DEBUG=false`) |

---

## 7. Catatan Upload File & Fitur Khusus

- **Storage Publik:** Foto profil, logo sekolah, dan bukti izin disimpan di disk `public` (`storage/app/public`) dan diakses melalui `APP_URL/storage/...` (pastikan `php artisan storage:link` sudah dijalankan).
- **Validasi RFID Eksternal (`ValidRfidNumber`):** `POST /api/attendance/mastercards`, `PUT /api/attendance/mastercards/{mastercard}`, dan `POST /api/rfids` melewati validasi eksternal secara default (`RFID_EXTERNAL_VALIDATION=false`) sehingga pendaftaran kartu dapat berjalan mandiri tanpa koneksi ke MiSchool. Jika `RFID_EXTERNAL_VALIDATION=true`, rule akan melakukan request HTTP sinkron ke `RFID_EXTERNAL_VALIDATION_URL` (default: `https://mischool.mijurnal.com/api/rfid-check`).
- **Import Excel Sementara:** `POST /api/employees-import` dan `POST /api/classrooms/{classroomId}/students-import` menyimpan file sementara di `storage/app/imports/tmp` lalu menghapusnya di blok `finally`.
- **Scheduler Otomatis:** `App\Console\Kernel` menjadwalkan `auto:create-schoolyear` dan `SemesterHelper::commitSemester()` setiap pukul `00:00` (`Asia/Jakarta`).
