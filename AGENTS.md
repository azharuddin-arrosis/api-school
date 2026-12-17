# Panduan Agent — Backend Laravel (apps/backend)

Baca `../../AGENTS.md` dulu untuk aturan lintas stack, kontrak API, dan cara kerja per menu. File ini khusus untuk kode di folder `apps/backend/`. Bahasa kerja: Indonesia, istilah teknis tetap apa adanya.

## Stack dan perintah

- Laravel API-only, PHP 8.3+, Composer. Auth JWT stateless memakai `php-open-source-saver/jwt-auth`, guard `auth:api`. Database resmi **MySQL**.
- Semua route API di bawah prefix `/api/v1` (`routes/api.php`). Tidak ada session/CSRF untuk API.

Periksa prasyarat sebelum bekerja:

```sh
php -v
composer -V
```

Jangan menjalankan `composer require laravel/boost` kecuali diminta eksplisit. File ini menggantikan boilerplate Boost bawaan Laravel.

Setup dan perintah harian:

```sh
composer install
cp .env.example .env        # atur DB_* MySQL dan JWT_SECRET, jangan commit .env
php artisan key:generate
php artisan jwt:secret
php artisan migrate --seed
php artisan serve --port=8100  # atau ./run.sh dari root; http://127.0.0.1:8100
php artisan test
vendor/bin/pint             # format kode sebelum selesai
```

## Struktur yang sudah ada

- `app/Http/Controllers/Api/V1/` — controller per domain: `Auth`, `Unit`, `Ppdb`, `Student`, `Schedule`, `Grade`, `Employee`, `Finance`, `Notification`.
- `app/Traits/` — `ApiResponse`, `HasUuid`, `Auditable`. Dipakai semua domain, jangan membuat versi paralel.
- `app/Helpers/ConfigHelper.php` — akses `unit_configs` per unit (feature flags dan kamus istilah).
- `app/Models/` — model bisnis (Unit, UnitConfig, AcademicYear, Room, Student, Classroom, Subject, Schedule, StudentAttendance, StudentGrade, ReportCard, Employee, Invoice, Payment, PpdbWave, PpdbApplicant, NotificationLog, AuditLog, User).
- `database/migrations/` — migration MySQL berversi. Migration sekolah memakai prefiks tanggal `2026_12_16_*`.
- `routes/api.php` — lihat catatan route closure di bawah.

Target arsitektur jangka panjang ada di `docs/prd/10-arsitektur-laravel-vue-jwt.md` (middleware JWT/UnitAccess/Maintenance, folder `Modules/`). Jangan membuat folder kosong spekulatif; buat hanya saat modulnya sedang dikerjakan.

## Aturan response dan error (PRD 08 + PRD 10)

1. Semua controller memakai trait `ApiResponse`:
   - `successResponse($data, $message = 'OK', $code = 200)` untuk satu objek.
   - `paginatedResponse($paginator, $message = 'OK')` untuk list; pagination mengikuti format PRD 08 (`page`, `per_page`, `total_items`, `total_pages`).
   - `errorResponse($message, $errorCode, $details = [], $httpCode = 400)` untuk error.
2. Jangan mengembalikan response JSON mentah manual di controller baru. Route lama berupa closure yang masih mengembalikan JSON manual hanya boleh dipertahankan bila tidak disentuh; saat modulnya disentuh, pindahkan ke controller dan trait di atas.
3. Error tidak boleh berupa halaman HTML. Pemetaan target di `bootstrap/app.php` sesuai PRD 10: `ValidationException` → 400 `VALIDATION_ERROR`, `AuthenticationException`/`JWTException` → 401 `UNAUTHORIZED`, `AuthorizationException` → 403 `FORBIDDEN`, `ModelNotFoundException` → 404 `NOT_FOUND`, konflik bisnis → 409 (misal `SCHEDULE_CONFLICT`). Saat ini handler baru `shouldRenderJsonWhen`; lengkapi pemetaan ini saat menyentuh error handling, dengan test.
4. Validasi input memakai Form Request atau validasi controller yang menghasilkan `VALIDATION_ERROR` dengan `details` per field. Status sukses pembuatan data memakai 201.

## Model, audit, dan konfigurasi per unit

1. Setiap model bisnis memakai `HasUuid` dan `Auditable`: PK UUID ter-generate saat `creating`, `created_by`/`updated_by` terisi dari user login, perubahan tercatat ke `audit_logs` (`old_values`/`new_values`), dan model memakai soft delete.
2. Akses data selalu terikat unit: filter berdasarkan `unit_id` dari user/header `X-Unit-Id` dan cek hak akses unit. Akses lintas unit yang tidak diizinkan harus 403, bukan data kosong diam-diam.
3. Perilaku yang berbeda per jenjang dibaca lewat `ConfigHelper::get($unitId, $key, $default)` dan `ConfigHelper::isFeatureEnabled($unitId, $key)`. Kunci yang dikenal: `attendance_mode`, `grading_mode`, `enable_bk_poin`, `enable_pkl`, `enable_payroll`, kamus istilah. Jangan hardcode percabangan jenjang baru tanpa membaca konfigurasi unit.
4. Aturan bisnis yang tertulis di PRD modul berlaku apa adanya, contoh: hanya satu tahun ajaran aktif per unit, total bobot grading komponen harus 100%, rapor `Final` terkunci dari perubahan, pembayaran salah input dibatalkan lewat void bukan dihapus, konversi PPDB idempoten, validasi anti-bentrok jadwal guru dan ruangan secara real-time.

## Migration MySQL

1. Setiap perubahan skema lewat `php artisan make:migration`, wajib ada `up` dan `down`, bisa rollback.
2. Standar kolom semua tabel bisnis: `id` UUID `char(36)`, `created_at`, `created_by` (FK `users.id`, nullable), `updated_at`, `updated_by`, `deleted_at`.
3. Padanan PRD 09 ke MySQL: TIMESTAMPTZ → `timestamp`/`datetime`, JSONB → `json`, `gen_random_uuid()` → UUID dari trait. Jangan menulis SQL khusus Postgres.
4. Zero-downtime: kolom baru `nullable` atau ber-`default`; drop/rename kolom di rilis setelah kode lama dihapus. Jangan mengubah migration yang sudah jalan di database bersama; buat migration baru.
5. Daftar tabel yang belum ada dan urutan pengerjaannya ada di `../../docs/GAP-ANALYSIS.md`. Buat tabel hanya untuk menu yang sedang dikerjakan.

## Auth JWT

1. Login di `POST /api/v1/auth/login`, refresh di `POST /api/v1/auth/refresh`, profil dan `unit_configs` aktif di `GET /api/v1/auth/me`, sesuai PRD 08/10. Access token TTL 60 menit dan refresh token 14 hari dikonfigurasi di `config/jwt.php`; verifikasi nilainya saat menyentuh auth.
2. Endpoint publik hanya dua: login dan `POST /api/v1/ppdb/public/register`. Semua endpoint lain di dalam grup `auth:api`.
3. Jangan menulis nilai `JWT_SECRET` atau kredensial DB di kode, docs, atau log. `.env` tidak pernah di-commit.

## Testing dan verifikasi

1. Fitur baru atau perubahan endpoint wajib disertai PHPUnit feature test di `tests/Feature/` yang memetakan ke test case menu terkait (`TC-Mxx-*` di `docs/prd/menus/`).
2. Jalankan `php artisan test` dan `vendor/bin/pint --test` untuk file yang diubah sebelum menyatakan selesai. Untuk perubahan_format saja, cukup Pint pada file terkait.
3. Cek kontrak response pada test: `success`, `message`, `data`, `pagination`/`error.code`, dan kode HTTP sesuai PRD 08.

## Larangan khusus backend

- Jangan mengembalikan HTML error, `dd()`, atau dump ke response API.
- Jangan bypass trait `ApiResponse`/`Auditable` dengan query mentah untuk data bisnis, kecuali benar-benar perlu dan alasannya tercatat di jawaban akhir.
- Jangan mengedit `vendor/` dan jangan commit `.env`, `database/database.sqlite`, atau cache `bootstrap/cache`.
- Jangan membuat struktur `Modules/` atau middleware baru yang belum ada pemakainya.
