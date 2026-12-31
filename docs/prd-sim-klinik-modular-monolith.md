# Product Requirements Document (PRD)

## Sistem Informasi Manajemen Klinik (SIM Klinik)

**Versi Dokumen:** 1.0\
**Status:** Draft Final (Fase 1 MVP & Roadmap)\
**Arsitektur:** Modular Monolith (On-Premise Local Server + Cloud VPS Hybrid)\
**Tech Stack:** Laravel, Inertia.js, React, TypeScript, MySQL/PostgreSQL

---

## 1. Ringkasan Eksekutif & Tujuan Produk

**SIM Klinik** adalah sistem informasi operasional klinik berbasis web yang berjalan secara lokal (*on-premise*) untuk menjamin kecepatan akses dan keberlangsungan layanan meskipun koneksi internet sedang tidak stabil. Sistem dirancang menggunakan pendekatan **Modular Monolith** agar mudah dikembangkan secara bertahap (MVP hingga skala penuh) tanpa merombak struktur inti.

### Tujuan Utama

1. **Digitalisasi Alur Pasien *End-to-End*:** Menghubungkan pendaftaran, antrean, pemeriksaan rawat jalan (EMR), farmasi, hingga kasir dalam satu alur data terintegrasi.
2. **Keandalan Operasional Lokal:** Memastikan server klinik dapat pulih otomatis (*auto-start*) setelah listrik padam tanpa kehadiran developer, dilengkapi UPS dan *auto-backup* terenkripsi.
3. **Pembayaran QRIS Tahan Gangguan (*Hybrid*):** Memastikan notifikasi pembayaran QRIS tetap diterima melalui *Cloud VPS Webhook* saat server klinik mati listrik/offline, lalu tersinkronisasi aman ke server lokal secara idempoten.
4. **Kesiapan Regulasi & Kepatuhan:** Mendukung standar Rekam Medis Elektronik (Permenkes No. 24 Tahun 2022) serta fondasi data untuk integrasi BPJS dan SATUSEHAT.

---

## 2. Profil Pengguna & Matriks Hak Akses (RBAC)

Sistem memiliki **7 *role* aktif**

| Role | Deskripsi Peran | Akses Modul Utama | Fase Aktif |
| :--- | :--- | :--- | :--- |
| **Owner** | Pemilik/Manajer Klinik | `IAM`, `ClinicMaster`, `BillingPayment` (Approval/Rekap), `PharmacyInventory` (Approval), `FinancialReporting`, `ExecutiveDashboard` | Fase 1 |
| **Administrasi** | Petugas Front Office / Pendaftaran | `Patient`, `RegistrationQueue`, `ClinicMaster` (Read-Only Jadwal) | Fase 1 |
| **Perawat** | Tenaga Keperawatan Poli | `RegistrationQueue` (Poli), `Outpatient` (Asesmen Awal & Tindakan) | Fase 1 |
| **Dokter** | Tenaga Medis Pemeriksa | `Outpatient` (SOAP, Diagnosis, Resep, Riwayat), `Laboratory` (Order & Validasi) | Fase 1 |
| **Farmasi** | Apoteker / Tenaga Teknis Kefarmasian | `PharmacyInventory`, `RegistrationQueue` (Antrean Obat) | Fase 1 |
| **Kasir** | Petugas Pembayaran | `BillingPayment` (Tagihan, Pembayaran, Struk, Tutup Shift) | Fase 1 |
| **Lab** | Analis Laboratorium | `Laboratory` (Daftar Order, Input & Cetak Hasil) | Fase 2 *(opsional akhir Fase 1)* |

> **Aturan Privasi RME:** Akses detail catatan medis (SOAP, diagnosis, hasil lab) dibatasi ketat hanya untuk **Dokter**, **Perawat**, dan **Lab** (sesuai kewenangan). Owner dan Administrasi hanya mengakses data administratif, rekap operasional, dan keuangan.

---

## 3. Arsitektur Sistem

### 3.1. Arsitektur Perangkat Lunak (Modular Monolith) (Lengkap nya ada di folder skills/modular-monolith-laravel.md)

### 3.2. Arsitektur Infrastruktur (*Hybrid On-Premise + Cloud VPS*)

* **Server Lokal (Klinik):** Menjalankan aplikasi utama SIM Klinik (Nginx/Apache, Laravel, Inertia React *production build*, Database) melalui *Windows Service* (WinSW/NSSM).
* **Cloud VPS (2 vCPU, 4GB RAM):** Berfungsi khusus untuk:
  1. Menerima *webhook* pembayaran resmi dari *Payment Gateway* (QRIS Dinamis).
  2. Menyimpan data transaksi pembayaran minimal (tanpa data medis/pasien sensitif).
  3. Menjalankan *heartbeat monitoring* untuk mendeteksi jika server lokal *offline* dan mengirim notifikasi ke Owner.
* **Penghapusan Ngrok:** Sistem **tidak menggunakan** *tunneling* Ngrok untuk lingkungan *production* demi stabilitas dan keamanan.

---

## 4. Peta Jalan Pengembangan (Roadmap)

* **Fase 1 (MVP):** 7 Modul Domain Inti + Lapisan Infrastruktur Produksi Lokal. Fokus pada operasional harian klinik dari pasien datang hingga pulang.
* **Fase 2 (Penunjang & Hybrid):** `Laboratory`, `PaymentCloudSync` (QRIS Webhook & Sync), `AdvancedInventory` (PO, Stok Opname, Alat Medis), `DigitalArchive`, dan `FinancialReporting` (Pengeluaran, Fee Dokter, Cash Flow Owner).
* **Fase 3 (Regulasi & Skala):** `ExternalBridging` (BPJS PCare/VClaim & SATUSEHAT FHIR dengan *outbox retry queue*), `ExecutiveDashboard` lanjutan, dan `WhiteLabel` (kustomisasi tema warna & ukuran teks).

---

## 5. Kebutuhan Fungsional — Fase 1 (MVP)

### 5.1. Modul `IAM` (Identity & Access Management)

* **Autentikasi:** Login, logout, *reset password* oleh Owner, dan *auto-logout* saat sesi tidak aktif (*idle timeout*).
* **Manajemen Akun:** Tambah, edit, ubah *role*, dan nonaktifkan (*deactivate*) akun staf tanpa menghapus histori transaksi/medis.
* **Audit Trail:** Mencatat aktivitas penting (login, akses rekam medis, pembatalan tagihan, perubahan stok).

### 5.2. Modul `ClinicMaster`

* **Profil Klinik:** Pengaturan nama klinik, alamat, nomor telepon, dan logo (untuk kop struk & etiket).
* **Master Poli & Ruangan:** Pengelolaan daftar poli rawat jalan dan ruang periksa.
* **Master Dokter & Jadwal:** Data dokter, spesialisasi, dan jadwal praktik harian yang terhubung ke pendaftaran.
* **Master Tarif:** Daftar biaya pendaftaran, jasa konsultasi dokter, dan tarif tindakan medis.

### 5.3. Modul `Patient`

* **Registrasi Pasien:** Input data demografi (NIK, Nama, Tanggal Lahir, Jenis Kelamin, Alamat, No. HP) dengan validasi duplikasi.
* **Nomor Rekam Medis (No. RM):** Generasi otomatis dan unik untuk setiap pasien.
* **Informasi Klinis Dasar:** Pencatatan riwayat alergi obat/makanan dan penanda penjamin (Umum / BPJS secara pencatatan administratif).

### 5.4. Modul `RegistrationQueue`

* **Pendaftaran Kunjungan (*Visit*):** Pencarian pasien lama/baru, pemilihan poli, dokter sesuai jadwal aktif, dan metode pembayaran.
* **Antrean Tunggal Lintas Layanan:** Satu nomor antrean/kunjungan mengalir otomatis dari Pendaftaran → Poli → Farmasi → Kasir.
* **Kontrol Antrean:** Cetak tiket antrean, layar tampilan (*display screen*) + panggilan suara, serta pengaturan prioritas (lansia/darurat).

### 5.5. Modul `Outpatient` (Rawat Jalan / EMR)

* **Asesmen Awal (Perawat):** Input tanda vital (tekanan darah, suhu, nadi, tinggi/berat badan) dan keluhan utama.
* **Pemeriksaan Dokter:** Pencatatan rekam medis format **SOAP** (*Subjective, Objective, Assessment, Plan*) dan kode diagnosis **ICD-10**.
* **Tindakan & Resep Elektronik:** Pemilihan tindakan medis dari Master Tarif serta pembuatan resep elektronik (obat jadi & catatan aturan pakai) yang langsung terkirim ke Farmasi.
* **Riwayat Kunjungan:** Dokter dan perawat dapat melihat histori kunjungan, diagnosis, dan resep pasien sebelumnya.

### 5.6. Modul `PharmacyInventory`

* **Antrean Resep Masuk:** Daftar resep aktif dari poli secara *real-time* (status: Menunggu, Disiapkan, Selesai).
* **Penyiapan & Etiket:** Penyesuaian jumlah/substitusi obat (jika stok kosong dengan catatan), peringatan alergi pasien, dan cetak **E-Ticket / Etiket Obat**.
* **Stok Obat Dasar:** Master obat, pencatatan *batch* & tanggal kadaluarsa, barang masuk sederhana, dan pemotongan stok otomatis saat obat diserahkan.

### 5.7. Modul `BillingPayment`

* **Penyusunan Tagihan Otomatis:** Menggabungkan seluruh biaya kunjungan (pendaftaran, tindakan poli, obat farmasi) ke dalam `invoices` dan rincian `invoice_items`.
* **Pembayaran & Diskon:** Mendukung diskon (nominal/persen), pembulatan harga, pembayaran Tunai, Transfer, dan QRIS (verifikasi manual atau integrasi *Payment Gateway* dasar).
* **Pembatalan & Retur:** Mekanisme *void* tagihan dengan alasan tercatat dan persetujuan Owner.
* **Struk & Tutup Shift Kasir:** Cetak struk pembayaran (`payment_receipts`), rekap kas per shift kasir (tunai vs non-tunai), verifikasi setoran oleh Owner, dan *export* laporan harian ke CSV/Excel.

---

## 6. Spesifikasi Khusus Fase 2: Pembayaran QRIS Hybrid (`PaymentCloudSync`)

1. **Alur Transaksi:** Pasien scan QRIS Dinamis (berbasis Order ID unik) → *Payment Gateway* → *Cloud VPS Webhook* (validasi *signature*, status, nominal, dan *merchant ID*) → Simpan di Database Cloud → Sinkronisasi ke Server Lokal → Cetak Struk.
2. **Mekanisme Sinkronisasi:**
   * **Otomatis:** Laravel Scheduler (`php artisan payment:sync`) berjalan setiap 1 menit dengan `withoutOverlapping()`.
   * **On-Demand (Kasir):** Tombol **"Cek Status Pembayaran"** di halaman kasir untuk menarik status pembayaran secara instan tanpa menunggu jadwal 1 menit.
3. **Idempotensi:** Menggunakan `transaction_id` unik di tabel `payments` agar notifikasi berulang tidak pernah menggandakan pencatatan pembayaran.

---

## 7. Kebutuhan Non-Fungsional (NFR)

### 7.1. Infrastruktur & Pemulihan Bencana (*Disaster Recovery*)

* **Server Production:** Menggunakan Nginx/Apache, `APP_ENV=production`, `APP_DEBUG=false`, dan aset hasil `npm run build` (dilarang menggunakan `php artisan serve` atau `npm run dev`).
* **Auto-Start Server:** BIOS diatur ke *Restore on AC Power Loss = Power On*. Database, web server, scheduler, dan queue dijalankan sebagai *Windows Service* dengan *startup Automatic* dan *recovery restart*.
* **Skrip Operasional:** Tersedia skrip `start.bat`, `stop.bat`, `restart.bat`, `status.bat`, `backup.bat`, dan `update.bat` yang terhubung ke *Windows Service*.
* **UPS & Jaringan:** Server lokal dan perangkat jaringan inti (*router/switch*) terhubung ke UPS dengan dukungan *graceful shutdown*.

### 7.2. Backup & Keamanan Data

* **Auto-Backup Terpisah:** Backup harian otomatis untuk **Database** dan **File Storage** (struk/berkas) dalam bentuk terenkripsi, disimpan ke media/lokasi terpisah dengan kebijakan rotasi (*retention*) dan uji *restore* berkala.
* **Akses Remote Aman:** Akses pemeliharaan developer hanya melalui **Tailscale** atau **RustDesk** dengan izin terbatas; port database tidak boleh dibuka ke internet publik.
* **Monitoring Offline:** *Heartbeat check* dari Cloud VPS mengirim notifikasi otomatis ke Owner jika server lokal tidak merespons dalam batas waktu tertentu.

### 7.3. Performa & Kegunaan

* Waktu muat halaman utama di jaringan lokal (LAN) maksimal **< 1,5 detik**.
* Antarmuka responsif dan ramah penggunaan keyboard/shortcut untuk mempercepat kerja Administrasi, Farmasi, dan Kasir.

---

## 8. Kriteria Penerimaan Fase 1 (Acceptance Criteria)

Fase 1 (MVP) dinyatakan siap *go-live* apabila seluruh skenario berikut lulus pengujian:

1. **Alur End-to-End:** Pasien baru berhasil didaftarkan, masuk antrean poli, diperiksa perawat & dokter (SOAP + resep), obat disiapkan & stok terpotong otomatis di farmasi, hingga tagihan dibayar lunas dan struk tercetak di kasir.
2. **Keamanan Role:** Akun Administrasi/Owner tidak dapat mengubah catatan medis Dokter; akun Kasir tidak dapat mengubah stok obat secara langsung.
3. **Simulasi Mati Listrik:** Listrik server diputus, UPS melakukan *shutdown* aman; saat listrik menyala kembali, PC menyala otomatis dan seluruh layanan web + database aktif kembali dalam < 3 menit tanpa intervensi manual.
4. **Akurasi Keuangan:** Total nilai pada rekap tutup shift kasir cocok 100% dengan akumulasi `payments` dan `invoice_items` harian.