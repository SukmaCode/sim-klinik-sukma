# Schema SQL SIM Klinik — MySQL 8.0.21+

Schema ini merupakan konversi dari baseline SQL PRD SIM Klinik v0.1 menjadi sintaks MySQL. Gunakan MySQL 8.0.21+ dengan InnoDB dan `utf8mb4_0900_as_ci`.

## File

1. `schema_sim_klinik_local_mysql.sql` — database operasional klinik: RBAC, pasien, kunjungan, antrean, RME, laboratorium, farmasi, inventory, billing, kasir, pembayaran lokal, dokumen, audit, integrasi, backup, dan health check.
2. `schema_sim_klinik_cloud_mysql.sql` — database cloud terpisah: registry klinik, service clients, payment intents, webhook events, retry/sync attempts, acknowledgment, audit cloud, dan health logs.

## Database terpisah

Buat dua database terlebih dahulu:

```sql
CREATE DATABASE sim_klinik_local
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci;

CREATE DATABASE sim_klinik_cloud
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci;
```

Jalankan masing-masing file pada database yang sesuai dan kosong:

```bash
mysql -u root -p sim_klinik_local < schema_sim_klinik_local_mysql.sql
mysql -u root -p sim_klinik_cloud < schema_sim_klinik_cloud_mysql.sql
```

Jangan gabungkan kedua schema dalam satu database. Database cloud tidak menyimpan rekam medis.

## Perbedaan PostgreSQL ke MySQL

- `UUID` menjadi `CHAR(36) CHARACTER SET ascii COLLATE ascii_bin` agar cocok dengan Laravel `$table->uuid()` / `HasUuids`.
- Database tidak membuat UUID secara otomatis. Laravel harus menghasilkan UUID, misalnya dengan trait `HasUuids` pada model.
- `TIMESTAMPTZ` menjadi `DATETIME(6)`. `DATETIME` tidak menyimpan timezone; gunakan UTC secara konsisten pada aplikasi dan koneksi.
- `JSONB` dan `TEXT[]` menjadi `JSON`. `allowed_scopes` adalah JSON array.
- `BYTEA` menjadi `LONGBLOB`; `INET` menjadi `VARCHAR(45)`.
- Partial index PostgreSQL tidak tersedia langsung pada MySQL. Unique index nullable dipakai karena MySQL mengizinkan beberapa nilai `NULL`. Indeks antrean pending menjadi indeks komposit biasa.
- Batas satu cashier shift terbuka dijaga oleh generated column `open_cashier_user_id` dan unique index.
- `updated_at` memakai `ON UPDATE CURRENT_TIMESTAMP(6)`; tidak perlu trigger generic PostgreSQL.
- Trigger khusus untuk mencegah update/delete catatan medis yang sudah signed dan tabel append-only dibuat menggunakan sintaks MySQL.
- `CHECK` constraint membutuhkan MySQL 8.0.16 atau lebih baru.

## Asumsi penting

1. MySQL minimal 8.0.21, InnoDB.
2. Semua ID lokal dan cloud menggunakan UUID string canonical 36 karakter. UUID klinik yang mewakili klinik sama harus sama di kedua database atau mempunyai mapping yang eksplisit.
3. `users.email` dan `users.username` menggunakan collation case-insensitive; unique index menjadi case-insensitive.
4. `patient_identifiers.identifier_hash` sebaiknya HMAC, bukan hash biasa. Nilai identifier asli, bila perlu disimpan, harus dienkripsi di application layer.
5. `service_clients.api_key_hash` menyimpan hash key. Secret provider harus disimpan di secret store atau environment, bukan plaintext.
6. Sistem ini mencakup billing/kasir/payment/refund dasar; belum membangun general ledger akuntansi double-entry penuh.
7. Modul rawat inap, detail integrasi BPJS/SATUSEHAT, dan emergency registration cloud belum final dalam PRD.

## Aturan yang tetap harus diterapkan di Laravel

- **UUID:** gunakan `HasUuids` pada model Eloquent yang primary key-nya UUID. Untuk model yang tidak memakai Eloquent, buat UUID sebelum insert.
- **Inventory:** dalam satu DB transaction, lock batch dengan `SELECT ... FOR UPDATE`, validasi saldo, insert `stock_movements`, update `on_hand_quantity`.
- **Payment:** lock invoice, validasi nominal/status, proses idempotency, insert payment, update amount_paid/balance_due/status dalam satu transaction.
- **Refund:** jumlah refund berhasil tidak boleh melebihi pembayaran yang dapat direfund.
- **RME:** setelah signed, koreksi harus berupa amendment. Trigger di schema melindungi catatan utama yang sudah signed.
- **Append-only:** trigger mencegah UPDATE/DELETE pada tabel audit/ledger tertentu. Retensi/purge harus melalui kebijakan DBA khusus, bukan akun aplikasi biasa.
- **Clinic scoping:** query wajib dibatasi `clinic_id`. Tinjau foreign key komposit/tenant isolation sebelum aplikasi multi-klinik dipakai.
- **Workflow:** status kunjungan, invoice, pembayaran, resep, hasil lab, dan sinkronisasi harus divalidasi di backend.
- **Cloud sync:** cloud hanya menandai synced setelah menerima acknowledgment lokal yang terautentikasi.

## Implementasi Laravel

SQL ini adalah baseline review, bukan pengganti migration. Setelah desain disetujui, DDL telah dipindahkan ke Laravel migrations di `database/migrations/` (lokal) dan `database/migrations/cloud/` (cloud, koneksi `mysql_cloud`). Uji migration pada database MySQL staging kosong, lalu jalankan seeder idempoten (`InitialClinicSeeder`, `RbacSeeder`, `DatabaseSeeder`) dan automated tests untuk constraint serta alur bisnis.

### Migrasi Penyempurnaan Foundation (`2026_12_31_000012_add_foundation_schema_refinements.php`)

- `medicines.default_selling_price` (`DECIMAL(18,2) >= 0`) untuk sumber harga jual obat pada invoice dan `dispensing_items`.
- `patients.merged_into_patient_id`, `merged_at`, `merged_by`, status `'merged'`, dan check consistency untuk proses merge pasien duplikat.
- `dispensings.cancelled_by`, `cancelled_at`, `cancellation_reason` untuk jejak audit pembatalan penyerahan obat.
- `users.mfa_enabled`, `mfa_secret_encrypted`, `mfa_recovery_codes_encrypted`, `mfa_confirmed_at`, dan check minimal satu identifier login (`email` atau `username`).
- Indeks performa pada `prescriptions (clinic_id, status, prescribed_at)`, `patient_allergies (patient_id, is_active)`, dan `medicine_batches (clinic_id, medicine_id, status, expiry_date, received_date)`.
- **Aturan single-role sementara:** Tabel `user_roles` tetap dipertahankan agar kompatibel untuk ekspansi di masa depan, tetapi `UserManagementService` menegakkan **tepat 1 peran aktif per pengguna** sesuai keputusan project owner.

DDL MySQL melakukan implicit commit pada banyak operasi. Jalankan file pada database baru/kosong; jangan anggap seluruh file dapat di-rollback sebagai satu transaction jika terjadi kegagalan di tengah.

## Validasi

File telah diperiksa secara statis untuk tipe PostgreSQL yang tersisa, referensi foreign key, dan index parsial yang perlu dikonversi. Namun, file belum dieksekusi pada server MySQL sesungguhnya dalam proses pembuatan ini. Lakukan uji import pada MySQL 8.0.21+ staging sebelum production.
