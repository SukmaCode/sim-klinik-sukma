# Dokumentasi Progres Implementasi SIM Klinik Sukma

**Terakhir diperbarui:** 2 Januari 2027  
**Status keseluruhan:** Seluruh **Tahap 0, Tahap 1, Tahap 2 (Gelombang 2A & 2B), dan Tahap 3 (Gelombang 3A & 3B)** selesai diimplementasikan dan terverifikasi.

---

## 1. Ringkasan Stack & Metrik Proyek

| Komponen | Versi / Nilai Aktual |
| --- | --- |
| PHP & Framework | PHP `8.5.12`, Laravel `13.50.0` |
| Frontend | Inertia.js `v2`, React `19`, TypeScript `5.7`, Tailwind CSS `v4`, Vite `6.4` |
| Realtime | Laravel Reverb `^1.15`, `laravel-echo` `2.6.5`, `pusher-js` `8.6.0` |
| Database | MySQL `8.0.30` (Laragon) |
| Testing | PHPUnit `12` |
| Package Manager JS | `pnpm` |
| Arsitektur Backend | Modular Monolith ringan (`app/Modules/`, `config/modules.php`, `App\Support\ModuleServiceProvider`) |

| Metrik | Jumlah |
| --- | --- |
| Modul aktif (`config/modules.php`) | **11 modul** (`Audit`, `Auth`, `Billing`, `Clinic`, `Integration`, `Laboratory`, `MedicalRecord`, `Patient`, `Pharmacy`, `Reporting`, `Visit`) |
| Route terdaftar (`php artisan route:list`) | **130 route** |
| Halaman Inertia React TSX | **31 halaman** (29 halaman modul + 2 halaman pengaturan akun) |
| Migrasi database lokal (`database/migrations/`) | **15 file** (78 tabel + trigger immutability `000011` + penyempurnaan `000012`) |
| Migrasi database cloud (`database/migrations/cloud/`) | **1 file** (8 tabel pada koneksi `mysql_cloud`) |
| Database MySQL lokal | **4 database** (`sim_klinik_local`, `sim_klinik_cloud`, `sim_klinik_local_test`, `sim_klinik_cloud_test`) |
| Seeder (`database/seeders/`) | **11 file** (7 inti + 4 seeder demo operasional) |
| Artisan command kustom (`app/Console/Commands/`) | **5 command** (`make:module`, `payments:sync-cloud`, `integrations:dispatch-outbox`, `backup:run`, `backup:verify`) |

---

## 2. Progres Detail per Tahap

### Tahap 0 - Fondasi, Keamanan, Audit & Design System
- [x] Upgrade framework ke **Laravel 13** dan **PHPUnit 12**.
- [x] Penyiapan database MySQL `8.0.30` (`sim_klinik_local`, `sim_klinik_cloud`, `sim_klinik_local_test`) dan migrasi penuh termasuk:
  - `2026_12_31_000011_create_immutability_triggers.php` (trigger append-only untuk audit & immutability RME yang sudah disahkan).
  - `2026_12_31_000012_add_foundation_schema_refinements.php` (harga jual default obat, kolom merge pasien, pembatalan dispensing, kolom MFA, constraint login identifier, indeks FEFO).
- [x] Modul **Audit** (`app/Modules/Audit/`): `AuditLogger` untuk `activity_logs` & `access_logs` append-only dengan redaksi field sensitif.
- [x] Modul **Auth** (`app/Modules/Auth/`): autentikasi berbasis username/email, RBAC 9 peran sistem & 32 izin (`RbacSeeder`), penegakan **1 peran aktif per pengguna**, halaman manajemen pengguna (`/users`), dan penonaktifan tanpa menghapus jejak audit.
- [x] Implementasi Design System Light Mode sesuai `DESIGN.md`: font self-hosted **Plus Jakarta Sans** (`public/assets/fonts`), layout 3-state responsif `ClinicShell` (`resources/js/layouts/clinic-shell.tsx`), komponen reusable (`AlertBanner`, `StatusTag`, `DataState`).

### Tahap 1 - Alur Rawat Jalan Inti (Dev 1 & Dev 2)

#### Bagian Dev 1 (Master Klinik, Pasien & Kunjungan)
- [x] Modul **Clinic** (`app/Modules/Clinic/`): profil klinik, katalog layanan & tarif, data tenaga kesehatan, jadwal dokter + pengecualian (`/clinic/schedules`), dan pemeriksaan kesehatan server (`/clinic/settings`).
- [x] Modul **Patient** (`app/Modules/Patient/`): registrasi pasien dengan No. RM otomatis, enkripsi NIK (opsional sementara untuk kasus darurat/bayi), manajemen alergi, deteksi duplikat, dan merge pasien terkontrol.
- [x] Modul **Visit** (`app/Modules/Visit/`): pendaftaran rawat jalan (`walk_in` / `appointment`), nomor antrean poli sekuensial, log panggilan antrean append-only, pembatalan kunjungan, dan gerbang penyelesaian kunjungan (`VisitGateway::completeVisitIfEligible`).

#### Bagian Dev 2 (RME, Farmasi & Kasir)
- [x] Modul **MedicalRecord** (`app/Modules/MedicalRecord/`): tanda vital + kalkulasi BMI, assessment awal perawat, catatan dokter SOAP + diagnosis ICD-10 + tindakan terhubung ke billing, pengesahan immutable, amendemen append-only, dan `medical_record_access_logs`.
- [x] Modul **Pharmacy** (`app/Modules/Pharmacy/`): master obat (`PharmacyMasterSeeder`), manajemen batch & kedaluwarsa berbasis **FEFO** (batch tanpa tanggal kedaluwarsa di urutan akhir), pemotongan stok **hanya saat dispensing**, serta `stock_movements` append-only.
- [x] Modul **Billing** (`app/Modules/Billing/`): pembuatan invoice snapshot + deduplikasi item, pembayaran penuh/sebagian/split (**Tunai** & **Transfer Bank**), penerbitan struk + log cetak ulang (`reprint`), void & refund berbasis RBAC.
- [x] Pengujian end-to-end lintas 6 modul inti (`tests/Feature/OutpatientEndToEndTest.php`).

### Tahap 2 - Gelombang 2A (Laboratorium, Laporan & Audit Viewer)
- [x] Modul **Laboratory** (`app/Modules/Laboratory/`): master tes FKTP (`LabMasterSeeder`), order lab langsung dari RME (`lab_orders.create` pada peran `dokter`), pengambilan sampel, input & validasi hasil, koreksi hasil berversi, cetak hasil lab (`LabResultPrint.tsx`), serta integrasi penagihan & gerbang selesai kunjungan.
- [x] Modul **Reporting** (`app/Modules/Reporting/`): dashboard operasional berbasis peran (`WorkspaceHome.tsx`), laporan keuangan/operasional/farmasi (`/reports`), perhitungan pendapatan bersih pasca-refund, dan ekspor CSV (`/reports/export`) dengan sanitasi formula.
- [x] **Audit Viewer** (`/audit`, `AuditIndex.tsx`): tampilan read-only 3 tab (Aktivitas Sistem, Akses Sistem, Akses RME).
- [x] Upgrade `EnsurePermission` untuk mendukung izin OR (`permA|permB`).

### Tahap 2 - Gelombang 2B (Shift Kasir, Procurement & Opname Farmasi, Berkas Pasien, Antrean Realtime)
- [x] **Billing Sesi Kasir** (`/billing/shifts`, `CashierShiftsIndex.tsx`): gerbang wajib sesi kasir terbuka sebelum menerima pembayaran, transaksi kas masuk/keluar (`cash_transactions`), penutupan, rekonsiliasi selisih, dan review atasan.
- [x] **Pharmacy Procurement, Stock Opname & Batal Dispensing**: manajemen supplier, Purchase Order (PO), Goods Receipt (menambah batch stok baru), Stock Opname (perhitungan selisih & approval penyesuaian), dan pembatalan dispensing (`return_in`, diblokir bila sudah masuk invoice berbayar).
- [x] **Patient Berkas Digital Privat** (`/patients/{patient}/documents*`): unggah/unduh/hapus pada disk privat `storage/app/private` (`serve: false`), otorisasi tenant, dan `document_access_logs` append-only.
- [x] **Visit Layar Antrean Realtime** (`/visits/display`, `QueueDisplay.tsx`): integrasi **Laravel Reverb** + **Laravel Echo** (channel privat `clinic.{clinicId}.queue`), privasi inisial nama pasien, dan fallback polling 30 detik.
- [x] Upgrade `MenuRegistry` untuk mendukung izin OR (`permA|permB`).

### Tahap 3 - Gelombang 3A (TOTP MFA + QRIS Dinamis & Sinkronisasi Lokal-Cloud)
- [x] **TOTP MFA (Opsional per Akun)** (`app/Modules/Auth/Services/TotpService.php`):
  - Implementasi pure-PHP RFC 6238 (tanpa package Composer tambahan), 6 digit, interval 30 detik, jendela ±1 langkah, dan 8 kode pemulihan sekali pakai ter-hash.
  - Alur login 2 tahap (`/login` -> `/login/mfa`, `MfaChallenge.tsx`) dengan rate-limit 5 percobaan/60 detik.
  - Pengaturan mandiri (`/settings/mfa`, `MfaSettings.tsx`) terhubung dari halaman Profil, Ubah Kata Sandi, dan kartu profil sidebar.
  - Fitur **Reset MFA** oleh Owner/Admin (`POST /users/{user}/reset-mfa`, wajib alasan audit) pada `UsersIndex.tsx`.
- [x] **QRIS Dinamis, Cloud Payment API & Sinkronisasi Lokal-Cloud** (`app/Modules/Billing/Cloud/`):
  - 8 model koneksi `mysql_cloud` (`CloudClinic`, `ServiceClient`, `CloudPaymentIntent`, `WebhookEvent`, `CloudPaymentSyncAttempt`, `SyncAcknowledgement`, `CloudAuditLog`, `CloudHealthLog`) dan `CloudPaymentSeeder`.
  - Isolasi pengujian pada database keempat: `sim_klinik_cloud_test`.
  - `MidtransQrisGateway` (otomatis memakai Midtrans Core API saat `MIDTRANS_SERVER_KEY` diisi, atau **Sandbox Simulator** lokal saat kosong) dengan verifikasi signature **SHA-512** asli.
  - Endpoint cloud `/api/cloud/v1/*` terproteksi `X-Clinic-Client-Key` (SHA-256 hash + scope check), penyimpanan `webhook_events` terenkripsi sebelum HTTP 200, idempotensi per `provider_event_id`, proteksi out-of-order (tidak pernah menurunkan status `paid`), dan `needs_review` saat selisih nominal/mata uang.
  - `QrisPaymentService` (wajib sesi kasir terbuka, nol PII/RME ke cloud), `CloudPaymentSyncService` (ACK ke cloud hanya dikirim setelah commit DB lokal sukses), dan scheduler `payments:sync-cloud` tiap menit.
  - Kartu QRIS Dinamis + tombol **Sinkronkan Status QRIS** & **Simulasikan Webhook Lunas (Sandbox)** di `InvoiceDetail.tsx`, toggle metode pembayaran di `SettingsIndex.tsx`, dan pemantauan koneksi cloud aktif di `SystemHealthSnapshot` & `HealthCheckService`.

### Tahap 3 - Gelombang 3B (Integrasi BPJS FKTP & SATUSEHAT Outbox + Backup Terenkripsi & Verifikasi Restore)
- [x] Modul **Integration** (`app/Modules/Integration/`, menu **Integrasi Eksternal** `/integrations`):
  - Konfigurasi terenkripsi (`Crypt`) untuk **BPJS PCare FKTP**, **BPJS Antrol FKTP**, dan **SATUSEHAT FHIR R4**; secret lama dipertahankan saat input dikosongkan; nol kebocoran secret ke browser atau `activity_logs`.
  - `BpjsFktpAdapter` (signature HMAC-SHA256 resmi: `X-cons-id`, `X-timestamp`, `X-signature`, `user_key`, `X-Authorization` PCare) dan `SatusehatFhirAdapter` (pembangun `Bundle` FHIR R4 `Encounter` + `Condition` ICD-10 tanpa NIK mentah + OAuth2 `client_credentials`).
  - `OutboxService` dengan hook non-blocking otomatis pada `VisitRegistrationService` (enqueue `bpjs_antrol` khusus kunjungan BPJS) dan `MedicalRecordService` (enqueue `satusehat` & `bpjs_pcare` saat `doctor_note` disahkan).
  - Pengiriman terjadwal `integrations:dispatch-outbox` tiap menit, retry eksponensial, eskalasi `needs_review` setelah 5 kegagalan, dan tombol **Coba Ulang** manual di `IntegrationsIndex.tsx`.
- [x] **Backup Lokal Terenkripsi & Verifikasi Restore** (`app/Modules/Clinic/`, menu **Backup & Pemulihan** `/clinic/backups`):
  - `BackupService` dengan format envelope biner `SIMKBK01` (`gzip` + `AES-256-CBC` + `HMAC-SHA256`).
  - Ekspor database via `mysqldump.exe` dengan fallback otomatis ke pure-PHP PDO exporter (mengecualikan *generated columns*), serta pencadangan berkas privat `patient-documents` beserta SHA-256 per file.
  - Kebijakan retensi (minimal selalu menyisakan 3 backup terbaru), target RPO/RTO (`<= 60 menit` / `<= 120 menit`), salinan opsional ke path offsite/NAS, unduh arsip teraudit, deteksi manipulasi/korupsi byte, dan uji restore SQL nyata ke skema sementara terisolasi `sim_klinik_restore_verify`.
  - Command `backup:run` & `backup:verify`, penjadwalan otomatis di `routes/console.php` (DB per jam, Full harian pukul `02:00`), serta komponen health check `backup` di `HealthCheckService`.

---

## 3. Ringkasan Verifikasi Akhir

| Jenis Pemeriksaan | Hasil |
| --- | --- |
| PHP Syntax Lint (`php -l`) | `0` error di seluruh file modul, controller, service, command, dan test |
| Migrasi & Seeding (`sim_klinik_local`, `sim_klinik_cloud`, `sim_klinik_cloud_test`) | EXIT `0` (15 migrasi lokal + 1 cloud + seluruh seeder inti & demo) |
| Suite PHPUnit (`php artisan test`) | **55 / 55 pengujian unik lulus** (run penuh Gelombang 3B: `54 passed`, `1 failed` pada mismatch kolom `icd_code` vs `diagnosis_code`; setelah perbaikan, `IntegrationAndOutboxFeatureTest` lulus **`3 passed (47 assertions)`**) |
| Smoke Test CLI Backup & Restore | `backup:run --type=database --verify` EXIT `0` (`sql_bytes=291712`, verifikasi `5 ms`); `backup:verify --restore-test` EXIT `0` (**78 tabel** dipulihkan ke `sim_klinik_restore_verify`, `clinics=1`, `elapsed_ms=5677`) |
| Smoke Test CLI Outbox | `integrations:dispatch-outbox` EXIT `0` |
| TypeScript (`npx tsc --noEmit`) | EXIT `0` |
| ESLint (`pnpm run lint`) | EXIT `0` |
| Production Build (`pnpm run build`) | EXIT `0` (`public/build` selesai dalam `7.11s`) |
| Audit Statis Frontend (76 file TS/TSX) | `0` em dash, `0` URL CDN eksternal, `0` panah emoji dekoratif; 1 hit `min-h-screen` hanya pada starter bawaan tidak terpakai (`resources/js/components/app-shell.tsx`) |

> **Catatan keterbatasan verifikasi:** Verifikasi antarmuka dilakukan melalui HTTP/Inertia feature tests, TypeScript check, ESLint, Vite build, CLI smoke test, dan audit statis (belum dilakukan klik-melalui manual pada browser live).

---

## 4. Checklist Kesiapan Go-Live / Produksi

- [ ] Isi kredensial produksi pada `.env` / UI Pengaturan: `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION=true`, `BACKUP_ENCRYPTION_KEY`, serta kredensial BPJS PCare/Antrol & SATUSEHAT.
- [ ] Tetapkan lokasi fisik backup offsite/NAS/drive eksternal pada halaman `/clinic/backups` dan pastikan kunci `APP_KEY` / `BACKUP_ENCRYPTION_KEY` disimpan terpisah dari arsip `.simkbk`.
- [ ] Aktifkan worker/scheduler produksi di server lokal: Windows Task Scheduler atau cron untuk `php artisan schedule:run` (tiap menit), daemon `php artisan reverb:start`, serta `php artisan queue:work`.
- [ ] Pastikan akses jaringan LAN menggunakan HTTPS melalui reverse proxy (Nginx/Caddy) dan firewall hanya membuka port yang diperlukan.
- [ ] Lakukan UAT manual di browser bersama perwakilan masing-masing peran (mengacu pada daftar akun demo di `database/akundemo.md`).
