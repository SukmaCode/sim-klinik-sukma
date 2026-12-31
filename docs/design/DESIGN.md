# DESIGN.md: Sistem Informasi Manajemen Klinik (SIM Klinik)

> **Status Dokumen:** Draft Arah Desain Awal (mengikuti `PRD_SIM_Klinik_v0.1.md`, kebutuhan `CONF-01`). Identitas resmi klinik seperti nama, logo final, dan warna korporat masih dapat disesuaikan kembali setelah dikonfirmasi oleh pemilik klinik. Selama belum final, seluruh implementasi wajib menggunakan placeholder jujur (`[LOGO]`, `[NAMA KLINIK]`, `[REAL DATA]`).

---

## 1. Identitas, Audiens & Kepribadian Visual

* **Jenis Produk:** Aplikasi web operasional SIM Klinik dengan pendekatan **local-first** (berjalan utama di server LAN klinik, dengan sinkronisasi cloud terbatas untuk pembayaran QRIS).
* **Audiens Utama:** Pengguna lintas usia (remaja, dewasa, hingga orang tua), baik staf klinik (Owner, Administrasi, Dokter, Perawat, Laboratorium, Farmasi, Kasir, Akuntan) maupun pasien pada interaksi antrean/pendaftaran.
* **Kepribadian & Mood:** Klinis-humanis, tenang, terstruktur, dan mudah dipercaya. Bersih dan lega tanpa terasa kosong atau steril, serta bebas dari dekorasi mencolok ala template SaaS generik.
* **Bahasa Antarmuka:** Seluruh teks UI, label navigasi, judul, tombol, dan pesan sistem wajib menggunakan **Bahasa Indonesia** yang alami dan langsung pada maksudnya.
* **Motif Identitas:** Keterbacaan angka klinis yang presisi (`tabular-nums`), pemisahan tegas antara Status Kunjungan dan Status Tagihan, serta transparansi status operasional **Server Lokal & Sinkronisasi Cloud** yang tenang.

---

## 2. Pengaturan Dial (Liveliness)

Dial: `ENERGY 1 / RHYTHM 2 / MOTION 1`

* **ENERGY 1 (Tenang):** Fokus penuh pada akurasi input medis, keterbacaan data pasien, dan kenyamanan mata di ruang klinik yang terang untuk pengguna dewasa maupun lansia.
* **RHYTHM 2 (Seimbang):** Navigasi dan komponen dasar konsisten agar mudah dipelajari, tetapi komposisi area kerja tiap halaman bervariasi secara asimetris mengikuti keputusan utama masing-masing modul (bukan barisan kartu identik di setiap layar).
* **MOTION 1 (Minimal):** Hanya transisi state fungsional (hover, focus, buka/tutup modal, drawer, atau akordeon). Dilarang menggunakan animasi melayang, pantulan, atau denyut tanpa henti (*endless pulse*).

---

## 3. Sistem Warna

* **Tema Default:** **Mode Terang (Light Mode)** untuk keterbacaan optimal di ruang kerja klinik yang terang dan mengurangi kelelahan mata pada pengguna lanjut usia.
* **Batas Palet:** Maksimal 2 warna inti + 1 warna aksen terarah + warna netral + warna status fungsional.

| Peran | Nama Token | Kode Hex | Penggunaan & Alasan |
| --- | --- | --- | --- |
| Latar Halaman | Warm Off-White | `#F8F9F7` | Mengurangi silau putih murni pada pemakaian shift panjang |
| Permukaan Kerja | Pure White | `#FFFFFF` | Kartu, panel formulir, tabel, dan modal kerja |
| Garis Batas | Crisp Border | `#D5DFDC` | Pemisah `1px` yang tegas antar permukaan datar |
| Garis Input | Input Border | `#9FB2AE` | Batas kolom input agar mudah dikenali pengguna lansia |
| Teks Utama | Deep Charcoal | `#162220` | Kontras tinggi (WCAG AAA) untuk judul, label, dan data pasien |
| Teks Sekunder | Muted Slate | `#465753` | Kontras minimal WCAG AA (>= 4.5:1) untuk metadata dan keterangan |
| Warna Inti 1 | Deep Clinical Teal | `#0F5C58` | Aksi primer, penanda navigasi aktif, dan ring fokus keyboard |
| Warna Inti 2 | Soft Sage Surface | `#E7F1EF` | Sorotan baris aktif, panel konteks login, dan wadah info halus |
| Aksen Terarah | Warm Terracotta | `#C25E28` | **Hanya** untuk peringatan kritis: alergi pasien, stok FEFO mendekati kedaluwarsa, atau mode offline/gangguan server |
| Status Sukses | Clinical Green | `#1B6B46` | Status Lunas, Tervalidasi, atau Server Lokal Aktif |
| Status Galat | Alert Red | `#B42318` | Validasi gagal, pembatalan/void, atau galat autentikasi (teks `#912018` di atas latar `#FEF3F2`) |

**Aturan Ketat Warna:**

* Kontras teks normal minimal `4.5:1` dan teks besar (`18px+`) minimal `3:1` (WCAG AA).
* Dilarang memakai gradien biru-ungu, efek glow, latar pola grid/titik, atau garis warna dekoratif di sisi kiri kartu.

---

## 4. Tipografi

* **Font Utama:** `Plus Jakarta Sans` (self-hosted dari `public/assets/fonts/`: Regular `400`, SemiBold `500-600`, Bold `700`) agar tersedia penuh saat jaringan lokal klinik tanpa koneksi internet.
* **Alasan Pemilihan:** Bukaan huruf lebar, tinggi huruf kecil (*x-height*) lega, dan keterbacaan tinggi di semua rentang usia, sekaligus menjaga konsistensi mode offline local-first tanpa CDN eksternal.
* **Angka Tabular:** Wajib mengaktifkan `font-variant-numeric: tabular-nums` pada nomor antrean, nomor rekam medis, tanda vital, tanggal kedaluwarsa batch, kode MFA, dan nominal Rupiah agar angka sejajar dan tidak salah baca.
* **Skala Aksesibel:**
  * Teks isi dan input formulir: minimal `16px` dengan `line-height: 1.5` (mencegah zoom otomatis pada browser mobile iOS).
  * Judul halaman (`H1`): `24px` hingga `28px` (bold), turun proporsional pada layar mobile.
  * Label kolom formulir: `15px` (medium), selalu ditempatkan permanen di atas kolom input (bukan sekadar placeholder).
* **Larangan:** Tanpa judul monospace dekoratif dan tanpa label huruf kapital dengan *letter-spacing* berlebihan.

---

## 5. Elevasi, Bentuk & Radius

* **Permukaan Datar:** Panel, kartu, dan tabel berdiri rata di atas latar `#F8F9F7` menggunakan batas `1px solid #D5DFDC` dan spasi struktural.
* **Bayangan (Shadow):** Hanya digunakan sebagai penanda elevasi pada elemen yang benar-benar melayang di atas layar (modal, dialog konfirmasi, dropdown terbuka, atau bar aksi tempel). Dilarang memberi bayangan besar pada seluruh kartu.
* **Glassmorphism:** Tidak digunakan pada navbar, sidebar, maupun kartu kerja.
* **Skala Border Radius Terkendali:**
  * `12px`: Panel utama, kartu formulir, dan modal.
  * `8px`: Tombol aksi dan kolom input.
  * `6px`: Tag status fungsional (Status Kunjungan, Status Tagihan, Status Sinkronisasi).
  * Dilarang membuat seluruh elemen berbentuk kapsul (*pill-shaped*).

---

## 6. Ikonografi & Copywriting

* **Ikon:** Menggunakan ikon fungsional bergaris tegas (`2px`) yang relevan langsung dengan konteks medis/operasional.
* **Wajib Berlabel:** Setiap ikon navigasi dan tombol penting wajib didampingi label teks yang jelas (termasuk tombol sandi menggunakan teks `"Tampilkan"` / `"Sembunyikan"`, bukan ikon mata kecil sendirian).
* **Tanpa Emoji & Panah Dekoratif:** Nol emoji pada antarmuka dan tidak memasang panah (`→` / `↗`) sebagai hiasan pada setiap tombol.
* **Copywriting:**
  * CTA harus spesifik pada aksi nyata (contoh: `"Daftarkan Kunjungan Baru"`, `"Masuk ke Sistem"`, `"Sahkan Catatan RME"`, `"Konfirmasi Penyerahan & Potong Stok"`).
  * Dilarang memakai CTA generik (`Get Started`, `Learn More`) atau buzzword AI (`AI Powered`, `Seamless`, `Next Generation`).
  * Dilarang memakai karakter em dash dalam seluruh salinan UI.

---

## 7. Pola Tata Letak & Modul Inti

Setiap layar disusun berdasarkan **keputusan kerja utama** pengguna, bukan template dashboard generik (tanpa deretan 4 kartu KPI dengan angka fiktif, tanpa grafik tanpa pertanyaan, dan tanpa feed aktivitas palsu).

1. **Halaman Masuk / Login (Staf Klinik):**
   * Desktop: Pembagian asimetris `42% / 58%` (panel kiri `#E7F1EF` berisi identitas `[NAMA KLINIK]`, ringkasan fungsi jaringan lokal, dan status server lokal statis; panel kanan fokus pada kartu login `max-width: 420px`).
   * Tanpa tautan registrasi mandiri (akun dikelola Owner/Admin sesuai `AUTH-02`).
   * Menyediakan akordeon bantuan lupa sandi (mengarahkan ke Admin Klinik) dan langkah opsional Verifikasi Dua Langkah (MFA) berupa satu kolom input 6 digit `48px` bertipe `tabular-nums`.
2. **Pendaftaran & Antrean Rawat Jalan:**
   * Zona fokus atas: Pencarian cepat pasien (No. RM, NIK, nama lengkap) dengan peringatan pencegahan duplikasi data sebelum membuat profil baru.
   * Zona kerja bawah (Desktop `70% / 30%`): Kiri memuat tabel antrean per layanan dengan pemisahan tegas kolom **Status Kunjungan** dan **Status Tagihan** serta tombol aksi eksplisit (`"Panggil"` / `"Detail"`); kanan memuat Panel Panggilan Aktif (`"Panggil Ulang"`, `"Mulai Layanan"`, `"Lewati"`) dan peringatan mode offline lokal bila relevan.
3. **Rawat Jalan & Rekam Medis Elektronik (RME):**
   * Bar konteks pasien tempel di atas: identitas pasien, pemisahan status kunjungan vs tagihan, serta strip peringatan alergi berwarna Terracotta `#C25E28`.
   * Desktop `35% / 65%`: Kiri untuk Tanda Vital & Riwayat Kunjungan; kanan untuk Form Klinis terstruktur (Anamnesis, Pemeriksaan, Diagnosis, Tindakan, Resep, Order Lab) dengan bar aksi bawah (`"Simpan Draft"`, `"Sahkan Catatan RME"`) plus catatan bahwa RME sah hanya dapat dikoreksi melalui amendemen.
4. **Farmasi & Penyerahan Obat (FEFO):**
   * Desktop `40% / 60%`: Kiri daftar antrean resep; kanan daftar periksa item obat dengan pemilih batch FEFO (menampilkan tanggal kedaluwarsa + peringatan Terracotta jika mendekati kedaluwarsa), input jumlah diserahkan aktual, opsi pemenuhan sebagian, dan aksi `"Konfirmasi Penyerahan & Potong Stok"`.
5. **Kasir, Invoice & Pembayaran QRIS (Local-First):**
   * Desktop `55% / 45%`: Kiri rincian snapshot invoice yang dibekukan; kanan panel eksekusi pembayaran (Tunai, Transfer, QRIS Dinamis) yang menampilkan `Payment Intent ID`, status sinkronisasi lokal-cloud secara jujur, tombol `"Terima Pembayaran"`, serta `"Cetak Ulang Struk (Tanpa Transaksi Baru)"`.

---

## 8. Spesifikasi Responsif (3 State Terdefinisi)

Tata letak harus melakukan *reflow* nyata pada tiga rentang lebar layar (bukan mengecilkan tampilan desktop):

1. **Desktop (`> 1024px`):**
   * Navigasi vertikal kiri tetap (`240px`, latar `#FFFFFF`, border kanan `1px`) khusus modul nyata MVP + blok status Server Lokal & Sinkronisasi Cloud statis di bagian bawah.
   * Pembagian area kerja asimetris dengan spasi antar bagian `24px` hingga `32px`.
2. **Tablet / Laptop Kecil (`640px` sampai `1024px`):**
   * Rail navigasi kiri berubah menjadi bilah atas berlabel dengan tombol `"Menu"` eksplisit (bukan ikon hamburger tanpa label).
   * Panel sekunder berpindah ke posisi horizontal yang proporsional di atas area daftar/form agar tidak ada kolom yang terlalu sempit atau terlalu melebar.
3. **Mobile (`< 640px`):**
   * Nol *horizontal overflow*. Dilarang mengunci tinggi bagian ke `100vh` (gunakan tinggi alami atau `min-height: 100dvh`) agar konten dan input tidak terjebak di balik keyboard ponsel.
   * Header tempel ringkas (maksimal `56px`) dengan `[LOGO] [NAMA KLINIK]` dan tag status server lokal.
   * Tabel operasional (seperti antrean dan resep) bertransformasi penuh menjadi **kartu bertumpuk satu kolom** dengan padding luar `16px` dan jarak antar kartu `12px`.
   * Seluruh target sentuh (tombol, tab, input, tautan, checkbox) minimal `44x44px` (input dan CTA utama direkomendasikan `48px`) dengan jarak minimal `8px` antar kontrol bersebelahan.
   * Navigasi bawah tetap (`56px` + `safe-area-inset-bottom`) berisi maksimal 4 tujuan utama berlabel (`"Antrean"`, `"Pasien"`, `"RME"`, `"Menu"`), disertai `padding-bottom: 80px` pada kontainer halaman agar item terakhir tidak tertutup bilah navigasi.
   * Tidak ada interaksi *hover-only*; seluruh menu dan petunjuk dapat dibuka langsung dengan ketukan (*tap*) dan menampilkan umpan balik `:active`.

---

## 9. State UI, Aksesibilitas & Placeholder Jujur

* **State Wajib di Setiap Modul:**
  * **Loading:** Menjelaskan apa yang sedang dimuat (contoh: `"Memuat data antrean..."`, `"Memeriksa akun dan peran..."`).
  * **Empty:** Menjelaskan penyebab kosong dan menyediakan 1 tombol aksi berikutnya.
  * **Error / Offline:** Menjelaskan masalah secara spesifik (contoh: server LAN tidak terjangkau atau internet putus sehingga QRIS tertunda namun Tunai tetap berjalan) beserta tombol pemulihan.
* **Aksesibilitas Keyboard:**
  * Urutan `Tab` mengikuti alur visual secara logis.
  * Ring fokus `2px solid #0F5C58` dengan `outline-offset: 2px` wajib selalu terlihat pada setiap elemen interaktif.
  * Modal dan drawer dapat ditutup dengan tombol `Escape` maupun tombol `"Tutup"` eksplisit.
* **Placeholder Jujur (Anti Data Fiktif):**
  * Identitas klinik: `[LOGO]` dan `[NAMA KLINIK]`.
  * Avatar pengguna: Lingkaran inisial netral.
  * Sel data dan angka: `[REAL DATA]`, `[No. Antrean]`, `[Nama Pasien]`, `[No. RM]`, `[Rp REAL DATA]`.
  * Placeholder kolom input: Petunjuk instruksional jelas (contoh: `"Masukkan nama pengguna atau email"`), bukan nama atau email palsu seperti `John Doe`.