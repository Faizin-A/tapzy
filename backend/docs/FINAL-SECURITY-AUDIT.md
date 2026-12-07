# TAPZY — Final Security Audit

- Tanggal audit: 2026-12-05
- Mode audit: READ-ONLY
- Lingkup: aplikasi TAPZY (Laravel 13 + Vue 3, store-based multi-tenancy)
- Sumber: hasil audit Roadmap No. 4 yang telah diselesaikan sebelumnya

> Dokumen ini adalah laporan hasil audit. Tidak ada source code, konfigurasi,
> migration, `.env`, atau dokumentasi lain yang diubah saat audit. Satu-satunya
> file yang dibuat oleh pekerjaan ini adalah laporan ini.

---

## 1. Executive Summary

Audit keamanan final dilakukan secara READ-ONLY terhadap implementasi TAPZY
sebelum tahap deployment produksi. Pemeriksaan mencakup autentikasi dan sesi,
otorisasi serta isolasi tenant, validasi input dan mass assignment, endpoint
publik/NFC, aturan bisnis dan integritas data, penanganan rahasia, konfigurasi
transport, penyimpanan file dan retensi, constraint database serta concurrency,
serta dependency dan kesiapan deployment.

Hasil utama:

- Delapan dari sepuluh area audit berstatus **PASS** atau **PASS sebagian**.
- Dua area berstatus **FAIL** karena temuan fungsional/deployment berisiko
  **Low**, bukan karena kebocoran data atau bypass otorisasi:
  - **H (File Storage & Retention)**: F-01, download bukti pembayaran admin
    selalu 404 (gagal-tertutup, tanpa eksposur data).
  - **J (Dependency & Deployment)**: F-02, template
    `deploy/.env.production.example` ter-ignore `.gitignore` sehingga tidak akan
    ikut repository.
- Tidak ditemukan temuan **Critical**, **High**, atau **Medium**.
- Lima temuan lain bersifat **Informational** (F-03 sampai F-07).

Kesimpulan: tidak ada blocker keamanan kode yang bersifat kritis/high/medium
pada hasil audit ini. Namun, sebelum produksi, F-01 dan F-02 perlu diperbaiki,
dokumentasi versi PHP diselaraskan, dan sejumlah pemeriksaan infrastruktur
(staging, TLS/HSTS/CSP, MySQL, backup/restore, PHP 8.4.1) masih **BLOCKED**
sehingga belum dapat dinyatakan lolos.

---

## 2. Audit Scope

Audit mencakup area berikut (A–J):

| Area | Cakupan |
|------|---------|
| A | Authentication & Session Security |
| B | Authorization & Tenant Isolation |
| C | Input Validation & Mass Assignment |
| D | Public Customer, NFC/QR, dan Privasi Data |
| E | Business Logic & Data Integrity |
| F | Secrets & Sensitive Data Handling |
| G | Configuration & Transport Security |
| H | File Storage & Retention |
| I | Database Constraints & Concurrency |
| J | Dependency & Deployment Security |

Di luar lingkup yang dapat diverifikasi: infrastruktur VPS, domain, TLS,
reverse proxy, database produksi/showcase, dan rehearsal backup. Semua item
tersebut dicatat sebagai **BLOCKED**, bukan PASS, sesuai aturan audit.

---

## 3. Repository State sebelum Audit

Kondisi repository saat audit dimulai:

- Branch: `main`
- HEAD: `be581ea4062d8cd8279607e28f58f7ee51a01545`
- Perbandingan dengan remote: `main...origin/main` = `0	0` (identik)
- 15 file tracked berstatus modified
- 62 file untracked
- Tidak ada file `.env`, private key, atau credential yang tracked
  (`git ls-files` hanya memuat `backend/.env.example` sebagai contoh env)

File tracked yang modified (dipertahankan, tidak diubah oleh audit):

- `backend/.env.example`
- `backend/composer.json`
- `backend/composer.lock`
- `backend/docs/database/BUSINESS-RULES.md`
- `backend/docs/database/DATA-DICTIONARY.md`
- `backend/docs/database/ERD.md`
- `backend/phpunit.sqlite.xml`
- `backend/routes/console.php`
- `deploy/logrotate/tapzy`
- `deploy/nginx/tapzy.conf`
- `deploy/php-fpm/tapzy.conf`
- `deploy/supervisor/tapzy.conf`
- `deploy/systemd/tapzy-queue.service`
- `deploy/systemd/tapzy-reverb.service`
- `scripts/backup-mysql.sh`

Seluruh perubahan lokal dan file untracked dipertahankan. Tidak dilakukan
`git add`, commit, push, reset, checkout, atau clean.

Runtime lokal saat audit:

- PHP 8.5.4
- Composer 2.9.5
- Node.js v26.13.0
- npm 11.20.0
- `uv` tersedia
- `age` tidak terpasang
- `mysqldump` dan `rsync` tersedia
- Tidak ada Dockerfile maupun workflow CI

---

## 4. Metodologi

Metode yang digunakan:

1. Inspeksi kode sumber langsung pada controller, FormRequest, middleware,
   policy, model, service, route, config, migration, dan test yang relevan.
2. Penelusuran alur keamanan end-to-end: login → sesi → middleware →
   route model binding → tenant context → policy/service → database.
3. Pemeriksaan fail-closed pada komponen yang menyentuh isolasi tenant,
   otorisasi, dan penanganan token.
4. Pencocokan implementasi dengan aturan bisnis (queue, order, subscription,
   NFC/QR, audit log).
5. Pemeriksaan konfigurasi deployment (`deploy/`) dan dependency
   (`composer.json`, `composer.lock`, `package.json`).
6. Pemeriksaan higienitas repository (file tracked/untracked, `.gitignore`,
   potensi secret).

Klasifikasi status per area:

- **PASS**: bukti implementasi memenuhi kontrol yang diperiksa.
- **FAIL**: ditemukan kelemahan dengan bukti yang dapat ditelusuri.
- **BLOCKED**: tidak dapat diverifikasi karena prasyarat/infrastruktur tidak
  tersedia; tidak dianggap PASS.
- **NOT TESTED**: tidak dijalankan pada audit ini.

Batasan penting: audit ini **tidak menjalankan ulang test suite**. Status PASS
berasal dari inspeksi implementasi dan bukti test terdahulu, bukan dari eksekusi
test selama audit READ-ONLY.

---

## 5. Hasil Audit Area A–J

### A. Authentication & Session Security — PASS

Bukti:

- `LoginAttemptLimiter` memakai HMAC-SHA256 untuk key limit, dengan batas
  identity 10, identity+IP 5, dan IP 30 per 900 detik.
- `LoginEligibility` menolak user soft-deleted, store tidak aktif, dan role
  yang tidak valid; merchant wajib `canAuthenticate()` dan memiliki `store_id`.
- `EnsureSessionAuthentication` menolak bearer token untuk endpoint dashboard,
  memeriksa `auth_session_generation` terhadap `users.session_generation`, lalu
  menghapus sesi dan mengembalikan 401 bila tidak cocok.
- `UserSessionRevocationService` melakukan pencabutan sesi secara transaksional
  dan menaikkan `session_generation` saat kredensial berubah.
- `DatabaseSeeder` mewajibkan `TAPZY_SUPER_ADMIN_PASSWORD` dari environment dan
  tidak memakai password default.

Catatan: test suite tidak dijalankan ulang pada audit ini.

### B. Authorization & Tenant Isolation — PASS

Bukti:

- `TenantScope` bersifat fail-closed: tanpa konteks toko menghasilkan
  `whereRaw('1 = 0')`; bypass hanya untuk konteks platform super admin.
- `TenantContext` bersifat set-once per request dan memvalidasi role merchant,
  kecocokan store, dan status operasional toko.
- Middleware tenant diprioritaskan sebelum `SubstituteBindings`, sehingga route
  model binding merchant sudah dibatasi tenant.
- Grup route `dashboard.super_admin` dan `dashboard.merchant` memisahkan akses;
  `role` middleware juga memaksa `store_id` null/non-null sesuai role.
- Policy (`TenantResourcePolicy`, `StorePolicy`, `OrderItemPolicy`,
  `QueueStatusHistoryPolicy`, `AuditLogPolicy`) membatasi operasi sesuai tenant
  dan menolak create/update/delete pada resource tertentu.
- `EnableSuperAdminTenantAccess` hanya membuka akses platform untuk super admin.

### C. Input Validation & Mass Assignment — PASS

Bukti:

- FormRequest memakai `prohibited` untuk field istimewa seperti `role`,
  `store_id`, `is_primary`, `activation_status`, `activated_at`,
  `activation_expires_at`, `deleted_at`, dan `session_generation`.
- `User` memakai `#[Fillable(['name', 'username', 'email', 'password'])]`.
- `UserBuilder` menolak bulk `delete`/`forceDelete`/`restore`, serta menjaga
  field privilege dan lifecycle dari update massal.
- `DailyReportRequest` membatasi `store_id` (prohibited) dan delimiter ke nilai
  yang diizinkan; `IndexProductRequest` membatasi `sort`/`direction`.
- `StoreProductRequest`/`UpdateProductRequest` memvalidasi harga numerik
  `min:0` dengan `decimal:0,2`.
- CSV export memakai `safeCsvValue()` untuk mencegah formula injection.

### D. Public Customer, NFC/QR, dan Privasi Data — PASS

Bukti:

- Token NFC/QR dan access token pelanggan dicari berdasarkan hash SHA-256, bukan
  plaintext.
- `PublicStoreResolutionService` memeriksa format token, card, store, dan
  status operasional sebelum mengizinkan akses.
- `PublicQueueTrackingService` mengecualikan nama pelanggan lain dan hanya
  mengembalikan data milik pemegang access token; resource publik tidak memuat
  ID internal/PII yang tidak perlu.
- Endpoint publik tidak menerima `store_id` dari client; tenant ditentukan dari
  token yang di-resolve backend.
- Idempotency key pelanggan divalidasi sebagai UUID v4 (F-06).

### E. Business Logic & Data Integrity — PASS

Bukti:

- Harga, subtotal, dan total pesanan dihitung backend dari data produk
  (`CustomerOrderCreationService`), bukan dari input client.
- Produk divalidasi milik toko yang benar, aktif, tersedia, dan tidak
  soft-deleted saat dipesan.
- Satu queue maksimal satu order dijaga oleh pengecekan dan unique index
  `uq_orders_queue_id`.
- Nomor antrean dibuat di dalam transaksi dengan `lockForUpdate` pada queue
  session aktif; idempotency dijaga di dalam dan di luar lock.
- Transisi status antrean mengikuti daftar status yang diizinkan dan menulis
  `queue_status_histories`.
- Audit log bersifat append-only (`AuditLog` + `AppendOnlyBuilder`).

Catatan: F-01 (download bukti pembayaran) dan F-05 (jalur recovery token)
merupakan isu fungsional yang dicatat terpisah.

### F. Secrets & Sensitive Data Handling — PASS

Bukti:

- Tidak ada pemanggilan `env()` di luar folder `config/` pada `app/`, `routes/`,
  atau `database/` (selain `getenv` di seeder untuk password awal).
- Model `User` menyembunyikan `password`, `remember_token`, dan
  `session_generation`.
- Token kartu/aktivasi/recovery disimpan sebagai hash/HMAC; pepper wajib
  dikonfigurasi dan service gagal jika kosong.
- `AuditLog` tidak dapat di-update/delete dan tidak menyimpan secret.
- Token plaintext pelanggan tidak dicatat ke log oleh service tracking.
- Tidak ada secret yang tracked di repository.

### G. Configuration & Transport Security — PASS sebagian, BLOCKED untuk HSTS/CSP

Bukti:

- `config/cors.php` memakai parser origin eksplisit; default non-local kosong;
  `supports_credentials=true` dengan origin terbatas.
- `config/trustedproxy.php` default kosong dan parser menolak `*`/nilai tidak
  valid (fail-closed); `TrustedProxies` mereset state statis tiap request.
- `SecurityResponseHeaders` menetapkan `X-Content-Type-Options`,
  `Referrer-Policy`, `Permissions-Policy`, dan `X-Frame-Options: DENY`.
- CSRF dikecualikan hanya untuk endpoint publik bearer-token dan aktivasi
  merchant; login dan endpoint dashboard tetap dilindungi.
- `statefulApi()` dan `EnsureSessionAuthentication` memisahkan akses SPA
  berbasis sesi dari bearer token.

**BLOCKED**: verifikasi aktual HSTS, CSP, dan perilaku browser/DNS memerlukan
host yang sudah dideploy; belum dapat diuji.

### H. File Storage & Retention — FAIL (F-01)

Bukti:

- Upload bukti pembayaran merchant memakai disk `local` dengan root
  `storage_path('app/private')` (`config/filesystems.php:33-39`) dan menyimpan
  path relatif `subscription-proofs/{store_id}/...`
  (`Merchant/SubscriptionController.php:61`).
- Download admin membangun path dengan
  `storage_path('app/'.$payment->proof_path)`
  (`Admin/SubscriptionPaymentController.php:51`), sehingga menunjuk lokasi yang
  salah dan selalu 404. Variable `$disk` dihitung tetapi tidak dipakai.
- Retention TTS: `PruneQueueAnnouncementAudio` memakai whitelist regex nama file
  dan `QueueAnnouncementAudioService` memakai `flock`, sehingga bagian retensi
  TTS dinilai PASS.

Detail temuan ada di F-01.

### I. Database Constraints & Concurrency — PASS / BLOCKED (MySQL)

Bukti:

- `queue_sessions` memiliki virtual column `active_store_id` dan unique index
  `uq_store_single_active_session` untuk menjamin satu sesi aktif per toko.
- Idempotency queue dilindungi unique index dan pengecekan ganda di dalam
  transaksi/lock.
- Order satu per queue dilindungi unique index dan pengecekan `withTrashed`.
- Beberapa foreign key memakai `restrictOnDelete`/`set null` sesuai kebijakan
  historis.
- Test suite SQLite (bukti terdahulu) mencakup banyak model, migration, dan
  lifecycle.

**BLOCKED**: pengujian integrasi dan concurrency MySQL tidak dapat dijalankan
karena tidak ada listener di `127.0.0.1:3307`.

### J. Dependency & Deployment Security — FAIL (F-02) / BLOCKED (infrastruktur)

Bukti:

- `backend/composer.json` mensyaratkan PHP `^8.4.1`; Laravel 13.45.0 dengan
  Symfony yang sudah dipatch (bukti terdahulu).
- `composer validate --strict` dan `composer audit` sebelumnya PASS tanpa
  advisory; `npm audit --audit-level=low` sebelumnya 0 vulnerability.
- Template deployment tersedia di `deploy/` (nginx, php-fpm, supervisor,
  systemd, logrotate, env produksi), tetapi `deploy/.env.production.example`
  ter-ignore `.gitignore` (F-02).

**BLOCKED**: VPS, domain, TLS, reverse proxy, trusted proxy CIDR, dan secrets
produksi belum tersedia untuk diverifikasi.

---

## 6. Daftar Temuan berdasarkan Tingkat Risiko

Tidak ada temuan Critical, High, atau Medium.

### Low

#### F-01 — Download bukti pembayaran admin selalu 404

- **Risiko**: Low (fungsional/availability; gagal-tertutup, tanpa eksposur data)
- **Area**: H (File Storage & Retention), terkait E
- **Lokasi bukti**:
  - `backend/app/Http/Controllers/Api/V1/Admin/SubscriptionPaymentController.php:47-55`
    (khususnya baris 51)
  - `backend/app/Http/Controllers/Api/V1/Merchant/SubscriptionController.php:55-65`
    (khususnya baris 61)
  - `backend/config/filesystems.php:33-39` (root disk `local` =
    `storage_path('app/private')`)
- **Penyebab**: path dibangun dengan `storage_path('app/'.$proof_path)`,
  sedangkan file disimpan di bawah root `storage_path('app/private')`. Variabel
  `$disk` juga tidak digunakan, sehingga disk non-local tidak didukung.
- **Dampak**: admin tidak dapat membuka bukti pembayaran; proses verifikasi
  subscription payment terhambat. Tidak ada data yang terekspos ke pihak yang
  tidak berhak karena endpoint tetap memerlukan super admin dan hasilnya 404.
- **Rekomendasi**: gunakan `Storage::disk($disk)->path($payment->proof_path)`
  atau `Storage::disk($disk)->response(...)`; tangani disk yang tidak tersedia.
- **Test verifikasi**: unggah proof sebagai merchant, lalu
  `GET /api/v1/admin/subscription-payments/{payment}/proof` sebagai super admin
  harus mengembalikan 200 dengan isi file. Saat ini tidak ada test yang mencakup
  download proof admin.

#### F-02 — `deploy/.env.production.example` ter-ignore `.gitignore`

- **Risiko**: Low (kesiapan deployment)
- **Area**: J (Dependency & Deployment)
- **Lokasi bukti**:
  - `.gitignore:1-5` (`.env`, `.env.*`, `!.env.example`)
  - `deploy/.env.production.example` ada secara lokal tetapi tidak ada di
    `git ls-files deploy`
  - `git check-ignore -v deploy/.env.production.example` →
    `.gitignore:3:.env.*`
- **Penyebab**: pola `.env.*` mengenai template `deploy/.env.production.example`,
  sedangkan negasi hanya untuk `.env.example` di root.
- **Dampak**: template environment produksi/staging tidak akan ikut repository;
  deployer berisiko menyusun konfigurasi sendiri tanpa acuan atau
  menyalin `.env.example` lokal yang default-nya debug aktif.
- **Rekomendasi**: tambahkan negasi `!deploy/.env.production.example` atau
  rename template (mis. `deploy/env.production.example`).
- **Test verifikasi**: `git check-ignore deploy/.env.production.example` harus
  tidak menghasilkan output, dan `git ls-files deploy` memuat template tersebut.

### Informational

#### F-03 — Dokumentasi masih menyebut PHP 8.3+

- **Risiko**: Informational
- **Area**: J (Dependency & Deployment)
- **Lokasi bukti**:
  - `AGENTS.md:19` → "PHP 8.3+"
  - `docs/PRD.md:1215` → "PHP 8.3 atau lebih baru."
  - `backend/composer.json:9` → `"php": "^8.4.1"`
- **Dampak**: risiko provisioning versi PHP yang tidak sesuai; bukan celah
  keamanan langsung.
- **Rekomendasi**: selaraskan dokumen menjadi PHP 8.4.1+.

#### F-04 — File kosong `backend/Admin123` dan `backend/test@example.com,`

- **Risiko**: Informational
- **Area**: F (Secrets & Sensitive Data Handling) / higienitas repo
- **Lokasi bukti**:
  - `backend/Admin123` (0 byte, tidak di-ignore)
  - `backend/test@example.com,` (0 byte, tidak di-ignore)
  - `git check-ignore` → tidak di-ignore
- **Dampak**: tidak berisi secret (kosong), tetapi nama file menyerupai
  kredensial dan dapat membingungkan atau ikut ter-commit sebagai noise.
- **Rekomendasi**: hapus sebelum commit; pastikan tidak masuk repository.

#### F-05 — Merchant recovery token belum memiliki jalur operasional

- **Risiko**: Informational (fungsional)
- **Area**: E (Business Logic), terkait A
- **Lokasi bukti**:
  - `backend/app/Services/Platform/MerchantRecoveryService.php:23-55`
    (mengembalikan `token` plaintext)
  - `backend/app/Http/Controllers/Api/V1/Merchant/RecoveryController.php:11-16`
    (tidak mengembalikan `token` ke client)
  - `backend/app/Http/Controllers/Api/V1/Admin/MerchantRecoveryController.php`
    (tidak ada endpoint pengambilan token; DB hanya menyimpan `token_digest`)
- **Dampak**: alur recovery tidak dapat diselesaikan karena token tidak
  dikirimkan/diambil melalui kanal apa pun. Tidak ada eksposur token.
- **Rekomendasi**: tetapkan kanal pengiriman/penyamaran token yang aman dan
  operasional (di luar API publik), lalu tambahkan test end-to-end.

#### F-06 — Idempotency replay mengembalikan access token pelanggan

- **Risiko**: Informational (desain diterima)
- **Area**: D (Public Customer)
- **Lokasi bukti**:
  - `backend/app/Services/Customer/CustomerQueueCreationService.php:201-249`
  - `backend/app/Http/Requests/PublicCustomer/CreateCustomerQueueRequest.php:61-73`
    (Idempotency-Key wajib UUID v4)
  - `backend/app/Http/Resources/PublicCustomer/PublicQueueCreatedResource.php`
    (mengembalikan access token ke pemilik tiket)
- **Dampak**: replay dengan key dan payload yang sama mengembalikan access token
  pelanggan. Ini adalah desain yang diterima, tetapi Idempotency-Key efektif
  bertindak sebagai rahasia. Jika key bocor, pemegang key + token toko dapat
  memperoleh access token pelanggan.
- **Rekomendasi**: perlakukan Idempotency-Key sebagai rahasia; jangan log
  nilainya; dokumentasikan batas replay.

#### F-07 — `.env.example` default `APP_DEBUG=true` dan `APP_ENV=local`

- **Risiko**: Informational
- **Area**: G (Configuration & Transport)
- **Lokasi bukti**:
  - `backend/.env.example` (`APP_ENV=local`, `APP_DEBUG=true`)
  - `deploy/.env.production.example` sudah aman (`staging`, debug nonaktif),
    tetapi lihat F-02 terkait tracking file
- **Dampak**: jika `.env.example` disalin mentah ke produksi, detail error dan
  stack trace dapat terekspos.
- **Rekomendasi**: dokumentasikan bahwa template produksi wajib dipakai dan
  `APP_DEBUG=false`; pertimbangkan default yang lebih aman atau penamaan yang
  lebih eksplisit untuk template lokal.

---

## 7. Bukti Test dan Command

Bukti validasi berikut berasal dari fase build/deployment preparation sebelum
audit ini. **Tidak dijalankan ulang** selama audit READ-ONLY.

| Pemeriksaan | Hasil |
|---|---|
| `composer validate --strict` | PASS |
| `composer audit` | PASS, tanpa advisory |
| `composer check-platform-reqs --lock` | PASS (PHP 8.5.4) |
| `npm ls --depth=0` | PASS |
| `npm audit --audit-level=low` | PASS, 0 vulnerability |
| `uv lock --check --project tts` | PASS |
| Test suite SQLite | 140 test / 1251 assertion PASS |
| Test JS | 19 PASS |
| Vite build ke `/tmp` | PASS |
| `SchedulerConfigurationTest` | PASS (1 test, 8 assertion) |
| `pint --test routes/console.php tests/Feature/SchedulerConfigurationTest.php` | PASS |
| Parse Dotenv `backend/.env.example` | PASS |
| Parse Dotenv `deploy/.env.production.example` | PASS |
| `bash -n scripts/backup-mysql.sh` | PASS |
| `git diff --check` | PASS |

Bukti inspeksi kode utama yang mendukung status area:

- `backend/bootstrap/app.php` — middleware stack, CSRF exemption, broadcasting.
- `backend/app/Models/Scopes/TenantScope.php` — fail-closed `1 = 0`.
- `backend/app/Support/TenantContext.php` — set-once tenant context.
- `backend/app/Http/Middleware/*` — session, role, tenant, capability guards.
- `backend/app/Policies/*` — matriks otorisasi.
- `backend/app/Models/Builders/UserBuilder.php`,
  `backend/app/Models/Builders/AppendOnlyBuilder.php` — proteksi mass
  assignment/lifecycle.
- `backend/app/Services/Auth/*` — login limiter, eligibility, session revoke.
- `backend/app/Services/Customer/*` — queue/order publik, tracking, resolusi
  toko.
- `backend/app/Services/Merchant/QueueManagementService.php` — transisi status
  dan lock.
- `backend/config/{cors,sanctum,session,trustedproxy,security_headers}.php`.
- `backend/routes/api.php`, `backend/routes/channels.php`.
- `backend/database/migrations/*` — constraint, unique index, foreign key.
- `backend/tests/Feature/*` dan `backend/tests/Unit/*` — cakupan test yang ada.

Catatan: status PASS pada laporan ini adalah hasil inspeksi implementasi dan
bukti test terdahulu, bukan hasil eksekusi test selama audit.

---

## 8. Pemeriksaan BLOCKED

| Pemeriksaan | Status | Alasan |
|---|---|---|
| Integrasi MySQL (`127.0.0.1:3307`) | BLOCKED | Tidak ada listener/database target |
| Concurrency test MySQL | BLOCKED | Bergantung pada MySQL target |
| VPS deployment | BLOCKED | Infrastruktur belum tersedia |
| Domain dan DNS | BLOCKED | Belum ada domain |
| TLS/HTTPS dan HSTS | BLOCKED | Tidak ada host terdeploy |
| CSP aktual di browser | BLOCKED | Tidak ada host terdeploy |
| Reverse proxy / trusted proxy CIDR | BLOCKED | Belum ada topologi proxy |
| PHP 8.4.1 tepat | BLOCKED | Runtime lokal 8.5.4 |
| Backup/restore rehearsal | BLOCKED | `age` belum terpasang, belum ada rehearsal |
| Secrets produksi | BLOCKED | Tidak boleh/tidak tersedia |
| Test suite ulang | NOT TESTED | Audit READ-ONLY, tidak menjalankan test |

Semua item di atas tidak boleh dianggap PASS sampai diverifikasi pada
lingkungan yang sesuai.

---

## 9. Dokumentasi yang Tidak Konsisten

1. **Versi PHP**
   - `AGENTS.md:19` menyebut PHP 8.3+.
   - `docs/PRD.md:1215` menyebut PHP 8.3 atau lebih baru.
   - `backend/composer.json:9` mensyaratkan `^8.4.1`.
   - Dokumentasi deployment terbaru (STAGE 8.6/8.7/8.8) sudah menyebut 8.4.1.
2. **Template environment deploy**
   - `deploy/.env.production.example` ada secara lokal, tetapi ter-ignore
     `.gitignore` sehingga tidak tercatat sebagai bagian repository (F-02).

Tidak ada ketidaksesuaian dokumentasi lain yang ditemukan pada lingkup audit
ini.

---

## 10. Security Remediation yang Masih Diperlukan

Berdasarkan temuan di atas:

1. **F-01 (Low)**: perbaiki cara admin mengambil bukti pembayaran agar memakai
   disk storage yang benar (`Storage::disk($disk)->path(...)` atau
   `->response(...)`), lalu tambahkan feature test download proof admin.
2. **F-02 (Low)**: pastikan `deploy/.env.production.example` ikut repository
   dengan menambahkan negasi `.gitignore` atau rename template.
3. **F-03 (Info)**: selaraskan `AGENTS.md` dan `docs/PRD.md` ke PHP 8.4.1+.
4. **F-04 (Info)**: hapus `backend/Admin123` dan
   `backend/test@example.com,` sebelum commit.
5. **F-05 (Info)**: tetapkan kanal pengiriman/pengambilan recovery token yang
   aman dan operasional.
6. **F-06 (Info)**: dokumentasikan Idempotency-Key sebagai rahasia dan pastikan
   tidak pernah dilog.
7. **F-07 (Info)**: dokumentasikan kewajiban `APP_DEBUG=false` dan
   `APP_ENV=production/staging` untuk deployment.

Tidak ada remediasi Critical/High/Medium yang diperlukan berdasarkan audit ini.

---

## 11. Deployment Security Blockers

Hal-hal berikut harus diselesaikan/diverifikasi sebelum produksi:

1. **Infrastruktur staging/produksi**: VPS, domain, DNS.
2. **TLS dan HSTS**: sertifikat, konfigurasi HTTPS, dan kebijakan HSTS.
3. **CSP**: verifikasi CSP report-only/enforced pada browser nyata.
4. **Reverse proxy dan trusted proxy CIDR**: konfigurasi aktual dan pengujian
   spoofing header.
5. **Database MySQL**: konektivitas, migrasi, constraint, dan concurrency test.
6. **Backup/restore**: instalasi `age` (atau mekanisme enkripsi setara),
   rehearsal restore, dan verifikasi retensi.
7. **PHP 8.4.1 tepat**: verifikasi runtime produksi sesuai `composer.json`.
8. **Secrets produksi**: `APP_KEY`, pepper aktivasi/recovery, artifact key, dan
   kredensial database dikelola aman (tidak di repo).
9. **Scheduler dan queue worker**: konfigurasi systemd/supervisor serta
   `withoutOverlapping`/`onOneServer` pada environment nyata.
10. **Test suite final**: jalankan ulang seluruh test pada environment target
    sebelum go-live.

---

## 12. Kesimpulan dan Rekomendasi Tahap Berikutnya

Kesimpulan:

- Tidak ditemukan temuan keamanan Critical, High, atau Medium pada audit ini.
- Area autentikasi, otorisasi/isolasi tenant, validasi, endpoint publik,
  business logic, penanganan rahasia, serta constraint database menunjukkan
  implementasi yang konsisten dan fail-closed.
- Dua area FAIL (H dan J) disebabkan temuan Low yang bersifat fungsional dan
  kesiapan deployment, bukan kebocoran data atau bypass otorisasi.
- Sejumlah pemeriksaan penting masih BLOCKED karena keterbatasan infrastruktur
  dan runtime, sehingga belum ada klaim bahwa sistem siap produksi sepenuhnya.

Rekomendasi tahap berikutnya:

1. Perbaiki F-01 dan F-02, lalu jalankan feature test terkait.
2. Selaraskan dokumentasi (F-03) dan bersihkan file sisa (F-04).
3. Selesaikan desain operasional recovery token (F-05) dan dokumentasikan
   penanganan Idempotency-Key (F-06).
4. Siapkan infrastruktur staging untuk menyelesaikan seluruh item BLOCKED
   (TLS/HSTS/CSP, trusted proxy, MySQL, backup/restore, PHP 8.4.1).
5. Jalankan ulang seluruh test suite pada environment target sebelum deployment.
6. Setelah remediation dan verifikasi staging selesai, lanjutkan ke tahap
   deployment produksi sesuai checklist.

**Status akhir audit: SELESAI dengan 0 Critical, 0 High, 0 Medium, 2 Low,
5 Informational, dan sejumlah pemeriksaan BLOCKED yang harus diselesaikan
sebelum produksi.**

---

## 13. Pembaruan Status Remediasi (Pasca-Audit)

Bagian ini ditambahkan setelah audit awal dan **tidak mengubah temuan asli pada
Bagian 6–12**. Bagian ini menambahkan status F-01, F-02, dan F-05; temuan historis lain mengikuti Bagian 6–12.

### 13.1 F-01 — Download bukti pembayaran admin

**Status: FIXED (kode + feature test), terverifikasi pada SQLite.**

File yang diubah/ditambah:

- `backend/app/Http/Controllers/Api/V1/Admin/SubscriptionPaymentController.php`
- `backend/tests/Feature/Subscription/SubscriptionPaymentProofTest.php`
- `backend/phpunit.sqlite.xml` (menambahkan test baru ke suite regresi SQLite)

Perbaikan:

- `proof()` kini memakai `Storage::disk($disk)` dan `Storage::disk($disk)->exists(...)`,
  lalu mengembalikan `response(..., 'attachment')` dari disk yang sama dengan
  tempat upload (`local`, root `storage_path('app/private')`).
- Path kosong, disk tidak terdaftar, file tidak ada, dan error storage semuanya
  menghasilkan 404. Tidak ada penggunaan `storage_path('app/...')` dan tidak ada
  path internal yang dibocorkan ke response.
- Route tetap berada di grup `dashboard.super_admin` + `tenant.platform`, sehingga
  hanya super admin yang dapat mengakses.

Test yang ditambahkan (8 test, 18 assertion):

- Merchant upload proof lalu super admin download dan isi file sama.
- Request tanpa autentikasi → 401.
- Merchant ke endpoint admin → 403.
- File hilang → 404.
- Payment tanpa proof → 404.
- Disk tidak tersedia → 404 tanpa membocorkan `storage_path()`.
- Path traversal `../../.env` → 404.
- Merchant mengunggah proof untuk payment toko lain → 403.

Hasil command:

```bash
./vendor/bin/pint --test app/Http/Controllers/Api/V1/Admin/SubscriptionPaymentController.php tests/Feature/Subscription/SubscriptionPaymentProofTest.php
# passed

./vendor/bin/phpunit -c phpunit.sqlite.xml tests/Feature/Subscription/SubscriptionPaymentProofTest.php
# OK (8 tests, 18 assertions)

./vendor/bin/phpunit -c phpunit.sqlite.xml tests/Feature/Subscription/Phase3SubscriptionTest.php
# OK (6 tests, 21 assertions)

./vendor/bin/phpunit -c phpunit.sqlite.xml
# OK (148 tests, 1269 assertions)
```

### 13.2 F-02 — `deploy/.env.production.example` ter-ignore

**Status: FIXED dan sudah masuk commit `2eb5e98`.**

Perubahan:

- `.gitignore` menambahkan negasi `!deploy/.env.production.example` setelah pola
  `.env.*`, sehingga template deployment dapat di-track tanpa membuka `.env`
  lokal/rahasia.

Verifikasi:

```bash
git check-ignore -v deploy/.env.production.example
# .gitignore:5:!deploy/.env.production.example

git check-ignore deploy/.env.production.example
# exit 1 (tidak di-ignore)

git ls-files -- deploy/.env.production.example
# deploy/.env.production.example

git show --stat --oneline 2eb5e98
# 2eb5e98 fix(security): remediate payment proof and deployment template findings
# ... deploy/.env.production.example | 88 +++
```

`.env`, `backend/.env`, dan `deploy/.env` tetap ter-ignore dan tidak masuk
commit. `deploy/.env.production.example` sudah tracked dan sudah masuk commit
`2eb5e98`; tidak ada lagi langkah `git add` yang tertunda untuk template ini.
Koreksi ini hanya memperbarui status pasca-commit dan tidak mengubah temuan
historis F-02 pada Bagian 6–12.

### 13.3 F-05 — Merchant recovery token

**Status: FIXED (kode + feature test), terverifikasi pada SQLite.**

Perubahan:

- Super Admin dapat menerbitkan token one-time untuk merchant tanpa login merchant, baik lewat target merchant maupun request `pending` yang sudah ada.
- Token plaintext hanya dikembalikan sekali pada respons POST issue/reissue dengan `Cache-Control: no-store` dan `Pragma: no-cache`; index/show, resource, audit, dan log tidak memuat token/digest.
- Token disimpan sebagai HMAC-SHA-256 dengan `TAPZY_RECOVERY_PEPPER`; pepper kosong fail-closed. TTL default 15 menit melalui `TAPZY_RECOVERY_TOKEN_TTL_MINUTES` (minimum 1).
- Issuance/reissue baru menginvalidasi token `approved` lama secara transaksional; reissue/revoke tidak dapat dilakukan pada token `used`/`rejected`; completion memakai pesan generik dan mencabut session.
- Recovery dapat diselesaikan untuk toko inactive/expired tanpa mengubah store atau subscription; user/toko soft-deleted dan non-merchant ditolak.
- Endpoint merchant request lama tetap menjadi sinyal `pending` tanpa token. Endpoint reset password Super Admin lama tetap tersedia.
- Rate limiter ditambahkan untuk issue/reissue/revoke admin dan completion per IP + digest token.

Remediasi tiga temuan Low hasil review read-only:

- **L01 — token malformed:** `CompleteMerchantRecoveryRequest` memakai `bail` dan pesan validasi token yang sama dengan service. Token malformed, tidak lengkap, atau berformat salah tidak diteruskan ke HMAC/database dan menghasilkan pesan `Token recovery tidak valid atau sudah kedaluwarsa.`; validasi password tetap terpisah.
- **L02 — target limiter:** helper limiter me-resolve `user_id` merchant dari recovery request pada saat throttle berjalan, sehingga dua recovery request milik merchant yang sama berbagi bucket target. Merchant berbeda memakai bucket berbeda; target yang tidak dapat di-resolve memakai bucket `unresolved` fail-closed. Limiter admin/IP yang sudah ada tetap dipertahankan.
- **L03 — redaksi audit free-text dan rejection reason:** `note`, `reason` audit, dan `rejection_reason` dilewatkan ke `AuditLogService::redactSensitiveText()` sebelum disimpan. Nilai 64 karakter alfanumerik (token/digest), pola `Bearer`, assignment kredensial seperti `token=`, `secret=`, `pepper=`, atau `api_key=`, serta credential pada `Authorization: Basic|Bearer` diganti `[REDACTED]`; skema Authorization dipertahankan tetapi credential tidak. `rejection_reason` di database, audit, dan resource Super Admin konsisten memakai versi redacted. Metadata non-sensitif tetap utuh. Deteksi bersifat berbasis pola dan tidak menjamin semua secret arbitrer tanpa label dapat dikenali.

File utama:

- `backend/app/Services/Platform/MerchantRecoveryService.php`
- `backend/app/Services/Audit/AuditLogService.php`
- `backend/app/Http/Controllers/Api/V1/Admin/MerchantRecoveryController.php`
- `backend/app/Http/Controllers/Api/V1/Merchant/RecoveryController.php`
- `backend/app/Http/Requests/Admin/Merchant/AdminMerchantRecoveryActionRequest.php`
- `backend/app/Http/Requests/Admin/Merchant/RejectMerchantRecoveryRequest.php`
- `backend/app/Http/Requests/Merchant/CompleteMerchantRecoveryRequest.php`
- `backend/app/Http/Resources/MerchantRecoveryRequestResource.php`
- `backend/app/Providers/AppServiceProvider.php`
- `backend/tests/Feature/Admin/MerchantRecoveryTokenTest.php`
- `backend/tests/Feature/Merchant/MerchantPasswordRecoveryTest.php`
- `backend/phpunit.sqlite.xml`

Hasil command:

```bash
./vendor/bin/pint --test app/Services/Audit/AuditLogService.php app/Services/Platform/MerchantRecoveryService.php tests/Feature/Admin/MerchantRecoveryTokenTest.php
# passed

./vendor/bin/phpunit -c phpunit.sqlite.xml tests/Feature/Admin/MerchantRecoveryTokenTest.php tests/Feature/Merchant/MerchantPasswordRecoveryTest.php
# OK (34 tests, 282 assertions)

./vendor/bin/phpunit -c phpunit.sqlite.xml
# OK (182 tests, 1551 assertions)

composer validate --no-check-publish
# ./composer.json is valid
```

MySQL migration/constraint/concurrency untuk alur ini tetap BLOCKED karena
`127.0.0.1:3307` tidak tersedia.

### 13.4 Batasan yang Masih Berlaku

- Pengujian tetap dilakukan pada SQLite. MySQL `127.0.0.1:3307` masih BLOCKED
  (tidak ada listener), sehingga migration/constraint/concurrency MySQL belum
  diverifikasi ulang.
- Verifikasi staging (VPS, domain, TLS, HSTS, CSP, reverse proxy, trusted proxy
  CIDR, backup/restore dengan `age`, dan runtime PHP 8.4.1 tepat) masih BLOCKED.
- F-05 sudah ditutup pada 13.3; temuan Informational lain mengikuti Bagian 6–12 sampai ada pembaruan terpisah.
- Tidak ada commit, push, perubahan `.env`, akses database eksternal, atau
  perubahan rahasia pada pekerjaan remediasi ini.

### 13.5 Status Setelah Remediasi

- F-01: FIXED (terverifikasi SQLite).
- F-02: FIXED dan sudah masuk commit `2eb5e98`.
- F-05: FIXED (terverifikasi SQLite); L01–L03 hasil review read-only sudah diremediasi dan diuji.
- Temuan Low terbuka: 0 (F-01 dan F-02 sudah di-commit; L01–L03 F-05 sudah ditutup).
- Temuan Informational lain di luar F-05 mengikuti Bagian 6–12 sampai ada pembaruan terpisah.
- Critical/High/Medium: 0.
- Pemeriksaan BLOCKED: MySQL dan infrastruktur staging/produksi (lihat Bagian 11).
