# PRODUCT REQUIREMENTS DOCUMENT (PRD)
# Sistem Informasi Manajemen Klinik (SIM Klinik)

**Versi:** 0.1  
**Tanggal:** 31 Desember 2026  
**Status:** Draft untuk review dan konfirmasi pihak klinik  
**Basis penyusunan:** Dokumen `SIM KLINIK.docx`, `Rangkuman_SIM_Klinik.docx`, serta hasil analisis dan rekomendasi pada percakapan ini.  
**Platform yang direncanakan:** Laravel + Inertia.js + React + TypeScript; operasional utama pada server lokal klinik dengan layanan cloud terbatas untuk integrasi pembayaran dan kebutuhan eksternal.

> **Catatan penting:** PRD ini adalah rancangan awal, bukan keputusan final klinik. Bagian yang belum didukung oleh keputusan operasional ditandai **[PERLU KONFIRMASI]**. Fitur rawat inap, cakupan integrasi BPJS, rincian integrasi SATUSEHAT, penyedia payment gateway, target RPO/RTO, dan beberapa aturan pelayanan belum boleh dianggap sebagai komitmen implementasi sebelum disetujui pemilik klinik dan penanggung jawab terkait.

---

## 1. Ringkasan Produk

SIM Klinik adalah aplikasi untuk mendukung operasional klinik yang meliputi pengelolaan pasien, pendaftaran, antrean, pemeriksaan, rekam medis, laboratorium, farmasi, persediaan, tagihan, pembayaran, dokumen, laporan, serta pengelolaan sistem.

Sistem direncanakan menggunakan pendekatan **local-first**: fungsi operasional inti berjalan pada server lokal klinik agar tetap dapat digunakan melalui jaringan lokal ketika koneksi internet terputus. Cloud digunakan secara terbatas untuk menerima webhook pembayaran, menyimpan metadata transaksi yang diperlukan, dan menyediakan mekanisme sinkronisasi ketika server lokal kembali tersedia.

Tujuan utamanya adalah:

1. Menghubungkan proses pelayanan pasien dari pendaftaran sampai kunjungan diselesaikan.
2. Menyediakan data pasien dan rekam medis yang terstruktur, terlindungi, dan dapat ditelusuri.
3. Menghubungkan resep, farmasi, dan inventory agar pergerakan obat tercatat konsisten.
4. Mengelola invoice, pembayaran, struk, dan rekonsiliasi secara akurat.
5. Mempertahankan operasional lokal ketika internet terputus.
6. Menyimpan notifikasi pembayaran pada cloud saat server lokal tidak tersedia, lalu menyinkronkannya setelah server pulih.
7. Menyediakan mekanisme backup, pemulihan, audit, dan monitoring.

## 2. Latar Belakang dan Masalah

Rancangan awal telah mencantumkan modul dashboard, akun, pendaftaran pasien, rawat jalan, laboratorium, antrean, farmasi, berkas digital, inventory, jadwal dokter, payment, manajemen server, integrasi API, konfigurasi website, dan backup.

Rangkuman teknis juga mengusulkan arsitektur server lokal dan cloud untuk menangani webhook pembayaran QRIS ketika server klinik mati. Namun, beberapa keputusan penting belum ditentukan, terutama:

- Alur proses pasien dan hubungan antar-modul.
- Hak akses setiap role dan batas akses rekam medis.
- Struktur data dan identitas transaksi antara server lokal dan cloud.
- Proses penanganan transaksi gagal, duplikat, refund, dan rekonsiliasi.
- Pengelolaan stok obat berdasarkan batch dan tanggal kedaluwarsa.
- Skenario internet putus, listrik mati, server lokal mati, atau cloud tidak tersedia.
- Target backup, pemulihan, dan ketersediaan sistem.
- Cakupan nyata integrasi BPJS dan SATUSEHAT.

PRD ini menyatukan ruang lingkup dan rekomendasi agar dapat ditinjau oleh pemilik klinik, calon pengguna, dan tim pengembang sebelum implementasi.

## 3. Tujuan Produk dan Indikator Keberhasilan

### 3.1 Tujuan

- Mengurangi pencatatan berulang dan proses manual yang dapat dihindari.
- Menjaga keterhubungan data pasien, kunjungan, tindakan, resep, laboratorium, tagihan, dan pembayaran.
- Menurunkan risiko kesalahan stok dan pembayaran.
- Mempermudah pemantauan aktivitas klinik melalui dashboard dan laporan.
- Memastikan data penting memiliki jejak audit dan prosedur pemulihan.

### 3.2 Indikator keberhasilan yang diusulkan

Target angka berikut belum ditetapkan. Nilainya perlu disepakati setelah mengetahui skala klinik, jumlah pengguna, jam operasional, dan volume transaksi.

| Indikator | Cara mengukur | Target |
|---|---|---|
| Keberhasilan pendaftaran | Pendaftaran berhasil / total percobaan | [PERLU KONFIRMASI] |
| Ketepatan data pembayaran | Transaksi yang cocok dengan invoice / total transaksi | [PERLU KONFIRMASI] |
| Duplikasi pembayaran | Jumlah pembayaran ganda akibat pemrosesan sistem | 0 kasus yang tidak terselesaikan |
| Akurasi stok | Kesesuaian stok sistem dengan hasil stok opname | [PERLU KONFIRMASI] |
| Keberhasilan sinkronisasi | Transaksi cloud yang berhasil masuk ke lokal | [PERLU KONFIRMASI] |
| Pemulihan backup | Keberhasilan uji restore | 100% untuk prosedur yang diuji |
| Audit aktivitas penting | Aktivitas sensitif yang memiliki jejak audit | 100% |
| Ketersediaan lokal | Ketersediaan aplikasi selama jam operasional | [PERLU KONFIRMASI] |

## 4. Pengguna, Aktor, dan Role

Daftar role awal yang teridentifikasi:

| Role | Tanggung jawab utama | Batas akses yang disarankan |
|---|---|---|
| Owner | Mengelola konfigurasi klinik, akun, pemantauan, dan laporan | Tidak otomatis boleh mengubah catatan klinis yang dibuat tenaga kesehatan |
| Administrasi | Mengelola pendaftaran, data administrasi pasien, dan antrean awal | Tidak boleh mengubah diagnosis atau catatan medis dokter |
| Dokter | Pemeriksaan, diagnosis, tindakan, resep, dan tindak lanjut | Akses rekam medis sesuai hubungan pelayanan dan kewenangan |
| Perawat | Assessment awal, tanda vital, dan tindakan keperawatan sesuai kewenangan | Tidak boleh mengesahkan diagnosis atau catatan dokter tanpa kewenangan |
| Laboratorium | Menerima order, mencatat sampel, hasil, dan validasi sesuai penugasan | Akses data pasien minimum yang diperlukan untuk pemeriksaan |
| Farmasi | Memproses resep dan penyerahan obat | Akses resep dan data relevan, bukan seluruh rekam medis tanpa alasan |
| Kasir | Mengelola invoice, pembayaran, struk, dan sesi kasir | Tidak boleh mengubah rekam medis atau menghapus transaksi yang telah dibayar |
| Akuntan | Melihat dan mengolah laporan/pencatatan keuangan sesuai ruang lingkup | Tidak otomatis berwenang menerima pembayaran atau mengubah hasil klinis |
| Technical Support / Developer | Pemeliharaan aplikasi, server, dan integrasi | Akses terbatas, sementara, disetujui, dan diaudit; bukan role klinis |
| Sistem / Service Account | Integrasi, scheduler, queue, dan sinkronisasi | Tidak digunakan untuk login manusia; izin minimum dan secret terkelola |

### 4.1 Kebijakan otorisasi

1. Gunakan **Role-Based Access Control (RBAC)** dengan permission terperinci.
2. Satu pengguna dapat memiliki lebih dari satu role hanya jika disetujui klinik dan tercatat.
3. Backend harus memvalidasi permission; menyembunyikan tombol di frontend bukan kontrol keamanan yang memadai.
4. Akses rekam medis dibatasi sesuai kebutuhan pelayanan dan kewenangan.
5. Aksi sensitif seperti refund, pembatalan transaksi, koreksi catatan yang telah disahkan, penyesuaian stok, serta perubahan role memerlukan permission khusus.
6. Aksi penting dicatat dalam audit log.
7. Akun pegawai yang keluar harus dapat dinonaktifkan tanpa menghapus jejak aktivitas lamanya.
8. Akses bantuan teknis ke data produksi harus melalui persetujuan, durasi terbatas, dan audit.

### 4.2 Contoh permission

```text
patients.view
patients.create
patients.update
patients.merge
appointments.manage
queues.call
medical_records.view
medical_records.create
medical_records.sign
medical_records.amend
lab_orders.view
lab_results.enter
lab_results.validate
prescriptions.create
prescriptions.dispense
inventory.view
inventory.receive
inventory.adjust
inventory.stock_opname
invoices.create
payments.create
payments.void
payments.refund
reports.financial.view
users.manage
system.settings.manage
```

Daftar final dan pemetaan role ke permission harus disetujui klinik.

## 5. Ruang Lingkup Produk

### 5.1 Termasuk dalam ruang lingkup

- Autentikasi dan manajemen akun.
- Role, permission, dan audit aktivitas.
- Master data klinik, layanan, dokter, jadwal, obat, satuan, dan pemeriksaan.
- Registrasi dan data pasien.
- Appointment atau pendaftaran kunjungan langsung (walk-in).
- Antrean per jenis pelayanan.
- Assessment dan rekam medis rawat jalan.
- Diagnosis, tindakan, resep, dan tindak lanjut.
- Order dan hasil laboratorium.
- Pengelolaan resep dan penyerahan obat.
- Inventory berbasis batch, kedaluwarsa, dan mutasi stok.
- Invoice, pembayaran, struk, sesi kasir, dan laporan dasar.
- Arsip dokumen digital.
- Dashboard sesuai role dan laporan operasional.
- Server lokal, queue, scheduler, backup, monitoring, serta prosedur pemulihan.
- Cloud payment service untuk webhook dan sinkronisasi metadata pembayaran.
- Integrasi eksternal sesuai akses, persetujuan, dan cakupan yang dikonfirmasi.

### 5.2 Belum menjadi komitmen / di luar ruang lingkup awal

- Rawat inap dan manajemen kamar penuh: **[PERLU KONFIRMASI]** apakah klinik menyediakan layanan tersebut.
- Integrasi seluruh layanan BPJS: cakupan endpoint dan izin belum ditentukan.
- Semua resource SATUSEHAT: mapping dan kebutuhan integrasi perlu dianalisis.
- Sistem akuntansi/ledger penuh: perlu keputusan apakah laporan kas dan pendapatan sudah cukup atau dibutuhkan pembukuan lengkap.
- Aplikasi mobile pasien khusus: belum ditentukan.
- Integrasi perangkat laboratorium secara otomatis: belum ditentukan.
- Pendaftaran dan pelayanan baru sepenuhnya melalui cloud ketika server lokal mati: memerlukan desain tambahan dan bukan kemampuan otomatis dari rancangan saat ini.

## 6. Alur Operasional Utama

### 6.1 Alur kunjungan rawat jalan

1. Administrasi mencari pasien berdasarkan identitas yang disepakati klinik.
2. Jika pasien belum terdaftar, administrasi membuat data pasien baru.
3. Administrasi membuat kunjungan, memilih jenis layanan/dokter, dan menentukan metode atau penjamin pembayaran sesuai kebijakan klinik.
4. Sistem menerbitkan nomor antrean yang sesuai tujuan pelayanan.
5. Perawat melakukan assessment awal dan mencatat tanda vital sesuai kewenangan.
6. Dokter melakukan pemeriksaan, mencatat anamnesis, pemeriksaan, diagnosis, tindakan, dan rencana tindak lanjut.
7. Jika dibutuhkan, dokter membuat order laboratorium atau resep.
8. Laboratorium memproses order dan memvalidasi hasil; hasil dapat ditinjau oleh tenaga kesehatan yang berwenang.
9. Farmasi memproses resep dan mencatat obat yang benar-benar diserahkan.
10. Sistem menyusun invoice dari layanan, tindakan, pemeriksaan, dan obat yang dapat ditagihkan.
11. Kasir memproses pembayaran sesuai metode yang tersedia.
12. Sistem menerbitkan bukti pembayaran/struk dan memperbarui status tagihan.
13. Kunjungan ditutup setelah persyaratan klinis dan administratif yang ditetapkan klinik terpenuhi.

**Catatan:** pasien tidak harus melewati laboratorium, farmasi, atau setiap tahap. Alur harus mendukung kunjungan yang tidak membutuhkan layanan tersebut. Urutan pembayaran terhadap pemeriksaan/penyerahan obat harus ditetapkan dalam SOP klinik, bukan dipaksakan satu pola untuk semua kondisi.

### 6.2 Alur pembayaran QRIS melalui cloud

1. Server lokal membuat invoice dengan ID unik dan rincian nominal.
2. Sebelum QRIS ditampilkan, server lokal mendaftarkan payment intent ke cloud.
3. Cloud membuat/mendaftarkan transaksi ke penyedia pembayaran yang telah dipilih.
4. QRIS atau instruksi pembayaran ditampilkan kepada kasir/pasien.
5. Pasien menyelesaikan pembayaran.
6. Penyedia pembayaran mengirim webhook ke cloud.
7. Cloud memverifikasi signature atau status transaksi melalui mekanisme resmi penyedia, memeriksa merchant, order ID, nominal, status, dan mata uang bila relevan.
8. Cloud menyimpan event secara tahan lama dan menerapkan idempotency.
9. Server lokal mengambil transaksi yang belum tersinkronisasi ketika koneksi tersedia.
10. Server lokal mencatat pembayaran dan memperbarui invoice secara atomik.
11. Setelah commit berhasil, server lokal mengirim acknowledgment ke cloud.
12. Struk lokal dibuat dan dapat dicetak. Jika server/printer mati, pencetakan fisik dilakukan setelah layanan pulih; bukti digital hanya disediakan apabila didukung dan disetujui.

**Batasan penting:** jika server lokal mati sebelum invoice dan payment intent terdaftar di cloud, cloud tidak mengetahui tagihan tersebut secara otomatis. Pendaftaran darurat ketika server lokal mati membutuhkan prosedur atau modul cadangan tersendiri.

### 6.3 Alur laboratorium

`Order dokter → order diterima lab → sampel diambil/diterima → pemeriksaan → hasil dicatat → hasil divalidasi → hasil tersedia untuk pihak berwenang`.

Sistem harus mendukung pembatalan order, sampel bermasalah, hasil yang perlu dikoreksi, dan pencatatan siapa yang memasukkan serta memvalidasi hasil.

### 6.4 Alur farmasi

`Resep dokter → antrean farmasi → verifikasi ketersediaan → persiapan obat → konfirmasi penyerahan → mutasi stok → resep selesai/sebagian`.

Stok tidak boleh dianggap keluar hanya karena resep dibuat. Pengurangan stok direkomendasikan terjadi saat obat benar-benar diserahkan. Reservasi stok dapat ditambahkan jika SOP klinik membutuhkannya.

### 6.5 Skenario pembatalan dan pengecualian

Sistem perlu menangani setidaknya:

- Pasien membatalkan kunjungan.
- Pasien tidak hadir.
- Pasien membutuhkan pemeriksaan tambahan.
- Order laboratorium dibatalkan atau sampel ditolak.
- Hasil lab membutuhkan koreksi.
- Obat tidak tersedia atau resep dipenuhi sebagian.
- Invoice perlu dikoreksi sebelum dibayar.
- Pembayaran gagal, kedaluwarsa, tertunda, atau duplikat.
- Refund atau pembatalan transaksi.
- Gangguan internet, listrik, server lokal, cloud, dan printer.

## 7. Kebutuhan Fungsional

Prioritas:
- **P0:** wajib untuk operasional MVP atau fondasi keselamatan/integritas data.
- **P1:** penting, dapat dirilis setelah alur inti stabil.
- **P2:** pengembangan lanjutan atau bergantung keputusan bisnis.

### 7.1 Autentikasi, akun, dan konfigurasi

| ID | Kebutuhan | Prioritas |
|---|---|---|
| AUTH-01 | Pengguna dapat login dan logout dengan mekanisme sesi yang aman. | P0 |
| AUTH-02 | Owner/admin berwenang dapat membuat, mengubah, menonaktifkan, dan mengelola akun. | P0 |
| AUTH-03 | Sistem menerapkan role dan permission di backend. | P0 |
| AUTH-04 | Sistem mencatat perubahan role, permission, dan status akun. | P0 |
| AUTH-05 | Akun penting mendukung MFA sesuai kebijakan klinik. | P1 |
| CONF-01 | Owner dapat mengatur nama, logo, warna, dan identitas tampilan klinik. | P2 |
| CONF-02 | Perubahan konfigurasi sistem dicatat dan dibatasi permission. | P0 |

### 7.2 Data pasien dan pendaftaran

| ID | Kebutuhan | Prioritas |
|---|---|---|
| PAT-01 | Administrasi dapat membuat dan memperbarui data administratif pasien. | P0 |
| PAT-02 | Sistem menyediakan pencarian pasien berdasarkan identifier yang ditetapkan klinik. | P0 |
| PAT-03 | Sistem memberi peringatan potensi pasien duplikat sebelum membuat data baru. | P0 |
| PAT-04 | Sistem menyimpan riwayat kunjungan tanpa menimpa identitas pasien. | P0 |
| PAT-05 | Sistem menyimpan kontak dan kontak darurat jika diwajibkan klinik. | P1 |
| REG-01 | Administrasi dapat membuat kunjungan baru dan memilih jenis layanan. | P0 |
| REG-02 | Sistem mendukung pendaftaran terjadwal dan walk-in jika disetujui. | P1 |
| REG-03 | Sistem menerbitkan nomor antrean untuk tujuan pelayanan. | P0 |
| REG-04 | Sistem menyimpan metode pembayaran/penjamin untuk kunjungan. | P0 |

### 7.3 Antrean

| ID | Kebutuhan | Prioritas |
|---|---|---|
| QUE-01 | Sistem menyediakan antrean terpisah menurut jenis pelayanan. | P0 |
| QUE-02 | Petugas berwenang dapat memanggil, memanggil ulang, melewati, dan menyelesaikan antrean. | P0 |
| QUE-03 | Perubahan antrean dan prioritas dicatat. | P0 |
| QUE-04 | Display antrean menampilkan informasi yang tidak membuka data pribadi berlebihan. | P1 |
| QUE-05 | Sistem dapat mengeluarkan suara pemanggilan jika perangkat mendukung. | P2 |
| QUE-06 | Aturan prioritas ditentukan berdasarkan SOP klinik. | P0 |

Status antrean yang diusulkan: `waiting`, `called`, `serving`, `completed`, `skipped`, `cancelled`.

### 7.4 Rawat jalan dan RME

| ID | Kebutuhan | Prioritas |
|---|---|---|
| RME-01 | Perawat dapat mencatat assessment awal dan tanda vital sesuai kewenangan. | P0 |
| RME-02 | Dokter dapat mencatat anamnesis, pemeriksaan, diagnosis, tindakan, dan rencana. | P0 |
| RME-03 | Sistem menyimpan alergi dan informasi klinis penting yang diperlukan. | P0 |
| RME-04 | Dokter dapat membuat resep dan order penunjang dari kunjungan. | P0 |
| RME-05 | Catatan yang telah disahkan tidak dapat diubah diam-diam; koreksi harus melalui amendemen/versi. | P0 |
| RME-06 | Sistem mencatat pembuat, pengesah, waktu, dan riwayat perubahan catatan. | P0 |
| RME-07 | Akses melihat rekam medis dapat diaudit. | P0 |
| RME-08 | Sistem mendukung surat keterangan, rujukan, dan dokumen klinis lain sesuai kebutuhan klinik. | P1 |
| RME-09 | Status kunjungan dapat dilacak secara terpisah dari status invoice. | P0 |

### 7.5 Laboratorium

| ID | Kebutuhan | Prioritas |
|---|---|---|
| LAB-01 | Dokter dapat membuat order pemeriksaan laboratorium. | P1 |
| LAB-02 | Petugas lab dapat melihat dan menerima order sesuai kewenangan. | P1 |
| LAB-03 | Petugas dapat mencatat jenis sampel dan status sampel. | P1 |
| LAB-04 | Petugas dapat memasukkan hasil, satuan, dan rentang rujukan sesuai master. | P1 |
| LAB-05 | Hasil harus divalidasi oleh petugas yang berwenang sebelum dinyatakan final. | P1 |
| LAB-06 | Koreksi hasil menyimpan nilai sebelumnya, nilai baru, alasan, pelaku, dan waktu. | P1 |
| LAB-07 | Hasil dapat dicetak atau dilihat oleh tenaga kesehatan yang berwenang. | P1 |

Status lab yang diusulkan: `ordered`, `sample_collected`, `processing`, `validated`, `cancelled`, `rejected`.

### 7.6 Farmasi dan inventory

| ID | Kebutuhan | Prioritas |
|---|---|---|
| INV-01 | Sistem memiliki master obat/barang dan satuan. | P0 |
| INV-02 | Stok obat dapat dipisahkan berdasarkan batch/lot dan tanggal kedaluwarsa. | P0 |
| INV-03 | Sistem mencatat penerimaan barang dan sumber supplier. | P1 |
| INV-04 | Setiap stok masuk/keluar/penyesuaian dicatat sebagai stock movement. | P0 |
| INV-05 | Sistem mendukung stok opname dengan alasan dan approval sesuai kebijakan. | P1 |
| INV-06 | Sistem memberi peringatan stok minimum dan kedaluwarsa. | P1 |
| INV-07 | Sistem mendukung barang rusak, kedaluwarsa, retur, dan pemusnahan. | P1 |
| INV-08 | Pengeluaran obat menggunakan prinsip FEFO jika sesuai dan stok layak digunakan. | P0 |
| INV-09 | Perubahan stok menggunakan transaksi database dan penguncian yang sesuai untuk mencegah race condition. | P0 |
| PHARM-01 | Farmasi dapat melihat antrean resep. | P0 |
| PHARM-02 | Farmasi dapat mengonfirmasi obat dan jumlah yang benar-benar diserahkan. | P0 |
| PHARM-03 | Sistem mendukung pemenuhan resep sebagian dan pencatatan obat yang tidak tersedia. | P1 |
| PHARM-04 | Stok berkurang sesuai jumlah yang diserahkan dan batch yang digunakan. | P0 |
| PHARM-05 | Pembatalan atau koreksi penyerahan obat tercatat dan tidak menghapus riwayat. | P1 |

### 7.7 Invoice, kasir, dan pembayaran

| ID | Kebutuhan | Prioritas |
|---|---|---|
| BILL-01 | Sistem membuat invoice dari komponen layanan yang dapat ditagihkan. | P0 |
| BILL-02 | Invoice menyimpan snapshot deskripsi, kuantitas, harga, diskon, dan total saat diterbitkan. | P0 |
| BILL-03 | Sistem mendukung pembayaran penuh dan sebagian jika disetujui klinik. | P1 |
| BILL-04 | Sistem mendukung cash, transfer, dan QRIS sesuai ketersediaan serta kebijakan. | P0 |
| BILL-05 | Sistem memiliki sesi kasir dan pencatatan kas masuk/keluar. | P1 |
| BILL-06 | Sistem mendukung penutupan kasir dan rekonsiliasi dengan uang fisik/settlement. | P1 |
| BILL-07 | Pembatalan invoice dan refund memiliki permission dan audit khusus. | P0 |
| BILL-08 | Transaksi yang telah dibayar tidak dihapus; koreksi dilakukan melalui void/refund/reversal yang tercatat. | P0 |
| BILL-09 | Sistem menerbitkan nomor struk unik dan mendukung cetak ulang tanpa membuat pembayaran baru. | P0 |
| BILL-10 | Sistem menyajikan laporan pendapatan dan pembayaran berdasarkan periode serta metode. | P1 |
| BILL-11 | Diskon dan pembulatan mengikuti aturan yang disetujui klinik. | P1 |
| PAY-01 | Payment intent memiliki ID unik dan terhubung dengan invoice lokal. | P0 untuk QRIS cloud |
| PAY-02 | Webhook diverifikasi sebelum status pembayaran diterima. | P0 untuk QRIS cloud |
| PAY-03 | Pemrosesan webhook idempoten dan tahan terhadap event duplikat. | P0 untuk QRIS cloud |
| PAY-04 | Sistem melakukan rekonsiliasi/pemeriksaan status bila webhook terlambat atau tidak diterima. | P0 untuk QRIS cloud |
| PAY-05 | Pembayaran cloud yang belum tersinkronisasi dapat diambil ulang oleh lokal. | P0 untuk QRIS cloud |

### 7.8 Dokumen digital

| ID | Kebutuhan | Prioritas |
|---|---|---|
| DOC-01 | Dokumen terhubung dengan pasien dan/atau kunjungan. | P1 |
| DOC-02 | Sistem mendukung klasifikasi dokumen. | P1 |
| DOC-03 | File disimpan privat dan hanya dapat diakses melalui otorisasi. | P0 |
| DOC-04 | Sistem memvalidasi ukuran, tipe, dan konten file sesuai kebijakan keamanan. | P0 |
| DOC-05 | Akses, unggah, dan penghapusan dokumen dapat diaudit. | P1 |

### 7.9 Dashboard dan laporan

| ID | Kebutuhan | Prioritas |
|---|---|---|
| DASH-01 | Dashboard menampilkan informasi sesuai role dan permission. | P1 |
| DASH-02 | Owner dapat melihat ringkasan kunjungan dan pendapatan. | P1 |
| DASH-03 | Administrasi dapat melihat antrean dan aktivitas pendaftaran. | P1 |
| DASH-04 | Dokter dapat melihat jadwal dan pasien yang menunggu. | P1 |
| DASH-05 | Farmasi dapat melihat antrean resep dan peringatan stok. | P1 |
| DASH-06 | Lab dapat melihat order dan hasil yang menunggu validasi. | P1 |
| DASH-07 | Laporan memiliki filter periode dan definisi metrik yang konsisten. | P1 |
| DASH-08 | Ekspor laporan dibatasi berdasarkan permission. | P2 |

### 7.10 Sistem, monitoring, dan backup

| ID | Kebutuhan | Prioritas |
|---|---|---|
| OPS-01 | Aplikasi lokal berjalan menggunakan konfigurasi production. | P0 |
| OPS-02 | Database, web server, queue, dan scheduler dikelola sebagai service yang dapat dipulihkan. | P0 |
| OPS-03 | Sistem menyediakan health check untuk aplikasi, database, queue, scheduler, storage, dan cloud. | P0 |
| OPS-04 | Sistem mengirim notifikasi kepada pihak yang ditentukan ketika layanan kritis gagal. | P1 |
| OPS-05 | Backup database dan file dilakukan secara terjadwal serta terenkripsi. | P0 |
| OPS-06 | Backup disimpan pada lokasi terpisah. | P0 |
| OPS-07 | Prosedur restore diuji dan didokumentasikan. | P0 |
| OPS-08 | Akses remote dibatasi, diautentikasi, dan dicatat. | P0 |
| OPS-09 | Update aplikasi memiliki prosedur backup, migrasi, verifikasi, dan rollback. | P1 |

## 8. Aturan Bisnis Utama

### 8.1 Pasien dan kunjungan

- Satu pasien dapat memiliki banyak kunjungan.
- Satu kunjungan memiliki status pelayanan yang terpisah dari status invoice.
- Identitas unik pasien harus ditetapkan klinik; sistem tetap perlu mendukung deteksi kemungkinan duplikasi.
- Penggabungan data pasien duplikat, bila diperlukan, harus dibatasi permission dan dicatat.
- Data klinis tidak boleh dihapus atau ditimpa tanpa jejak audit.

### 8.2 Rekam medis

- Catatan medis memiliki pembuat dan waktu pencatatan.
- Pengesahan/sign-off harus dilakukan oleh role yang berwenang.
- Catatan yang telah disahkan dikoreksi melalui amendemen, bukan overwrite diam-diam.
- Riwayat akses dan perubahan data klinis harus dapat ditelusuri.
- Detail SOP, format, retensi, dan akses pasien harus disesuaikan dengan ketentuan yang berlaku dan kebijakan klinik.

### 8.3 Invoice dan pembayaran

- Invoice memiliki nomor dan ID unik.
- Nilai tagihan yang dikirim ke payment gateway harus cocok dengan nilai invoice yang terdaftar.
- Perubahan nilai invoice setelah payment intent dibuat harus mengikuti prosedur pembatalan/penutupan intent dan pembuatan intent baru; jangan mengubah nominal secara diam-diam.
- Status pembayaran hanya berubah menjadi berhasil setelah ada konfirmasi yang tervalidasi dari penyedia pembayaran atau verifikasi manual yang sah untuk metode non-gateway.
- Screenshot bukti transfer dari pasien bukan satu-satunya bukti pembayaran QRIS yang terintegrasi.
- Event pembayaran duplikat tidak boleh menghasilkan pembayaran ganda.
- Refund dan void harus merujuk ke transaksi asal.
- Cetak ulang struk tidak membuat transaksi baru.

### 8.4 Inventory

- Saldo stok harus dapat dijelaskan dari histori stock movement.
- Stok tidak boleh negatif kecuali ada kebijakan khusus yang disetujui dan dikendalikan; rekomendasi default adalah menolak stok negatif.
- Obat dilacak berdasarkan batch dan tanggal kedaluwarsa.
- Pengeluaran obat memprioritaskan FEFO, selama obat masih layak digunakan.
- Penyesuaian stok membutuhkan alasan dan audit; untuk penyesuaian tertentu perlu approval kedua.

### 8.5 Laboratorium dan farmasi

- Hasil lab belum final sampai divalidasi oleh petugas berwenang.
- Koreksi hasil harus menyimpan versi sebelumnya dan alasan.
- Resep tidak otomatis mengurangi stok sebelum obat diserahkan.
- Penyerahan sebagian harus mencatat jumlah yang diserahkan dan sisa yang belum terpenuhi.

## 9. Status dan Siklus Hidup Data

Status berikut adalah usulan awal dan harus disepakati dengan pengguna klinik.

### 9.1 Kunjungan

`draft → registered → waiting → in_service → follow_up_required / ready_to_close → completed`

Status pengecualian: `cancelled`, `no_show`, `referred`.

Status dapat berkembang sesuai alur nyata klinik. Jangan memaksa status kunjungan mengikuti status pembayaran.

### 9.2 Invoice

`draft → open → partially_paid → paid`

Status pengecualian: `void`, `cancelled`, `overdue` jika konsep jatuh tempo digunakan.

### 9.3 Pembayaran

Status yang dapat digunakan: `pending`, `paid`, `failed`, `expired`, `cancelled`, `partially_refunded`, `refunded`, `needs_review`.

Status provider dan status sinkronisasi lokal perlu disimpan terpisah.

### 9.4 Sinkronisasi pembayaran

`pending → processing → synced`

Status pengecualian: `failed`, `needs_review`.

### 9.5 Resep

Status yang diusulkan: `created`, `queued`, `processing`, `partially_dispensed`, `dispensed`, `cancelled`.

### 9.6 Order laboratorium

`ordered → sample_collected → processing → validated`

Status pengecualian: `cancelled`, `rejected`, `needs_recollection`.

## 10. Kebutuhan Data dan Rancangan Entitas Tingkat Tinggi

Daftar berikut merupakan kandidat entitas untuk ERD, bukan skema final migration.

| Domain | Entitas/tabel kandidat |
|---|---|
| User Management | users, roles, permissions, role_user/model_has_roles, permission_role/model_has_permissions |
| Patient | patients, patient_contacts, patient_identifiers |
| Schedule | doctors, doctor_schedules, schedule_exceptions, appointments |
| Visit | visits, visit_services, queue_entries, queue_calls |
| RME | medical_records, vital_signs, diagnoses, clinical_actions, medical_record_amendments, allergies |
| Laboratory | lab_tests, lab_orders, lab_order_items, lab_samples, lab_results, lab_result_versions |
| Pharmacy | medicines, medicine_units, prescriptions, prescription_items, dispensings, dispensing_items |
| Inventory | suppliers, purchase_orders, goods_receipts, medicine_batches, stock_movements, stock_opnames, stock_opname_items |
| Billing | invoices, invoice_items, payments, payment_methods, refunds, cashier_shifts, cash_transactions, receipts |
| Documents | patient_documents, document_access_logs |
| Audit | activity_logs, access_logs, medical_record_audits |
| Integration | integration_configs, integration_logs, webhook_events, payment_intents, payment_sync_logs, outbox_events |
| System | system_settings, backup_logs, health_check_logs |

### 10.1 Prinsip desain data

- Gunakan primary key yang konsisten; pertimbangkan UUID/ULID untuk identifier lintas server.
- Tambahkan unique constraint untuk identifier transaksi eksternal dan nomor dokumen yang harus unik.
- Gunakan foreign key dan indeks sesuai pola query.
- Simpan timestamp penting secara konsisten; tampilkan waktu sesuai zona waktu klinik.
- Simpan snapshot harga pada invoice agar histori tagihan tidak berubah saat harga master berubah.
- Catat mutasi inventory sebagai ledger, bukan hanya mengedit kolom jumlah stok.
- Simpan status klinis, status invoice, status pembayaran provider, dan status sinkronisasi sebagai konsep terpisah.
- Hindari menyimpan data pribadi/medis di cloud payment jika tidak diperlukan.

## 11. Arsitektur Sistem yang Diusulkan

### 11.1 Komponen lokal

- Windows atau sistem operasi server lokal yang disetujui klinik.
- Web server production (misalnya Nginx atau Apache sesuai lingkungan).
- Laravel sebagai backend.
- Inertia.js, React, dan TypeScript sebagai frontend.
- Database lokal (MySQL atau PostgreSQL; pilihan final perlu dikonfirmasi).
- Laravel Queue dan Scheduler untuk pekerjaan background.
- Windows Service manager seperti WinSW/NSSM bila server menggunakan Windows.
- UPS dan konfigurasi BIOS untuk pemulihan setelah listrik kembali.
- Printer struk dan perangkat lokal sesuai kebutuhan.

### 11.2 Komponen cloud

Cloud digunakan untuk kebutuhan yang memang harus tersedia dari internet, terutama:

- Endpoint webhook resmi dari payment gateway.
- Penyimpanan payment intent dan metadata pembayaran minimum.
- Deduplication dan verifikasi event.
- API pengambilan transaksi yang belum tersinkronisasi.
- Acknowledgment dari server lokal.
- Monitoring integrasi.

Cloud payment tidak menjadi tempat penyimpanan utama rekam medis. Data yang disimpan harus dibatasi pada kebutuhan transaksi dan operasional integrasi.

### 11.3 Pembagian sumber data utama

| Data | Sumber utama yang disarankan |
|---|---|
| Pasien dan rekam medis | Database lokal klinik |
| Kunjungan dan pelayanan | Database lokal klinik |
| Inventory dan resep | Database lokal klinik |
| Invoice dan rincian tagihan | Database lokal klinik |
| Status transaksi dari provider | Provider dan layanan cloud sebagai penerima/verifikator event |
| Salinan status pembayaran untuk operasional | Database lokal setelah sinkronisasi |
| Webhook event yang belum tersinkronisasi | Database cloud |

### 11.4 Prinsip komunikasi lokal-cloud

- Semua komunikasi menggunakan TLS.
- Autentikasi service-to-service menggunakan kredensial yang dapat dirotasi.
- Terapkan signature atau mekanisme autentikasi request yang sesuai.
- Gunakan idempotency key dan identifier stabil.
- Jangan membuka port database ke internet.
- Terapkan rate limit dan validasi payload.
- Simpan log tanpa membocorkan secret atau data pasien yang tidak perlu.
- Cloud hanya menyediakan endpoint dan data minimum yang dibutuhkan.

## 12. Pembayaran QRIS dan Sinkronisasi

### 12.1 QRIS statis dan dinamis

- QRIS statis umumnya tidak memberikan hubungan otomatis yang andal antara transaksi dan invoice tertentu; verifikasi dapat memerlukan prosedur manual dari kanal resmi.
- QRIS dinamis melalui payment gateway/API resmi lebih sesuai untuk pencocokan otomatis karena transaksi dapat memiliki order ID atau referensi unik.
- Pilihan penyedia dan dukungan API/webhook harus dikonfirmasi sebelum desain final.

### 12.2 Data minimum cloud

Kandidat data yang dibutuhkan:

- `payment_intent_id`
- `clinic_id` atau identitas merchant internal
- `invoice_id`/`invoice_number`
- `order_id`
- `amount`
- `currency`
- `provider_transaction_id`
- `provider_event_id`
- `payment_status`
- `paid_at`
- `expires_at`
- `sync_status`
- timestamp penerimaan dan pemrosesan

Jangan mengirim diagnosis, isi rekam medis, atau data pasien yang tidak diperlukan untuk pencocokan transaksi.

### 12.3 Webhook

Sistem cloud wajib:

1. Memverifikasi signature atau melakukan verifikasi status transaksi melalui API resmi provider.
2. Memeriksa merchant, order ID, nominal, mata uang, dan status.
3. Menyimpan event sebelum merespons sukses sesuai pola provider.
4. Menerapkan unique constraint pada ID event/transaction yang relevan.
5. Menangani event berulang tanpa menggandakan transaksi.
6. Menangani event yang datang tidak berurutan atau status lama.
7. Menyimpan status dan log yang dapat diaudit.
8. Menghindari menganggap callback browser/redirect pasien sebagai bukti pembayaran final.

### 12.4 Sinkronisasi lokal

- Local scheduler menjalankan proses sinkronisasi berkala.
- Queue menangani pemrosesan event.
- Gunakan pagination/cursor agar proses dapat dilanjutkan.
- Simpan percobaan, waktu, dan pesan kesalahan.
- Terapkan retry dengan exponential backoff dan batas percobaan.
- Event yang gagal berulang dipindahkan ke status `needs_review`.
- Gunakan transaksi database lokal saat membuat payment dan memperbarui invoice.
- Kirim acknowledgment hanya setelah transaksi database lokal commit.
- Jalankan rekonsiliasi berkala antara data provider/cloud dan lokal.

### 12.5 Refund dan koreksi

Refund harus diproses melalui kemampuan resmi provider dan direkam sebagai transaksi terpisah yang merujuk pembayaran asal. Jangan mengubah transaksi `paid` menjadi `failed` untuk menyamarkan refund. Sediakan status refund dan audit trail tersendiri.

## 13. Skenario Kegagalan dan Mode Offline

| Kondisi | Perilaku yang diharapkan | Batasan |
|---|---|---|
| Internet klinik mati, listrik dan server lokal hidup | Fungsi lokal yang tidak membutuhkan cloud tetap beroperasi; event integrasi ditahan untuk sinkronisasi | QRIS dan API eksternal dapat tidak tersedia |
| Listrik mati total | Sistem berhenti kecuali ditopang UPS/genset | Cloud dapat menerima webhook untuk payment intent yang sudah terdaftar |
| Server lokal mati, cloud hidup | Cloud menyimpan webhook dan metadata pembayaran yang sudah didaftarkan | Cloud tidak otomatis mengetahui invoice yang belum pernah didaftarkan |
| Cloud mati, server lokal hidup | Operasional lokal dan metode pembayaran offline yang disetujui tetap berjalan | Pembuatan QRIS/integrasi eksternal menunggu layanan pulih |
| Payment gateway terlambat mengirim webhook | Sistem melakukan pemeriksaan status melalui API/rekonsiliasi sesuai kemampuan provider | Jangan menandai lunas hanya dari redirect atau screenshot |
| Printer mati | Pembayaran tetap tercatat; struk dapat dicetak ulang setelah printer pulih | Jangan membuat pembayaran baru untuk cetak ulang |
| Database lokal rusak | Jalankan prosedur restore dan verifikasi integritas | RTO/RPO perlu disepakati |
| Sinkronisasi gagal | Event tetap tersimpan dan dapat dicoba kembali | Event yang gagal berulang perlu pemeriksaan manual |

### 13.1 Mode operasional darurat

Klinik harus menyetujui SOP untuk kondisi server lokal mati total. Pilihan yang perlu diputuskan:

- Menghentikan sementara pendaftaran digital dan menggunakan formulir manual.
- Menggunakan perangkat/cloud fallback yang terpisah untuk pendaftaran darurat.
- Membatasi pelayanan tertentu sampai sistem lokal pulih.

Jika fallback cloud dipilih, desain tambahan diperlukan untuk mencegah nomor pasien, kunjungan, invoice, dan data klinis menjadi ganda ketika disinkronkan kembali.

## 14. Keamanan, Privasi, dan Audit

Persyaratan minimum:

1. Password disimpan dengan password hashing yang sesuai.
2. Gunakan HTTPS/TLS untuk akses web dan komunikasi cloud.
3. Terapkan RBAC dan least privilege.
4. Batasi akses rekam medis sesuai kebutuhan pelayanan.
5. Gunakan MFA untuk akun dengan hak istimewa jika memungkinkan.
6. Jangan membuka database ke internet.
7. Simpan secret di environment/secret manager, bukan source code.
8. Rotasi API key dan kredensial service.
9. Validasi dan batasi upload dokumen.
10. Gunakan private storage untuk dokumen pasien.
11. Enkripsi backup dan batasi aksesnya.
12. Audit aktivitas melihat/mengubah data klinis dan transaksi keuangan.
13. Catat perubahan role, permission, konfigurasi, stok, invoice, pembayaran, refund, hasil lab, dan rekam medis.
14. Sediakan prosedur respons insiden dan pelaporan sesuai kebijakan/ketentuan yang berlaku.
15. Tetapkan kebijakan retensi, pemusnahan, akses, dan permintaan salinan data.

Contoh elemen audit:

```text
actor_user_id
actor_role
action
module
record_type
record_id
old_values (redacted as needed)
new_values (redacted as needed)
reason
ip_address
user_agent
created_at
```

Tidak semua data mentah harus disimpan dalam log. Hindari menyalin password, token, secret, atau data medis sensitif yang tidak diperlukan ke log.

## 15. Backup, Recovery, dan Operasional Server

### 15.1 Strategi backup

Terapkan prinsip 3-2-1 sebagai sasaran desain:

- Tiga salinan data.
- Dua media/jenis penyimpanan yang berbeda.
- Satu salinan berada di lokasi terpisah.

Backup meliputi database dan file penting, termasuk dokumen digital, konfigurasi, dan data integrasi yang dibutuhkan untuk pemulihan. Backup terenkripsi dan aksesnya dibatasi.

### 15.2 Parameter yang wajib diputuskan

| Parameter | Definisi | Keputusan |
|---|---|---|
| RPO | Batas kehilangan data yang dapat diterima | [PERLU KONFIRMASI] |
| RTO | Batas waktu pemulihan layanan | [PERLU KONFIRMASI] |
| Frekuensi backup database | Seberapa sering backup dijalankan | [PERLU KONFIRMASI] |
| Backup file | Frekuensi dan metode backup dokumen | [PERLU KONFIRMASI] |
| Retensi | Lama penyimpanan backup harian/mingguan/bulanan | [PERLU KONFIRMASI] |
| Lokasi offsite | Lokasi backup terpisah | [PERLU KONFIRMASI] |
| Uji restore | Jadwal dan penanggung jawab | [PERLU KONFIRMASI] |

### 15.3 Auto-start dan health check

- Atur BIOS/UEFI agar server dapat menyala kembali setelah listrik pulih jika perangkat mendukung.
- Gunakan UPS dengan kemampuan shutdown terkontrol.
- Kelola database, web server, queue, dan scheduler sebagai service.
- Konfigurasikan restart otomatis dan logging service.
- Pastikan urutan startup memperhatikan dependency.
- Health check harus menguji aplikasi dan database, bukan hanya status proses.
- Monitoring mencakup storage penuh, database tidak tersedia, queue menumpuk, scheduler tidak berjalan, dan koneksi cloud gagal.
- Sediakan notifikasi ke penanggung jawab ketika layanan kritis gagal.
- Lakukan uji pemulihan terjadwal.

### 15.4 Deployment dan pembaruan

- Build asset frontend untuk production.
- Jangan menjalankan Vite development server pada operasional production.
- Gunakan web server production, bukan `php artisan serve` sebagai server utama produksi.
- Set `APP_ENV=production` dan `APP_DEBUG=false`.
- Backup sebelum migrasi atau update berisiko.
- Uji update di lingkungan staging bila tersedia.
- Sediakan prosedur rollback aplikasi dan database yang realistis.
- Catat versi aplikasi dan waktu deployment.

## 16. Integrasi Eksternal

| Integrasi | Kebutuhan yang perlu dianalisis | Status |
|---|---|---|
| Payment Gateway/Midtrans | Pembuatan transaksi, QRIS dinamis, webhook, status inquiry, refund, settlement, sandbox dan production credential | [PERLU KONFIRMASI] |
| BPJS | Endpoint yang benar-benar dibutuhkan, persyaratan kerja sama, autentikasi, alur peserta/kunjungan/rujukan | [PERLU KONFIRMASI] |
| SATUSEHAT | Resource FHIR, mapping data, identitas fasilitas/tenaga kesehatan, validasi, antrean pengiriman, retry | [PERLU KONFIRMASI] |
| Tunneling/remote access | Kebutuhan akses, kontrol identitas, pembatasan jaringan, audit, dan alternatif koneksi | [PERLU KONFIRMASI] |

Untuk setiap integrasi, buat dokumen teknis tersendiri yang mencakup pemilik integrasi, environment, kredensial, endpoint, data yang dikirim, aturan retry, batas rate, error mapping, monitoring, serta prosedur ketika layanan eksternal tidak tersedia.

Tunneling seperti Ngrok tidak boleh menjadi satu-satunya asumsi konektivitas production tanpa evaluasi keamanan, kestabilan, kontrol akses, dan kebutuhan operasional.

## 17. Kebutuhan Non-Fungsional

Nilai terukur berikut perlu ditetapkan bersama klinik setelah mengetahui jumlah pengguna dan perangkat.

| Area | Persyaratan |
|---|---|
| Kinerja | Halaman dan operasi umum harus responsif pada LAN; target p95 dan kapasitas pengguna [PERLU KONFIRMASI]. |
| Ketersediaan | Operasional lokal mengikuti jam kerja klinik; target ketersediaan [PERLU KONFIRMASI]. |
| Skalabilitas | Struktur harus memungkinkan peningkatan resource dan penambahan modul tanpa perubahan besar yang tidak perlu. |
| Keamanan | Least privilege, TLS, audit, backup terenkripsi, dan kontrol akses data klinis. |
| Integritas | Transaksi pembayaran dan stok harus atomik dan tahan pemrosesan ganda. |
| Recoverability | Backup dapat dipulihkan sesuai target RPO/RTO yang disetujui. |
| Usability | Antarmuka mengikuti alur tugas setiap role, meminimalkan input berulang, dan memberi validasi yang jelas. |
| Compatibility | Browser dan perangkat printer/display yang didukung harus ditentukan. |
| Maintainability | Kode terstruktur, test otomatis untuk aturan bisnis penting, dokumentasi konfigurasi dan deployment. |
| Observability | Log, metrik, health check, dan notifikasi untuk komponen kritis. |
| Data portability | Data dapat diekspor/dipulihkan dengan format dan prosedur yang disetujui. |

## 18. Kriteria Penerimaan Tingkat Produk

Sistem dianggap siap untuk pilot hanya jika kriteria yang relevan berikut terpenuhi:

1. Pengguna hanya dapat mengakses modul dan tindakan sesuai permission.
2. Pasien dapat didaftarkan dan riwayat kunjungan dapat ditelusuri.
3. Proses rawat jalan berjalan sesuai workflow yang disetujui klinik.
4. Catatan RME yang telah disahkan tidak dapat diubah tanpa amendemen dan audit.
5. Resep yang diproses farmasi mengurangi stok sesuai jumlah dan batch yang benar-benar diserahkan.
6. Stok dapat ditelusuri berdasarkan mutasi dan batch.
7. Invoice memiliki rincian dan total yang konsisten.
8. Pembayaran duplikat tidak menggandakan saldo pembayaran.
9. Refund/void merujuk ke transaksi asal dan tercatat.
10. Jika server lokal mati setelah payment intent dibuat, cloud dapat menyimpan webhook tervalidasi dan lokal dapat mengambilnya setelah pulih.
11. Pembayaran tidak dinyatakan berhasil hanya dari redirect browser atau screenshot.
12. Internet putus tidak menghentikan fungsi lokal yang telah ditetapkan sebagai offline-capable.
13. Backup dapat dipulihkan pada lingkungan uji dan hasilnya diverifikasi.
14. Health check mendeteksi kegagalan komponen yang disepakati.
15. Dokumen pasien tidak dapat diakses publik tanpa otorisasi.
16. UAT dilakukan dan disetujui oleh perwakilan role terkait.

## 19. Rencana Pengujian

### 19.1 Pengujian fungsional

- Login, logout, manajemen akun, role, permission.
- Pendaftaran pasien baru dan pasien lama.
- Deteksi pasien duplikat.
- Appointment, walk-in, dan antrean.
- Assessment, pemeriksaan, diagnosis, resep, dan RME.
- Order, input, validasi, serta koreksi hasil lab.
- Pemrosesan resep dan pengeluaran stok berdasarkan batch.
- Invoice, pembayaran, cetak struk, void, dan refund.
- Laporan dan pembatasan akses.

### 19.2 Pengujian integritas dan konkurensi

- Dua petugas mengurangi stok yang sama secara bersamaan.
- Dua event webhook dengan transaction ID sama.
- Webhook datang tidak berurutan.
- Pembayaran dengan nominal atau order ID yang tidak cocok.
- Sinkronisasi terputus setelah data diterima tetapi sebelum acknowledgment.
- Job diproses ulang setelah timeout.
- Penyesuaian stok dan refund dilakukan oleh user berbeda.

### 19.3 Pengujian kegagalan dan pemulihan

- Internet mati saat server lokal hidup.
- Listrik mati ketika server sedang berjalan.
- Server lokal mati setelah payment intent dibuat.
- Cloud tidak tersedia.
- Payment gateway tidak mengirim webhook tepat waktu.
- Database tidak dapat diakses.
- Disk hampir penuh.
- Queue berhenti atau menumpuk.
- Printer tidak tersedia.
- Restore database dan dokumen dari backup.
- Update aplikasi gagal dan rollback.

### 19.4 User Acceptance Testing (UAT)

UAT dilakukan minimal oleh perwakilan Owner, Administrasi, Dokter, Perawat, Kasir, Farmasi, dan Lab jika modulnya masuk fase uji. Setiap skenario harus memiliki hasil yang diharapkan, bukti uji, status lulus/gagal, dan persetujuan penanggung jawab.

## 20. Roadmap Implementasi yang Diusulkan

Roadmap berikut adalah urutan dependensi, bukan janji durasi.

### Fase 0 — Discovery dan fondasi

- Konfirmasi proses bisnis klinik.
- Konfirmasi role dan matriks permission.
- Menyusun ERD dan data dictionary.
- Menyepakati RME, audit, privasi, dan SOP.
- Memutuskan database, server lokal, dan kebutuhan perangkat.
- Menentukan kebutuhan integrasi dan batasan cloud.
- Menentukan target backup, RPO, dan RTO.
- Menulis acceptance criteria dan skenario UAT.

### Fase 1 — Core SIM Klinik

- Authentication, RBAC, audit dasar.
- Master data dan pasien.
- Pendaftaran dan antrean.
- Jadwal dokter dasar.
- Rawat jalan/RME.
- Invoice, kasir, dan metode pembayaran dasar yang disetujui.
- Farmasi dan inventory berbasis batch.
- Riwayat kunjungan.
- Backup, monitoring, dan keamanan minimum untuk pilot.

### Fase 2 — Modul pendukung

- Laboratorium.
- Berkas digital.
- Dashboard dan laporan lebih lengkap.
- Penutupan kasir dan rekonsiliasi.
- Supplier, pengadaan, retur, stok opname lanjutan.
- Manajemen kamar/rawat inap jika memang dibutuhkan klinik.

### Fase 3 — Integrasi dan otomasi lanjutan

- Payment gateway dan QRIS dinamis.
- Cloud webhook, inbox/outbox, dan sinkronisasi.
- Rekonsiliasi otomatis dan refund sesuai kemampuan provider.
- BPJS sesuai cakupan yang dikonfirmasi.
- SATUSEHAT sesuai resource dan kesiapan data.
- Monitoring eksternal dan disaster recovery yang diperluas.

**Persyaratan minimum keamanan, backup, audit, dan RME harus hadir sejak fase yang relevan dan tidak boleh ditunda hanya karena roadmap dibagi menjadi beberapa fase.**

## 21. Risiko dan Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Alur klinik belum disepakati | Rework dan modul tidak terhubung | Workshop proses dan sign-off sebelum coding |
| Permission terlalu luas | Kebocoran/penyalahgunaan data | RBAC, least privilege, audit, review akses |
| Data pasien ganda | Riwayat pelayanan terpecah | Identifier, deteksi duplikat, proses merge terkontrol |
| Webhook hilang/duplikat | Pembayaran tidak tercatat/tercatat ganda | Durable event store, idempotency, status inquiry, reconciliation |
| Invoice belum terdaftar di cloud | Pembayaran tidak bisa dicocokkan ketika lokal mati | Register payment intent sebelum QRIS ditampilkan; SOP darurat |
| Internet mati | Integrasi eksternal gagal | Local-first dan antrean sinkronisasi |
| Listrik/server mati | Pelayanan terganggu | UPS, power recovery, backup, prosedur manual |
| Stok tidak akurat | Obat tidak tersedia atau stok negatif | Batch ledger, FEFO, locking, stock opname |
| Backup tidak dapat dipulihkan | Kehilangan data | Uji restore terjadwal dan offsite backup |
| Integrasi eksternal berubah | Gangguan layanan | Adapter integrasi, monitoring, dokumentasi, versioning |
| Scope membengkak | Waktu dan biaya meningkat | Prioritas P0/P1/P2 dan change control |

## 22. Keputusan yang Masih Harus Dikonfirmasi

Daftar ini wajib dibahas sebelum PRD dianggap baseline final.

### Operasional klinik

1. Apakah klinik hanya rawat jalan atau juga rawat inap?
2. Apakah pasien harus membuat appointment atau dapat walk-in?
3. Apakah pembayaran dilakukan sebelum pemeriksaan, setelah pemeriksaan, atau bergantung layanan?
4. Apa saja jenis layanan dan komponen biaya yang ditagihkan?
5. Bagaimana SOP pasien prioritas/darurat?
6. Kapan kunjungan dianggap selesai?
7. Apakah satu user boleh memiliki beberapa role?

### Data dan rekam medis

8. Identifier utama pasien apa yang digunakan?
9. Data administratif dan klinis apa yang wajib direkam?
10. Siapa yang boleh membuat, mengesahkan, mengoreksi, dan melihat setiap jenis rekam medis?
11. Bagaimana kebijakan retensi dan permintaan salinan data?
12. Apakah hasil lab dibuat internal atau melalui laboratorium eksternal?

### Farmasi dan inventory

13. Apakah klinik memiliki supplier dan proses purchase order?
14. Apakah stok harus direservasi ketika resep dibuat?
15. Bagaimana kebijakan obat pengganti dan resep yang dipenuhi sebagian?
16. Siapa yang menyetujui stok opname, penyesuaian, retur, dan pemusnahan?

### Pembayaran dan cloud

17. Penyedia QRIS/payment gateway apa yang digunakan?
18. Apakah akun merchant memiliki akses API dan webhook yang diperlukan?
19. Apakah QRIS dinamis wajib untuk pencocokan otomatis?
20. Apakah pembayaran sebagian, split payment, dan refund dibutuhkan?
21. Bagaimana prosedur transaksi ketika server lokal mati sebelum invoice tersinkron ke cloud?
22. Apakah cloud hanya menyimpan metadata pembayaran atau juga menyediakan fallback pendaftaran darurat?

### Infrastruktur dan pemulihan

23. Sistem operasi server lokal apa yang dipilih?
24. Database lokal MySQL atau PostgreSQL?
25. Apakah jaringan LAN dan perangkat server sudah tersedia?
26. Berapa jumlah pengguna bersamaan dan volume kunjungan harian?
27. Apa target RPO dan RTO?
28. Berapa lama backup disimpan dan di mana lokasi offsite?
29. Siapa penanggung jawab menerima alert ketika server offline?
30. Apakah akses remote menggunakan Tailscale, RustDesk, atau solusi lain yang disetujui?

### Integrasi eksternal

31. Endpoint BPJS apa yang dibutuhkan dan sudah memiliki akses apa?
32. Resource SATUSEHAT apa yang akan dikirim/diterima?
33. Siapa penanggung jawab kredensial dan administrasi integrasi?

## 23. Glosarium

| Istilah | Arti |
|---|---|
| PRD | Product Requirements Document; dokumen kebutuhan produk |
| RME | Rekam Medis Elektronik |
| RBAC | Role-Based Access Control |
| Invoice | Tagihan yang memuat rincian biaya |
| Payment intent | Permintaan/niat pembayaran yang dihubungkan ke invoice |
| Webhook | Notifikasi server-ke-server dari layanan eksternal |
| Idempotency | Pemrosesan berulang dengan hasil akhir yang tidak menggandakan efek |
| Reconciliation | Pencocokan data transaksi antar-sistem/sumber |
| FEFO | First Expired, First Out |
| RPO | Recovery Point Objective; batas kehilangan data yang dapat diterima |
| RTO | Recovery Time Objective; target waktu pemulihan |
| Outbox/Inbox | Pola penyimpanan event untuk pengiriman/penerimaan yang andal |
| UAT | User Acceptance Testing |

## 24. Riwayat Dokumen

| Versi | Tanggal | Perubahan |
|---|---|---|
| 0.1 | 31 Desember 2026 | Draft awal berdasarkan dua dokumen sumber dan rekomendasi analisis; keputusan yang belum pasti ditandai untuk konfirmasi. |
| 0.2 | 31 Desember 2026 | Pembaruan keputusan baseline Tahap 0 dari project owner (Bagian 22): rawat jalan saja, 1 role per user, No. RM + NIK opsional sementara, RME signed immutable, potong stok saat dispensing, split/partial payment wajib di MVP (Tunai & Transfer), QRIS masuk Fase 3, outage lokal terima Tunai saja, target RPO/RTO awal, dan integrasi BPJS FKTP (PCare & Antrol). |

---

## Catatan Keputusan Project Owner (31 Desember 2026)

1. **Pelayanan (Fase 1):** Rawat jalan saja; pembayaran dilakukan setelah pemeriksaan/obat; kunjungan dinyatakan `completed` setelah seluruh rangkaian medis dan administrasi/pembayaran tuntas; untuk saat ini **satu akun staf hanya boleh memiliki satu role aktif**.
2. **Data & RME (Fase 1):** No. RM internal sebagai kunci utama operasional di database klinik, NIK sebagai unique identifier pendukung tervalidasi (boleh kosong sementara untuk kasus darurat/bayi lalu dilengkapi kemudian). Catatan RME yang sudah `signed` bersifat immutable dan tidak boleh diubah menjadi `voided` (koreksi hanya melalui amendemen).
3. **Farmasi & Inventory (Fase 1-2):** Pengurangan stok obat hanya terjadi saat obat benar-benar diserahkan (`dispensing`), tanpa reservasi otomatis saat resep dibuat.
4. **Pembayaran & Cloud (Fase 1 & 3):** QRIS dinamis melalui cloud (Midtrans) masuk **Fase 3**. MVP Fase 1 menggunakan Tunai dan Transfer Bank dengan dukungan pembayaran sebagian/split payment wajib. Apabila server lokal mati, penerimaan darurat dibatasi hanya Tunai.
5. **Infrastruktur & Integrasi (Fase 2-3):** Target RPO `<= 15 menit hingga 1 jam`, RTO `<= 1 jam hingga 2 jam`, lokasi backup offsite masih menunggu keputusan. Status fasilitas kesehatan adalah **Klinik Pratama (FKTP)** sehingga integrasi BPJS menargetkan **API PCare & Antrean Online (Antrol) FKTP**.
6. **Teknis Foundation:** Framework menggunakan **Laravel 13**, font antarmuka offline **Plus Jakarta Sans** (`public/assets/fonts/`), serta **Laravel Reverb + Echo** ditunda ke Fase 2.

Gunakan bagian **22. Keputusan yang Masih Harus Dikonfirmasi** untuk melengkapi sisa poin yang belum ditentukan (seperti lokasi backup offsite dan detail kredensial PCare/Antrol/SATUSEHAT).
