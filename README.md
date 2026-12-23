# Tefa SMKN 3 Pamekasan — Backend REST API

Backend REST API berbasis Laravel untuk Sistem Informasi Akademik dan Absensi RFID SMKN 3 Pamekasan. API ini mengelola data master sekolah (jurusan, tingkat kelas, agama, tahun ajaran, mata pelajaran), manajemen siswa dan guru/karyawan (termasuk import Excel), penjadwalan pelajaran, pencatatan absensi berbasis kartu RFID dan mastercard, pengajuan serta validasi izin siswa oleh BK, cross-check absensi kelas oleh guru pengajar, hingga monitoring dan ekspor rekap kehadiran oleh wali kelas.

---

## Tech Stack

- **PHP:** `^8.2`
- **Framework:** Laravel `^12.0`
- **Autentikasi:** Laravel Sanctum `^4.2` (Personal Access Token / Bearer)
- **Role & Permission:** Spatie Laravel Permission `^6.21`
- **Import / Export Excel:** Maatwebsite Excel `^3.1`
- **Dokumentasi API (dev):** Knuckles Scribe `^5.11` (`require-dev`)
- **Testing & Linting (dev):** PHPUnit `^11.0`, Laravel Pint `^1.13`

---

## Prasyarat & Instalasi

### Prasyarat
- PHP `>= 8.2` dengan ekstensi standar Laravel (`pdo`, `mbstring`, `openssl`, `fileinfo`, `gd`/`zip` untuk Maatwebsite Excel)
- Composer
- Database SQLite / MySQL / MariaDB (sesuai konfigurasi `.env`)

### Langkah Instalasi
1. **Install dependency PHP:**
   ```bash
   composer install
   ```
   *(Di server produksi tanpa tool dev/docs, gunakan `composer install --no-dev --optimize-autoloader`.)*

2. **Salin file environment dan buat application key:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. **Sesuaikan konfigurasi database pada `.env`** (mis. `DB_CONNECTION`, `DB_DATABASE`, dll.). Jika menggunakan SQLite bawaan `.env.example`, pastikan file `database/database.sqlite` tersedia.

4. **Jalankan migrasi dan seeder data master:**
   ```bash
   php artisan migrate
   php artisan db:seed
   ```
   > Catatan: `DatabaseSeeder` menjalankan seeder sistem, data master, setup default tahun ajaran/aturan absensi, serta akun uji tiap role (`RoleAccountSeeder`). Untuk mengisi seluruh tabel dengan data dummy pengujian sekaligus, jalankan `php artisan db:seed --dummy` (atau `--dumy`).

5. **Buat symbolic link storage** (untuk akses foto profil, logo sekolah, dan bukti izin):
   ```bash
   php artisan storage:link
   ```

6. **Jalankan server lokal:**
   ```bash
   php artisan serve
   ```

---

## Variabel `.env` Penting

Mengacu pada [`.env.example`](.env.example):

| Variabel | Keterangan | Contoh Dummy |
|---|---|---|
| `APP_NAME` | Nama aplikasi | `SMKN3-Attendance-API` |
| `APP_ENV` | Lingkungan eksekusi (`local`, `production`, `testing`) | `local` |
| `APP_KEY` | Kunci enkripsi aplikasi (diisi lewat `php artisan key:generate`) | `base64:dummykey...` |
| `APP_DEBUG` | Mode debug (`true` saat lokal, `false` di produksi) | `true` |
| `APP_URL` | URL dasar aplikasi (juga dipakai untuk URL gambar `storage/` & Scribe) | `http://localhost:8000` |
| `DB_CONNECTION` | Driver database (`sqlite`, `mysql`, dll.) | `mysql` |
| `DB_HOST` | Host database (jika bukan `sqlite`) | `127.0.0.1` |
| `DB_PORT` | Port database | `3306` |
| `DB_DATABASE` | Nama database atau path file SQLite | `smkn3_attendance` |
| `DB_USERNAME` | Username database | `db_user` |
| `DB_PASSWORD` | Password database | `db_password` |
| `FILESYSTEM_DISK` | Disk default filesystem (`local` / `public`) | `local` |
| `QUEUE_CONNECTION` | Driver queue (`database` / `sync`) | `database` |
| `CACHE_STORE` | Driver cache (`database` / `array`) | `database` |
| `SANCTUM_STATEFUL_DOMAINS` | Domain SPA stateful Sanctum (opsional jika menggunakan cookie SPA) | `localhost:3000` |
| `RFID_EXTERNAL_VALIDATION` | Aktifkan validasi nomor RFID ke API eksternal MiSchool (`true`/`false`) | `false` |
| `RFID_EXTERNAL_VALIDATION_URL` | Endpoint API eksternal validasi RFID (dipakai jika `RFID_EXTERNAL_VALIDATION=true`) | `https://mischool.mijurnal.com/api/rfid-check` |
| `RFID_EXTERNAL_VALIDATION_TIMEOUT` | Timeout request HTTP validasi RFID eksternal dalam detik | `10` |

> **Mode Standalone vs Terintegrasi MiSchool (`RFID_EXTERNAL_VALIDATION`):**  
> Secara default bernilai `false` sehingga registrasi kartu RFID siswa (`POST /api/rfids`) dan mastercard (`POST`/`PUT /api/attendance/mastercards`) hanya divalidasi secara lokal (format dan keunikan di database aplikasi) dan dapat berjalan offline/mandiri tanpa kartu khusus MiSchool. Set ke `true` jika ingin memvalidasi nomor RFID terhadap whitelist API eksternal pada `RFID_EXTERNAL_VALIDATION_URL`.

---

## Menjalankan Test

Jalankan seluruh unit dan feature test dengan perintah:
```bash
php artisan test
```
*(Mencakup unit test dan feature test di `tests/Unit/` serta `tests/Feature/`.)*

---

## Dokumentasi API

- **Referensi Manual Lengkap:** [docs/API.md](docs/API.md)
- **Dokumentasi Interaktif HTML (hasil Scribe):** `public/docs/index.html` (dapat dibuka langsung di browser atau melalui `/docs/index.html` saat `php artisan serve` berjalan)
- **OpenAPI 3.0.3 Spec:** `public/docs/openapi.yaml`
- **Postman Collection v2.1.0:** `public/docs/collection.json`

### Generate Ulang Dokumentasi (Scribe)
Jika ada perubahan endpoint atau docblock controller, generate ulang HTML, OpenAPI, dan Postman collection tanpa memerlukan koneksi database produksi dengan perintah:
```bash
php artisan scribe:generate
```

---

## Struktur Folder & Arsitektur

```text
app/
├── Console/          # Artisan commands (penjadwalan harian ada di routes/console.php)
├── Contracts/
│   ├── Interfaces/   # Kontrak interface repository (Eloquent base & per domain)
│   └── Repositories/ # Implementasi query Eloquent (di-bind di AppServiceProvider)
├── Enums/            # 14 PHP Backed Enum (RoleEnum, DayEnum, AttendanceStatusEnum, dll.)
├── Exports/          # Ekspor Excel rekap absensi kelas (AttendanceRecapExport)
├── Helpers/          # Helper aplikasi (ResponseHelper, ImageCompressing, SemesterHelper, TapHelper)
├── Http/
│   ├── Controllers/Api/
│   │   ├── Auth/             # Login, logout, profil, ubah email/password/foto, reset password
│   │   ├── Counselor/        # Dashboard BK, monitoring global, validasi izin
│   │   ├── Homeroom_teacher/ # Dashboard wali kelas, daftar hadir harian, ekspor rekap Excel
│   │   ├── Operator/         # Master data, karyawan, siswa, kelas, jadwal, aturan & tap RFID
│   │   ├── Student/          # Dashboard siswa, info kelas, riwayat absen, jadwal, pengajuan izin
│   │   └── Teacher/          # Jadwal mengajar & cross-check absensi siswa
│   ├── Requests/     # FormRequest validasi (meng-extend ApiRequest untuk response 422 terstruktur)
│   └── Resources/    # API JsonResource per domain untuk serialisasi response
├── Imports/          # Import Excel karyawan (EmployeeImport) & siswa kelas (ClassroomStudentImport)
├── Models/           # 20 model Eloquent berbasis UUID & SoftDeletes
├── Providers/        # AppServiceProvider (binding Interface -> Repository & locale 'id')
├── Rules/            # Custom validation rule (ValidRfidNumber -> API eksternal, opsional via env)
├── Services/         # Layer logika bisnis per domain
└── Traits/           # Trait relasi model, trait resource, PaginationTrait, UploadTrait
bootstrap/
└── app.php           # Registrasi route, middleware grup 'api', alias Spatie role, & rate limiter (60/mnt)
config/
└── scribe.php        # Konfigurasi generator dokumentasi API (static HTML, OpenAPI, Postman)
database/
├── migrations/       # Skema 24 file migrasi tabel aplikasi, index performa, & sistem
└── seeders/          # Seeder role, permission, user awal, data master, & mode --dummy
docs/
└── API.md            # Dokumentasi API manual ringkas (Bahasa Indonesia)
public/
└── docs/             # Hasil generate Scribe (index.html, openapi.yaml, collection.json)
routes/
├── api.php           # Definisi seluruh 106 endpoint REST API (/api/*)
└── console.php       # Penjadwalan otomatis harian (00:00 Asia/Jakarta)
```

### Arsitektur Singkat
Alur request API mengikuti pola **Route (`auth:sanctum` + `role:...`) → FormRequest (`ApiRequest`) → Controller → Service → Repository (via Interface) → Resource / `ResponseHelper`**. Validasi bisnis dan transaksi database (`DB::transaction`) dipusatkan di layer Service, sementara akses data Eloquent dienkapsulasi di layer Repository.
