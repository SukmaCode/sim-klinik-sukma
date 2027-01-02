<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Modules\Auth\Models\Permission;
use App\Modules\Auth\Models\Role;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    /** @return array<string, array{module: string, description: string}> */
    public static function permissionDefinitions(): array
    {
        return [
            'patients.view' => ['module' => 'patient', 'description' => 'Melihat data administratif pasien'],
            'patients.create' => ['module' => 'patient', 'description' => 'Mendaftarkan pasien baru'],
            'patients.update' => ['module' => 'patient', 'description' => 'Memperbarui data administratif pasien'],
            'patients.merge' => ['module' => 'patient', 'description' => 'Menggabungkan data pasien duplikat'],
            'appointments.manage' => ['module' => 'visit', 'description' => 'Mengelola jadwal janji temu pasien'],
            'visits.view' => ['module' => 'visit', 'description' => 'Melihat daftar kunjungan dan antrean layanan'],
            'visits.create' => ['module' => 'visit', 'description' => 'Mendaftarkan kunjungan pasien baru'],
            'visits.manage' => ['module' => 'visit', 'description' => 'Memperbarui, membatalkan, dan menyelesaikan kunjungan'],
            'queues.call' => ['module' => 'visit', 'description' => 'Memanggil dan mengelola status antrean'],
            'medical_records.view' => ['module' => 'medical_record', 'description' => 'Melihat rekam medis pasien sesuai kewenangan'],
            'medical_records.create' => ['module' => 'medical_record', 'description' => 'Membuat assessment atau catatan klinis'],
            'medical_records.sign' => ['module' => 'medical_record', 'description' => 'Mengesahkan catatan rekam medis'],
            'medical_records.amend' => ['module' => 'medical_record', 'description' => 'Membuat amendemen catatan rekam medis sah'],
            'lab_orders.view' => ['module' => 'laboratory', 'description' => 'Melihat order pemeriksaan laboratorium'],
            'lab_orders.create' => ['module' => 'laboratory', 'description' => 'Membuat order pemeriksaan laboratorium dari kunjungan'],
            'lab_results.enter' => ['module' => 'laboratory', 'description' => 'Memasukkan hasil pemeriksaan laboratorium'],
            'lab_results.validate' => ['module' => 'laboratory', 'description' => 'Memvalidasi hasil laboratorium final'],
            'prescriptions.create' => ['module' => 'pharmacy', 'description' => 'Membuat resep obat dari kunjungan'],
            'prescriptions.dispense' => ['module' => 'pharmacy', 'description' => 'Memproses resep dan menyerahkan obat'],
            'inventory.view' => ['module' => 'pharmacy', 'description' => 'Melihat master obat dan saldo batch stok'],
            'inventory.receive' => ['module' => 'pharmacy', 'description' => 'Mencatat penerimaan barang dari supplier'],
            'inventory.adjust' => ['module' => 'pharmacy', 'description' => 'Melakukan penyesuaian stok dengan alasan'],
            'inventory.stock_opname' => ['module' => 'pharmacy', 'description' => 'Melaksanakan dan menyetujui stok opname'],
            'invoices.view' => ['module' => 'billing', 'description' => 'Melihat ringkasan status tagihan kunjungan'],
            'invoices.create' => ['module' => 'billing', 'description' => 'Membuat invoice dari layanan yang ditagihkan'],
            'payments.create' => ['module' => 'billing', 'description' => 'Menerima pembayaran dan menerbitkan struk'],
            'payments.void' => ['module' => 'billing', 'description' => 'Membatalkan invoice atau transaksi yang belum lunas'],
            'payments.refund' => ['module' => 'billing', 'description' => 'Memproses pengembalian dana transaksi'],
            'reports.financial.view' => ['module' => 'reporting', 'description' => 'Melihat laporan pendapatan dan keuangan'],
            'users.manage' => ['module' => 'auth', 'description' => 'Mengelola akun pengguna, status, dan peran'],
            'system.settings.manage' => ['module' => 'clinic', 'description' => 'Mengelola pengaturan sistem dan kesehatan layanan'],
            'audit.view' => ['module' => 'audit', 'description' => 'Melihat log aktivitas dan log akses sistem'],
        ];
    }

    /** @return array<string, array{name: string, description: string, permissions: list<string>}> */
    public static function roleDefinitions(): array
    {
        return [
            'owner' => [
                'name' => 'Owner',
                'description' => 'Mengelola konfigurasi klinik, akun staf, pemantauan, dan laporan tanpa hak ubah catatan klinis.',
                'permissions' => [
                    'patients.view',
                    'patients.merge',
                    'visits.view',
                    'inventory.view',
                    'inventory.stock_opname',
                    'invoices.view',
                    'payments.void',
                    'payments.refund',
                    'reports.financial.view',
                    'users.manage',
                    'system.settings.manage',
                    'audit.view',
                ],
            ],
            'administrasi' => [
                'name' => 'Administrasi',
                'description' => 'Mengelola pendaftaran pasien, kunjungan, janji temu, dan antrean layanan.',
                'permissions' => [
                    'patients.view',
                    'patients.create',
                    'patients.update',
                    'appointments.manage',
                    'visits.view',
                    'visits.create',
                    'visits.manage',
                    'queues.call',
                    'invoices.view',
                ],
            ],
            'dokter' => [
                'name' => 'Dokter',
                'description' => 'Melakukan pemeriksaan, diagnosis, pengesahan RME, amendemen, resep, dan order laboratorium.',
                'permissions' => [
                    'patients.view',
                    'visits.view',
                    'queues.call',
                    'medical_records.view',
                    'medical_records.create',
                    'medical_records.sign',
                    'medical_records.amend',
                    'lab_orders.view',
                    'lab_orders.create',
                    'prescriptions.create',
                ],
            ],
            'perawat' => [
                'name' => 'Perawat',
                'description' => 'Melakukan assessment awal, pencatatan tanda vital, dan pemanggilan antrean sesuai kewenangan.',
                'permissions' => [
                    'patients.view',
                    'visits.view',
                    'queues.call',
                    'medical_records.view',
                    'medical_records.create',
                    'lab_orders.view',
                ],
            ],
            'laboratorium' => [
                'name' => 'Laboratorium',
                'description' => 'Menerima order pemeriksaan, mencatat sampel, menginput, dan memvalidasi hasil laboratorium.',
                'permissions' => [
                    'patients.view',
                    'lab_orders.view',
                    'lab_results.enter',
                    'lab_results.validate',
                ],
            ],
            'farmasi' => [
                'name' => 'Farmasi',
                'description' => 'Memproses resep, penyerahan obat berbasis FEFO, dan pengelolaan stok farmasi.',
                'permissions' => [
                    'patients.view',
                    'prescriptions.dispense',
                    'inventory.view',
                    'inventory.receive',
                    'inventory.adjust',
                    'inventory.stock_opname',
                ],
            ],
            'kasir' => [
                'name' => 'Kasir',
                'description' => 'Mengelola invoice, penerimaan pembayaran tunai/transfer, dan cetak struk.',
                'permissions' => [
                    'patients.view',
                    'visits.view',
                    'visits.manage',
                    'invoices.view',
                    'invoices.create',
                    'payments.create',
                ],
            ],
            'akuntan' => [
                'name' => 'Akuntan',
                'description' => 'Melihat dan menganalisis laporan keuangan serta riwayat pembayaran.',
                'permissions' => [
                    'reports.financial.view',
                    'audit.view',
                ],
            ],
            'technical_support' => [
                'name' => 'Technical Support',
                'description' => 'Pemeliharaan teknis aplikasi, server lokal, dan integrasi tanpa akses data klinis.',
                'permissions' => [
                    'system.settings.manage',
                    'audit.view',
                ],
            ],
        ];
    }

    public function run(): void
    {
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $permissionMap = [];
        foreach (self::permissionDefinitions() as $name => $meta) {
            $permission = Permission::query()->updateOrCreate(
                ['name' => $name],
                [
                    'module' => $meta['module'],
                    'description' => $meta['description'],
                ],
            );
            $permissionMap[$name] = $permission->id;
        }

        foreach (self::roleDefinitions() as $slug => $meta) {
            $role = Role::query()->updateOrCreate(
                [
                    'clinic_id' => $clinic->id,
                    'slug' => $slug,
                ],
                [
                    'name' => $meta['name'],
                    'description' => $meta['description'],
                    'is_system' => true,
                ],
            );

            $syncIds = [];
            foreach ($meta['permissions'] as $permName) {
                if (isset($permissionMap[$permName])) {
                    $syncIds[$permissionMap[$permName]] = ['granted_at' => now()];
                }
            }

            $role->permissions()->sync($syncIds);
        }
    }
}
