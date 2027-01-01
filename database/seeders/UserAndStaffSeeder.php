<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Auth\Models\Role;
use App\Modules\Clinic\Models\DoctorSchedule;
use App\Modules\Clinic\Models\HealthCheckLog;
use App\Modules\Clinic\Models\Practitioner;
use App\Modules\Clinic\Models\ScheduleException;
use App\Modules\Clinic\Models\ServiceCatalog;
use App\Modules\Clinic\Models\SystemSetting;
use App\Modules\Clinic\Services\HealthCheckService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserAndStaffSeeder extends Seeder
{
    public function run(): void
    {
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        if ($clinic->name === '[NAMA KLINIK]') {
            $clinic->forceFill([
                'name' => 'Klinik Pratama Sukma',
                'legal_name' => 'PT Sukma Medika Nusantara',
                'address' => 'Jl. Kesehatan Raya No. 48, Kebayoran Baru, Jakarta Selatan 12160',
                'phone' => '(021) 720-4812',
                'email' => 'info@kliniksukma.local',
            ])->save();
        }

        $rolesBySlug = Role::query()
            ->where('clinic_id', $clinic->id)
            ->get()
            ->keyBy('slug');

        $staffDefinitions = [
            [
                'username' => 'owner',
                'name' => 'dr. Sukma Wijaya, MARS',
                'email' => 'owner@klinik.local',
                'phone' => '08111000001',
                'role' => 'owner',
                'status' => 'active',
            ],
            [
                'username' => 'admin',
                'name' => 'Siti Rahmawati',
                'email' => 'admin@klinik.local',
                'phone' => '08111000002',
                'role' => 'administrasi',
                'status' => 'active',
            ],
            [
                'username' => 'dokter_umum',
                'name' => 'dr. Hendra Pratama',
                'email' => 'dokter.umum@klinik.local',
                'phone' => '08111000003',
                'role' => 'dokter',
                'status' => 'active',
                'practitioner' => [
                    'type' => 'doctor',
                    'license_number' => '503/SIP-DU/0412/2025',
                    'specialty' => 'Dokter Umum',
                ],
            ],
            [
                'username' => 'dokter_gigi',
                'name' => 'drg. Nadia Kusuma',
                'email' => 'dokter.gigi@klinik.local',
                'phone' => '08111000004',
                'role' => 'dokter',
                'status' => 'active',
                'practitioner' => [
                    'type' => 'doctor',
                    'license_number' => '503/SIP-DG/0218/2025',
                    'specialty' => 'Dokter Gigi',
                ],
            ],
            [
                'username' => 'dokter_kia',
                'name' => 'dr. Lestari Handayani',
                'email' => 'dokter.kia@klinik.local',
                'phone' => '08111000005',
                'role' => 'dokter',
                'status' => 'active',
                'practitioner' => [
                    'type' => 'doctor',
                    'license_number' => '503/SIP-DU/0590/2025',
                    'specialty' => 'KIA & Umum',
                ],
            ],
            [
                'username' => 'perawat',
                'name' => 'Ns. Rina Marlina, S.Kep',
                'email' => 'perawat@klinik.local',
                'phone' => '08111000006',
                'role' => 'perawat',
                'status' => 'active',
                'practitioner' => [
                    'type' => 'nurse',
                    'license_number' => '503/SIPP/0881/2025',
                    'specialty' => 'Keperawatan Rawat Jalan',
                ],
            ],
            [
                'username' => 'perawat_2',
                'name' => 'Ns. Dimas Saputra, S.Kep',
                'email' => 'perawat2@klinik.local',
                'phone' => '08111000007',
                'role' => 'perawat',
                'status' => 'active',
                'practitioner' => [
                    'type' => 'nurse',
                    'license_number' => '503/SIPP/0912/2025',
                    'specialty' => 'Keperawatan Rawat Jalan',
                ],
            ],
            [
                'username' => 'farmasi',
                'name' => 'apt. Dewi Anggraini, S.Farm',
                'email' => 'farmasi@klinik.local',
                'phone' => '08111000008',
                'role' => 'farmasi',
                'status' => 'active',
                'practitioner' => [
                    'type' => 'pharmacist',
                    'license_number' => '503/SIPA/0344/2025',
                    'specialty' => 'Farmasi Klinis',
                ],
            ],
            [
                'username' => 'kasir',
                'name' => 'Budi Santoso',
                'email' => 'kasir@klinik.local',
                'phone' => '08111000009',
                'role' => 'kasir',
                'status' => 'active',
            ],
            [
                'username' => 'lab',
                'name' => 'Fajar Nugroho, A.Md.AK',
                'email' => 'lab@klinik.local',
                'phone' => '08111000010',
                'role' => 'laboratorium',
                'status' => 'active',
                'practitioner' => [
                    'type' => 'laboratory',
                    'license_number' => 'STR-ATLM-2025-0192',
                    'specialty' => 'Analis Kesehatan',
                ],
            ],
            [
                'username' => 'akuntan',
                'name' => 'Ratna Permata, S.E.',
                'email' => 'akuntan@klinik.local',
                'phone' => '08111000011',
                'role' => 'akuntan',
                'status' => 'active',
            ],
            [
                'username' => 'techsupport',
                'name' => 'Andi Setiawan',
                'email' => 'support@klinik.local',
                'phone' => '08111000012',
                'role' => 'technical_support',
                'status' => 'active',
            ],
            [
                'username' => 'staf_nonaktif',
                'name' => 'Rudi Hartono',
                'email' => 'rudi.nonaktif@klinik.local',
                'phone' => '08111000013',
                'role' => 'administrasi',
                'status' => 'inactive',
            ],
        ];

        $usersByUsername = [];
        $practitionersByUsername = [];

        foreach ($staffDefinitions as $row) {
            $user = User::query()->firstOrCreate(
                [
                    'clinic_id' => $clinic->id,
                    'username' => $row['username'],
                ],
                [
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                    'password' => Hash::make('password'),
                    'status' => $row['status'],
                    'email_verified_at' => now(),
                ],
            );

            $usersByUsername[$row['username']] = $user;
        }

        $owner = $usersByUsername['owner'];

        foreach ($staffDefinitions as $row) {
            $user = $usersByUsername[$row['username']];
            $role = $rolesBySlug->get($row['role']);

            if ($role && ! DB::table('user_roles')->where('user_id', $user->id)->exists()) {
                DB::table('user_roles')->insert([
                    'id' => (string) Str::uuid(),
                    'clinic_id' => $clinic->id,
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'assigned_by' => $owner->id,
                    'assigned_at' => now(),
                ]);
            }

            if (isset($row['practitioner'])) {
                $practitioner = Practitioner::query()->firstOrCreate(
                    ['user_id' => $user->id],
                    [
                        'clinic_id' => $clinic->id,
                        'practitioner_type' => $row['practitioner']['type'],
                        'license_number' => $row['practitioner']['license_number'],
                        'specialty' => $row['practitioner']['specialty'],
                        'is_active' => true,
                    ],
                );
                $practitionersByUsername[$row['username']] = $practitioner;
            }
        }

        $this->seedSchedules($clinic, $practitionersByUsername, $owner);
        $this->seedAdditionalServices($clinic);
        $this->seedSystemSettings($clinic, $owner);

        if (! HealthCheckLog::query()->where('clinic_id', $clinic->id)->exists()) {
            app(HealthCheckService::class)->runAndLog($clinic->id);
        }
    }

    /** @param array<string, Practitioner> $practitioners */
    private function seedSchedules(Clinic $clinic, array $practitioners, User $owner): void
    {
        $scheduleMap = [
            'dokter_umum' => [
                ['days' => [1, 2, 3, 4, 5], 'start' => '08:00:00', 'end' => '14:00:00', 'slot' => 15, 'quota' => 24],
                ['days' => [6], 'start' => '08:00:00', 'end' => '12:00:00', 'slot' => 15, 'quota' => 16],
            ],
            'dokter_gigi' => [
                ['days' => [1, 3, 5], 'start' => '09:00:00', 'end' => '15:00:00', 'slot' => 20, 'quota' => 15],
                ['days' => [6], 'start' => '09:00:00', 'end' => '13:00:00', 'slot' => 20, 'quota' => 10],
            ],
            'dokter_kia' => [
                ['days' => [2, 4, 6], 'start' => '08:30:00', 'end' => '13:30:00', 'slot' => 20, 'quota' => 15],
                ['days' => [1, 3], 'start' => '14:00:00', 'end' => '17:00:00', 'slot' => 20, 'quota' => 9],
            ],
        ];

        foreach ($scheduleMap as $username => $blocks) {
            $practitioner = $practitioners[$username] ?? null;
            if (! $practitioner) {
                continue;
            }

            foreach ($blocks as $block) {
                foreach ($block['days'] as $dayOfWeek) {
                    DoctorSchedule::query()->firstOrCreate(
                        [
                            'clinic_id' => $clinic->id,
                            'practitioner_id' => $practitioner->id,
                            'day_of_week' => $dayOfWeek,
                            'start_time' => $block['start'],
                        ],
                        [
                            'end_time' => $block['end'],
                            'slot_duration_min' => $block['slot'],
                            'quota' => $block['quota'],
                            'effective_from' => now()->startOfYear()->toDateString(),
                            'is_active' => true,
                        ],
                    );
                }
            }
        }

        if (ScheduleException::query()->where('clinic_id', $clinic->id)->exists()) {
            return;
        }

        if (isset($practitioners['dokter_gigi'])) {
            ScheduleException::query()->create([
                'clinic_id' => $clinic->id,
                'practitioner_id' => $practitioners['dokter_gigi']->id,
                'exception_date' => now()->addDays(5)->toDateString(),
                'exception_type' => 'unavailable',
                'reason' => 'Mengikuti seminar kedokteran gigi nasional',
                'created_by' => $owner->id,
            ]);
        }

        if (isset($practitioners['dokter_umum'])) {
            ScheduleException::query()->create([
                'clinic_id' => $clinic->id,
                'practitioner_id' => $practitioners['dokter_umum']->id,
                'exception_date' => now()->addDays(3)->toDateString(),
                'exception_type' => 'custom_hours',
                'start_time' => '08:00:00',
                'end_time' => '11:30:00',
                'reason' => 'Rapat koordinasi operasional bulanan klinik',
                'created_by' => $owner->id,
            ]);
        }
    }

    private function seedAdditionalServices(Clinic $clinic): void
    {
        $services = [
            [
                'service_code' => 'SRV-SCALING',
                'name' => 'Scaling & Pembersihan Karang Gigi',
                'category' => 'Tindakan Gigi',
                'description' => 'Pembersihan karang gigi supragingiva dan polishing.',
                'default_price' => 150000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-CABUT',
                'name' => 'Pencabutan Gigi Sederhana',
                'category' => 'Tindakan Gigi',
                'description' => 'Ekstraksi gigi tanpa komplikasi dengan anestesi lokal.',
                'default_price' => 175000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-TAMBAL',
                'name' => 'Penambalan Gigi Komposit',
                'category' => 'Tindakan Gigi',
                'description' => 'Restorasi karies gigi menggunakan resin komposit.',
                'default_price' => 200000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-ANC',
                'name' => 'Pemeriksaan Kehamilan (ANC)',
                'category' => 'KIA',
                'description' => 'Pemeriksaan antenatal rutin termasuk detak jantung janin.',
                'default_price' => 85000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-LUKA',
                'name' => 'Perawatan & Ganti Balutan Luka',
                'category' => 'Tindakan',
                'description' => 'Pembersihan luka steril dan penggantian perban.',
                'default_price' => 55000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-EKG',
                'name' => 'Pemeriksaan EKG 12 Lead',
                'category' => 'Diagnostik',
                'description' => 'Perekaman elektrokardiogram standar rawat jalan.',
                'default_price' => 95000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-GDS',
                'name' => 'Cek Gula Darah Sewaktu (Stik)',
                'category' => 'Diagnostik',
                'description' => 'Pemeriksaan glukosa darah kapiler cepat.',
                'default_price' => 25000,
                'is_billable' => true,
                'is_active' => true,
            ],
            [
                'service_code' => 'SRV-SURAT',
                'name' => 'Surat Keterangan Sehat',
                'category' => 'Administrasi',
                'description' => 'Penerbitan surat keterangan berbadan sehat dari dokter.',
                'default_price' => 30000,
                'is_billable' => true,
                'is_active' => true,
            ],
        ];

        foreach ($services as $row) {
            ServiceCatalog::query()->firstOrCreate(
                [
                    'clinic_id' => $clinic->id,
                    'service_code' => $row['service_code'],
                ],
                $row,
            );
        }
    }

    private function seedSystemSettings(Clinic $clinic, User $owner): void
    {
        $settings = [
            'clinic.operational_hours' => [
                'value' => ['weekday' => '08:00-17:00', 'saturday' => '08:00-13:00', 'sunday' => 'Tutup'],
                'description' => 'Jam operasional reguler klinik rawat jalan.',
            ],
            'queue.auto_reset_daily' => [
                'value' => ['enabled' => true],
                'description' => 'Nomor antrean dimulai ulang dari 01 setiap tanggal baru.',
            ],
            'pharmacy.expiry_warning_days' => [
                'value' => ['days' => 90],
                'description' => 'Batas hari peringatan kedaluwarsa batch obat pada FEFO.',
            ],
            'billing.default_tax_percent' => [
                'value' => ['rate' => 0, 'currency' => 'IDR'],
                'description' => 'Tarif pajak bawaan untuk tagihan layanan rawat jalan.',
            ],
        ];

        foreach ($settings as $key => $meta) {
            SystemSetting::query()->firstOrCreate(
                [
                    'clinic_id' => $clinic->id,
                    'setting_key' => $key,
                ],
                [
                    'setting_value' => $meta['value'],
                    'description' => $meta['description'],
                    'updated_by' => $owner->id,
                ],
            );
        }
    }
}
