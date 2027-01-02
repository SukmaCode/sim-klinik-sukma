# Dokumentasi Fitur Baru di Luar PRD (New Features)

**Terakhir diperbarui:** 2 Januari 2027  
Dokumen ini mencatat fitur, alat bantu teknis, dan perlindungan keamanan tambahan yang ditambahkan di tengah proses pengembangan namun belum tercantum secara eksplisit pada rancangan awal `PRD.md`.

---

## 1. Midtrans QRIS Sandbox Simulator & Simulasi Webhook Lunas Satu-Klik
- **Lokasi:** [MidtransQrisGateway.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Billing/Cloud/Services/MidtransQrisGateway.php), [QrisPaymentService.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Billing/Services/QrisPaymentService.php), [InvoiceDetail.tsx](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Billing/Resources/js/Pages/InvoiceDetail.tsx).
- **Deskripsi:** Ketika `MIDTRANS_SERVER_KEY` belum diisi pada lingkungan lokal/sandbox, sistem otomatis membuat payload QRIS bergaya EMVCo secara deterministik dan menyediakan tombol **"Simulasikan Webhook Lunas (Sandbox)"**. Simulasi tetap melewati jalur asli penandatanganan & verifikasi SHA-512, penyimpanan `webhook_events`, rekonsiliasi lokal, penerbitan struk, dan ACK ke cloud.
- **Keamanan:** Otomatis disembunyikan di UI dan ditolak `HTTP 403` apabila `MIDTRANS_IS_PRODUCTION=true`.
- **Manfaat:** Memungkinkan pengujian menyeluruh alur QRIS dinamis tanpa bergantung pada akun merchant atau koneksi internet.

## 2. Mode Simulator Offline untuk Integrasi BPJS FKTP & SATUSEHAT FHIR R4
- **Lokasi:** [BpjsFktpAdapter.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Integration/Services/BpjsFktpAdapter.php), [SatusehatFhirAdapter.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Integration/Services/SatusehatFhirAdapter.php), [IntegrationsIndex.tsx](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Integration/Resources/js/Pages/IntegrationsIndex.tsx).
- **Deskripsi:** Setiap provider integrasi memiliki opsi **"Mode Simulator Offline"** yang memvalidasi konfigurasi, membentuk header HMAC-SHA256 resmi BPJS atau memvalidasi struktur `Bundle` FHIR R4 (`Encounter` + `Condition`), lalu mencatat hasil simulasi ke `integration_logs` dan mempublikasikan event outbox.
- **Manfaat:** Tim klinik dan pengembang dapat memverifikasi alur outbox dari pendaftaran kunjungan BPJS hingga pengesahan RME dokter sebelum kredensial produksi resmi dari BPJS/Kemenkes diterima.

## 3. Uji Restore SQL Terisolasi Satu-Klik & Unduh Arsip `.simkbk`
- **Lokasi:** [BackupService.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Clinic/Services/BackupService.php), [BackupController.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Clinic/Http/Controllers/BackupController.php), [VerifyBackupCommand.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Console/Commands/VerifyBackupCommand.php), [BackupsIndex.tsx](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Clinic/Resources/js/Pages/BackupsIndex.tsx).
- **Deskripsi:** Selain membuat backup terenkripsi (format `SIMKBK01` = gzip + `AES-256-CBC` + `HMAC-SHA256`), Owner/Technical Support dapat menjalankan **"Verifikasi & Uji Restore"** langsung dari UI maupun CLI (`php artisan backup:verify --restore-test`). Sistem memverifikasi checksum SHA-256, HMAC, dekripsi, dan integritas setiap berkas pasien, lalu memulihkan SQL ke skema sementara terisolasi (`sim_klinik_restore_verify`), memvalidasi tabel inti & jumlah klinik, dan selalu menghapus skema sementara tersebut setelah selesai. Arsip terenkripsi `.simkbk` juga dapat diunduh dengan pencatatan audit `backup.downloaded`.
- **Manfaat:** Membuktikan backup benar-benar dapat dipulihkan (bukan sekadar file dump yang tersimpan) tanpa mengganggu database operasional.

## 4. Toggle Metode Pembayaran Klinik dengan Kunci Pengaman Tunai
- **Lokasi:** [ClinicSettingsController.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Clinic/Http/Controllers/ClinicSettingsController.php), [SettingsIndex.tsx](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Clinic/Resources/js/Pages/SettingsIndex.tsx).
- **Deskripsi:** Kartu **"Metode Pembayaran Klinik"** pada tab Profil di Pengaturan Klinik (`PATCH /clinic/payment-methods/{paymentMethod}/toggle`) memungkinkan Owner/Admin mengaktifkan atau menonaktifkan `QRIS` dan `Transfer Bank` dengan pencatatan audit `payment_method.toggled`. Sistem secara tegas menolak penonaktifan metode **`CASH` (Tunai)**.
- **Manfaat:** Memberikan kendali operasional cepat saat gangguan gateway/internet sembari menjamin pembayaran Tunai mode offline selalu tersedia.

## 5. Isolasi Database Uji Cloud Terpisah (`sim_klinik_cloud_test`)
- **Lokasi:** [phpunit.xml](file:///d:/Client/Client%20Website/sim-klinik-sukma/phpunit.xml), [QrisCloudSyncFeatureTest.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Billing/Tests/QrisCloudSyncFeatureTest.php).
- **Deskripsi:** Penambahan database MySQL keempat khusus pengujian otomatis untuk koneksi `mysql_cloud` sehingga perintah `truncate()` pada pengujian webhook/QRIS tidak pernah menyentuh atau menghapus data pada database cloud lokal (`sim_klinik_cloud`).
- **Manfaat:** Mencegah hilangnya data pengujian/demo cloud saat menjalankan `php artisan test`.

## 6. Sanitasi Formula Injection pada Ekspor CSV Laporan
- **Lokasi:** [ReportingService.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Modules/Reporting/Services/ReportingService.php).
- **Deskripsi:** Setiap sel string yang diekspor ke CSV melalui `/reports/export` disanitasi dari karakter awalan berbahaya (`=`, `+`, `-`, `@`) agar tidak dieksekusi sebagai rumus saat dibuka di aplikasi spreadsheet.
- **Manfaat:** Perlindungan tambahan bagi Owner/Akuntan dari serangan *CSV/Excel formula injection*.

## 7. Artisan Generator `make:module`
- **Lokasi:** [MakeModuleCommand.php](file:///d:/Client/Client%20Website/sim-klinik-sukma/app/Console/Commands/MakeModuleCommand.php).
- **Deskripsi:** Perintah Artisan internal untuk membuat kerangka modul baru (ServiceProvider, folder Controllers, Services, Models, Routes, Tests, Pages) sesuai standar arsitektur modular monolith proyek.
- **Manfaat:** Menjaga konsistensi struktur saat menambah modul baru pada pengembangan lanjutan.

## 8. Paket Seeder Demo Operasional Lengkap & Referensi Akun Demo
- **Lokasi:** `database/seeders/{UserAndStaffSeeder,PharmacyInventorySeeder,PatientSeeder,OutpatientDemoSeeder}.php`, [akundemo.md](file:///d:/Client/Client%20Website/sim-klinik-sukma/database/akundemo.md).
- **Deskripsi:** Seeder data contoh idempoten untuk `Klinik Pratama Sukma` yang menyiapkan seluruh 9 peran aktif, master & stok obat beserta batch, data pasien contoh, kunjungan rawat jalan, RME, resep, dan sesi kasir (termasuk 1 sesi kasir terbuka hari ini untuk demo pembayaran langsung).
- **Manfaat:** Mempercepat UAT manual dan demonstrasi operasional lintas peran segera setelah `migrate:fresh --seed`.
