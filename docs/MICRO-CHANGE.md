# Dokumentasi Perubahan Kecil (Micro-Changes)

**Terakhir diperbarui:** 2 Januari 2027  
Dokumen ini mencatat seluruh penyesuaian kecil pada fitur, alur bisnis, schema database, arsitektur, dan UI yang berbeda dari rancangan awal di `PRD.md`, `DESIGN.md`, atau baseline SQL.

---

## 1. Ringkasan Tabel Micro-Changes

| No | Area | Kondisi Awal / Baseline | Perubahan yang Diterapkan | Alasan |
| --- | --- | --- | --- | --- |
| MC-01 | Font Offline | `IBM Plex Sans` | Self-hosted `Plus Jakarta Sans` (`public/assets/fonts`) | Keputusan eksplisit pemilik proyek |
| MC-02 | Sidebar UI | Ikon menu ukuran standar & kartu profil statis | Ikon sidebar `size-4` & kartu profil menjadi tautan langsung ke `/settings/profile` | Kerapian visual dan akses 1-klik ke Profil, Kata Sandi, serta MFA |
| MC-03 | `StatusTag` Tone | Variasi label status | Dibatasi ketat pada 5 tone: `neutral`, `teal`, `success`, `warning`, `danger` | Konsistensi tipe TypeScript dan standar warna `DESIGN.md` |
| MC-04 | Versi Framework | Draft awal sebelum Laravel 13 | Upgrade ke **Laravel 13** + **PHPUnit 12** | Keputusan teknis Tahap 0 |
| MC-05 | Struktur Modul | Referensi modular monolith umum | Custom registry ringan (`config/modules.php` + `App\Support\ModuleServiceProvider`) tanpa `nwidart/laravel-modules` | Menghindari over-engineering dan menjaga kontrol penuh |
| MC-06 | Lokasi Migrasi | Migrasi dapat tersebar per modul | Dipusatkan di `database/migrations/` (lokal) & `database/migrations/cloud/` (cloud) | Menjamin urutan foreign key deterministik pada 78 tabel |
| MC-07 | Package Manager JS | `npm` di `composer.json` starter | Menggunakan `pnpm` untuk instalasi & script frontend | Preferensi environment lokal & konsistensi `pnpm-lock.yaml` |
| MC-08 | Mode Cloud Payment | Asumsi HTTP service terpisah | Mendukung `CLOUD_PAYMENT_MODE=in_process` (default lokal 1-host) dan `http` (server cloud terpisah) | Mencegah HTTP self-deadlock pada dev/sandbox 1 server |
| MC-09 | RBAC Peran Pengguna | Tabel `user_roles` mendukung banyak peran | Ditegakkan **tepat 1 peran aktif per pengguna** di level aplikasi (`UserManagementService`) | Keputusan operasional pemilik proyek (Fase 1) |
| MC-10 | Izin Dokter (Lab) | `dokter` belum memiliki izin buat order lab | Penambahan izin `lab_orders.create` ke peran `dokter` pada `RbacSeeder` | Memungkinkan dokter membuat order lab langsung dari halaman RME |
| MC-11 | Middleware & Menu RBAC | Hanya mendukung 1 nama izin | Dukungan operator OR (`permA\|permB`) di `EnsurePermission` dan `MenuRegistry` | Satu route/menu bersama untuk lintas peran (mis. Kasir & Owner/Akuntan) |
| MC-12 | Gerbang Sesi Kasir | Shift kasir belum memblokir transaksi | Pembayaran lokal & pembuatan intent QRIS wajib memiliki sesi kasir `open`; webhook QRIS asinkron tetap direkonsiliasi aman walau shift sudah ditutup | Penguatan kontrol kas tanpa kehilangan konfirmasi pembayaran tertunda |
| MC-13 | Kebijakan MFA (`AUTH-05`) | Wajib MFA untuk peran tertentu | **Opsional per akun** melalui aktivasi mandiri di `/settings/mfa` | Memudahkan adopsi awal dan menjaga akun demo tetap dapat login langsung |
| MC-14 | Status Default Metode `QRIS` | `is_active = false`, label `"QRIS Dinamis (Fase 3)"` | Diaktifkan default (`is_active = true`), label `"QRIS Dinamis"` di `InitialClinicSeeder` | Memungkinkan UAT QRIS sandbox langsung setelah seed; tetap dapat dimatikan di Pengaturan Klinik |
| MC-15 | `sync_acknowledgements` Cloud | Skema mewajibkan `local_payment_id` `NOT NULL` | Baris `sync_acknowledgements` hanya dibuat untuk intent `paid` yang menghasilkan `Payment` lokal; status non-paid (`expired`, `cancelled`, `failed`) hanya memperbarui `sync_status = 'synced'` + audit log | Mematuhi constraint schema `sim_klinik_cloud` tanpa data palsu |
| MC-16 | Ekspor & Restore SQL Backup | `mysqldump` saja | Fallback otomatis ke pure-PHP PDO exporter saat di dalam transaksi aktif/tanpa binary, serta mengecualikan *generated columns* (`open_cashier_user_id`, `variance_quantity`) dan trigger (`--skip-triggers`) | Mencegah error MySQL `3105` saat restore dan menjaga transaksi PHPUnit `RefreshDatabase` tetap aman |
| MC-17 | Nama Kolom Integrasi RME | Draft adapter memakai `icd_code`, `diagnosis_text`, `recorded_at`, `respiratory_rate_bpm` | Disesuaikan ke nama kolom aktual: `diagnosis_code`, `diagnosis_name`, `measured_at`, `respiratory_rate` | Ditemukan & diperbaiki saat pengujian `IntegrationAndOutboxFeatureTest` |

---

## 2. Detail Penyempurnaan Schema Database (`000012`)

Seluruh perubahan kecil terhadap baseline SQL awal dikonsolidasikan dalam migrasi [2026_12_31_000012_add_foundation_schema_refinements.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/database/migrations/2026_12_31_000012_add_foundation_schema_refinements.php):

1. **Tabel `medicines`**: penambahan kolom `default_selling_price DECIMAL(18,2) DEFAULT 0` beserta CHECK constraint `>= 0` untuk otomatisasi tarif jual obat di invoice kasir.
2. **Tabel `patients`**: penambahan kolom `merged_into_patient_id`, `merged_at`, `merged_by`, status `'merged'`, dan CHECK constraint konsistensi agar merge pasien duplikat tetap teraudit tanpa menghapus rekam medis.
3. **Tabel `dispensings`**: penambahan kolom `cancelled_by`, `cancelled_at`, `cancellation_reason` untuk mendukung alur pembatalan penyerahan obat (`return_in`).
4. **Tabel `users`**: penambahan `mfa_enabled`, `mfa_secret_encrypted`, `mfa_recovery_codes_encrypted`, `mfa_confirmed_at`, serta CHECK constraint `chk_users_login_identifier` (`email IS NOT NULL OR username IS NOT NULL`).
5. **Indeks Performa**: penambahan `prescriptions_clinic_status_idx`, `patient_allergies_active_idx`, dan `medicine_batches_fefo_status_idx` untuk mempercepat antrean resep, peringatan alergi, dan pemilihan batch FEFO.

---

## 3. Penyesuaian Alur Keamanan & Operasional Lainnya

- **Self-register & hapus akun sendiri dimatikan**: rute `/register` mengembalikan `404` dan pengguna tidak dapat menghapus akunnya sendiri demi menjaga keutuhan jejak audit rekam medis.
- **Pembatasan akses Owner terhadap data klinis**: peran `owner` tidak memiliki izin `medical_records.*` sehingga tetap terpisah dari isi catatan medis pasien.
- **Nilai opsional pada unique constraint MySQL**: kolom opsional seperti `provider_transaction_id`, `idempotency_key`, dan `cloud_payment_intent_id` selalu disimpan sebagai `NULL` (bukan string kosong `''`).
- **TOTP MFA tanpa dependensi eksternal**: diimplementasikan dengan pure-PHP RFC 6238 di [TotpService.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Auth/Services/TotpService.php) agar tidak menambah ukuran vendor dan bekerja 100% offline.
- **Backup Enkripsi tanpa dependensi eksternal**: menggunakan OpenSSL `AES-256-CBC` + `HMAC-SHA256` + `gzencode` bawaan PHP di [BackupService.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Clinic/Services/BackupService.php).
