# Audit Kompatibilitas & Persiapan Upgrade Menuju Laravel 12

> **Status Eksekusi (23 Desember 2026):** **SELESAI & STABIL** pada `dev2` — Upgrade ke **Laravel `12.77.0`** dan **PHPUnit `11.5.58`** telah di-merge, validasi SVG (`image:allow_svg`) & disambiguasi nama route `attendance-permissions` telah diterapkan, serta verifikasi penuh (`111 tests, 705 assertions`, `--display-deprecations --display-warnings --display-notices`, `config:cache`, `route:cache`, dan `event:cache`) lolos tanpa error.  
> *(Tabel di bawah merupakan catatan baseline pra-upgrade saat proyek masih berada di Laravel `11.51.0`.)*

**Tanggal Audit:** 22 Desember 2026  
**Baseline Saat Ini:** Laravel `11.51.0` | PHP `8.4.20` (`config.platform.php`: `8.2`) | Composer `2.11.2`

---

## 1. Ringkasan Eksekutif

Proyek **SEMINAR** berada dalam kondisi **sangat siap** untuk di-upgrade dari Laravel 11 ke Laravel 12:

- **Semua package utama & package dev** yang terpasang di `composer.lock` sudah memiliki dukungan `^12.0` (termasuk `laravel/sanctum`, `spatie/laravel-permission`, `maatwebsite/excel`, `knuckleswtf/scribe`, `spatie/laravel-ignition`, `laravel/tinker`, dan `laravel/sail`).
- **Carbon 3 (`nesbot/carbon` `3.11.4`)** sudah terpasang di `composer.lock`, sehingga syarat Laravel 12 yang menghapus dukungan Carbon 2.x sudah terpenuhi tanpa transisi mayor tambahan.
- **Tidak ada blocking dependency conflict** di seluruh `composer.lock` (`packages` maupun `packages-dev`).
- **Ditemukan 2 dampak breaking change kode yang perlu diperhatikan** saat upgrade dijalankan:
  1. Rule validasi `image` + `svg` pada [UpdateSchoolRequest.php](app/Http/Requests/Operator/UpdateSchoolRequest.php#L24) (di Laravel 12, rule `image` menolak SVG secara default kecuali menggunakan `image:allow_svg`).
  2. Perubahan perilaku default `HasUuids` dari UUID v4 ke UUID v7 pada 20 model.

---

## 2. Audit Environment & `composer.json` / `composer.lock`

### 2.1 PHP & Platform

| Komponen | Nilai Saat Ini | Syarat Laravel 12 | Status |
|---|---|---|---|
| PHP Runtime Lokal | `8.4.20` | `>= 8.2` (didukung hingga `8.5`) | Memenuhi |
| `composer.json` (`require.php`) | `^8.2` | `^8.2` | Memenuhi |
| `composer.json` (`config.platform.php`) | `"8.2"` | `>= 8.2` | Valid (pastikan sesuai PHP server produksi) |

### 2.2 Dependency Produksi (`require`)

| Package | Versi Terpasang | Constraint `composer.json` | Dukungan `illuminate/*` / `laravel/framework` di `composer.lock` | Status Menuju L12 |
|---|---|---|---|---|
| `laravel/framework` | `v11.51.0` | `^11.0` | Target upgrade ke `^12.0` (`nesbot/carbon: ^2.72.6\|^3.8.4`) | Perlu dinaikkan ke `^12.0` |
| `laravel/sanctum` | `v4.3.1` | `^4.2` | `^11.0\|^12.0\|^13.0` | Siap |
| `laravel/tinker` | `v2.11.1` | `^2.9` | `^6.0\|...\|^11.0\|^12.0` | Siap |
| `maatwebsite/excel` | `3.1.68` | `^3.1` | `5.8.*\|\|...\|\|^11.0\|\|^12.0\|\|^13.0` | Siap (tetap di v3.1) |
| `spatie/laravel-permission` | `6.25.0` | `^6.21` | `^8.12\|...\|^11.0\|^12.0\|^13.0` | Siap |
| `nesbot/carbon` *(transitif)* | `3.11.4` | — | PHP `^8.1` | Sudah Carbon 3.x |

### 2.3 Dependency Development (`require-dev`)

| Package | Versi Terpasang | Constraint `composer.json` | Dukungan Laravel 12 | Catatan |
|---|---|---|---|---|
| `fakerphp/faker` | `v1.24.1` | `^1.23` | PHP `^7.4 \|\| ^8.0` | Siap |
| `knuckleswtf/scribe` | `5.11.0` | `^5.11` | `^9.21 \|\| ^10.0 \|\| ^11.0 \|\| ^12.0 \|\| ^13.0` | Siap (dependensi transitif `shalvah/upgrader` `0.6.0` mensyaratkan `illuminate/support: >=8.0`, kompatibel) |
| `laravel/pint` | `v1.29.1` | `^1.13` | PHP `^8.2.0` | Siap |
| `laravel/sail` | `v1.57.0` | `^1.26` | `^9.52.16\|...\|^12.0\|^13.0` | Siap |
| `mockery/mockery` | `1.6.12` | `^1.6` | PHP `>=7.3` | Siap |
| `nunomaduro/collision` | `v8.5.0` | `^8.0` | PHP `^8.2.0`, Symfony Console `^7.1.5` | Constraint `^8.0` aman, biarkan Composer update minor bila perlu (`^8.6`) |
| `phpunit/phpunit` | `10.5.63` | `^10.5` | Disarankan naik ke `^11.0` (`^11.5.3` standar Laravel 12) | Perlu update constraint ke `^11.0` saat upgrade |
| `spatie/laravel-ignition` | `2.12.0` | `^2.4` | `^11.0\|^12.0\|^13.0`, Carbon `^2.72\|^3.0` | Siap |

---

## 3. Audit Breaking Changes Laravel 12 pada Codebase

### 3.1 Validasi File SVG (`image` Rule) — **[PERLU PENYESUAIAN SAAT UPGRADE]**
- **Lokasi:** [UpdateSchoolRequest.php](app/Http/Requests/Operator/UpdateSchoolRequest.php#L24)
  ```php
  'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:4096',
  ```
- **Dampak Laravel 12:** Pada Laravel 11 (`ValidatesAttributes::validateImage`), rule `image` masih menyertakan `svg`. Pada **Laravel 12**, rule `image` mengecualikan SVG secara default demi keamanan dan mewajibkan parameter `image:allow_svg` jika ingin menerima file SVG.
- **Rekomendasi:** Saat eksekusi upgrade ke Laravel 12, ubah menjadi:
  - `'nullable|image:allow_svg|mimes:jpeg,png,jpg,gif,svg|max:4096'`, **atau**
  - `'nullable|file|mimes:jpeg,png,jpg,gif,svg|max:4096'` (berlaku kompatibel lintas Laravel 11 dan 12, sesuaikan pesan `logo.image` jika memilih menghapus rule `image`).
- **FormRequest Gambar Lain:** `StoreEmployeeRequest`, `UpdateEmployeeRequest`, `StoreStudentRequest`, `UpdateStudentRequest`, dan `UpdatePhotoRequest` hanya menerima `png,jpg,jpeg` (tanpa `svg`), sehingga **aman**.

### 3.2 Perubahan `HasUuids` (UUID v4 -> UUID v7) — **[PERLU KEPUTUSAN]**
- **Lokasi:** 20 model menggunakan `Illuminate\Database\Eloquent\Concerns\HasUuids`:
  - `Attendance`, `AttendancePermission`, `AttendanceRule`, `Classroom`, `ClassroomStudents`, `Employee`, `LessonHour`, `LessonSchedule`, `LevelClass`, `Major`, `Mastercard`, `Permission`, `Religion`, `Rfid`, `Role`, `School`, `SchoolYear`, `Student`, `Subject`, `User`.
- **Dampak Laravel 12:** Di Laravel 12, trait `HasUuids` default menghasilkan **UUID v7** (time-ordered) menggantikan **UUID v4**.
  - Kolom database `uuid` / `char(36)` tetap valid untuk keduanya, dan UUID v7 lebih baik untuk indeks B-tree.
  - **Risiko:** Jika ada validasi/test/integrasi yang mengharuskan UUID versi 4 secara ketat, gunakan `Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids` pada model terkait saat di Laravel 12. Jika cukup format UUID standar, tidak perlu perubahan kode.

### 3.3 Carbon 3, PHPUnit 11, & Pola Kode Lain — **[AMAN]**
- **Carbon 3:** Versi `3.11.4` sudah terpasang dan lolos seluruh test suite (`94 passed, 414 assertions`). Tidak ditemukan pemanggilan `diffInDays`/`diffInMinutes`/`diffInHours`/`diffInSeconds` di `app/` atau `tests/` yang terdampak perubahan tipe float/signed Carbon 3.
- **PHPUnit 11:**
  - [phpunit.xml](phpunit.xml) sudah memakai elemen modern PHPUnit 10/11 (`<source><include>`).
  - Hasil scan pada `tests/` menunjukkan **0 pemakaian** `@test`, `@dataProvider`, `withConsecutive`, `expectDeprecation`, maupun `assertObjectHasAttribute`. Seluruh test menggunakan penamaan method `test_*`.
- **Konfigurasi & Struktur Aplikasi:**
  - Sudah menggunakan struktur modern Laravel 11 ([bootstrap/app.php](bootstrap/app.php) + satu [AppServiceProvider.php](app/Providers/AppServiceProvider.php)), sehingga tidak ada migrasi struktur `Http/Kernel` atau `Exceptions/Handler`.
  - Tidak ada penggunaan `Schema::getColumns`/`Schema::getTables` atau helper Laravel 12 yang bentrok.

---

## 4. Rencana Perubahan `composer.json` Saat Eksekusi Upgrade

Pada issue eksekusi upgrade berikutnya, perubahan `composer.json` yang dibutuhkan minimal meliputi:

1. `require`:
   - `"laravel/framework": "^11.0"` -> `"^12.0"`
2. `require-dev`:
   - `"phpunit/phpunit": "^10.5"` -> `"^11.0"`
   - *(Opsional)* selaraskan `"nunomaduro/collision": "^8.6"` jika diperlukan oleh resolver.
3. `extra.branch-alias`:
   - `"dev-master": "11.x-dev"` -> `"12.x-dev"`
4. Verifikasi ulang `config.platform.php` (`"8.2"` vs versi PHP produksi).

---

## 5. Checklist Langkah Eksekusi Upgrade Laravel 12

1. Pastikan seluruh branch fitur/optimasi (`perf/query-optimization-and-fixes`, dll.) sudah di-merge rapi ke target base branch, lalu buat branch baru khusus upgrade (mis. `upgrade/laravel-12`).
2. Update `composer.json` (`laravel/framework: ^12.0`, `phpunit/phpunit: ^11.0`, `branch-alias: 12.x-dev`).
3. Jalankan `composer update -W` dan pastikan tidak ada dependency downgrade yang tidak diinginkan.
4. Sesuaikan validasi SVG logo di [UpdateSchoolRequest.php](app/Http/Requests/Operator/UpdateSchoolRequest.php#L24) (`image:allow_svg`) dan tambahkan test upload logo SVG.
5. Tentukan pilihan `HasUuids` (UUID v7 default Laravel 12 vs `HasVersion4Uuids`).
6. Jalankan seluruh test suite (`php artisan test`), cek `./vendor/bin/pint --test`, dan uji manual endpoint kritikal (Auth, Upload/Foto, Import/Export Excel, RFID Tap, dan Scribe docs generation `php artisan scribe:generate`).
