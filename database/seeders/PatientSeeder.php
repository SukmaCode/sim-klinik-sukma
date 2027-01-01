<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Models\PatientAllergy;
use App\Modules\Patient\Models\PatientContact;
use App\Modules\Patient\Models\PatientIdentifier;
use App\Modules\Patient\Services\PatientService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;

class PatientSeeder extends Seeder
{
    public function run(): void
    {
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        $adminId = User::query()
            ->where('clinic_id', $clinic->id)
            ->where('username', 'admin')
            ->value('id')
            ?? User::query()->where('clinic_id', $clinic->id)->value('id');

        $nurseId = User::query()
            ->where('clinic_id', $clinic->id)
            ->where('username', 'perawat')
            ->value('id')
            ?? $adminId;

        $patientService = app(PatientService::class);

        $patients = [
            [
                'patient_number' => 'RM-202701-0001',
                'full_name' => 'Ahmad Hidayat',
                'preferred_name' => 'Pak Ahmad',
                'sex' => 'male',
                'date_of_birth' => '1974-03-18',
                'place_of_birth' => 'Bandung',
                'marital_status' => 'Menikah',
                'occupation' => 'Pegawai Swasta',
                'blood_type' => 'O+',
                'address' => 'Jl. Panglima Polim V No. 12',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12160',
                'nik' => '3174011803740001',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Ahmad Hidayat', 'value' => '081280010001', 'primary' => true],
                    ['type' => 'emergency_contact', 'name' => 'Sri Wahyuni', 'value' => '081280019001', 'relationship' => 'Istri'],
                ],
                'allergies' => [],
            ],
            [
                'patient_number' => 'RM-202701-0002',
                'full_name' => 'Dewi Kartika',
                'preferred_name' => 'Dewi',
                'sex' => 'female',
                'date_of_birth' => '1991-08-22',
                'place_of_birth' => 'Jakarta',
                'marital_status' => 'Menikah',
                'occupation' => 'Desainer Grafis',
                'blood_type' => 'A+',
                'address' => 'Jl. Radio Dalam Raya No. 27',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12140',
                'nik' => '3174026208910002',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Dewi Kartika', 'value' => '081280010002', 'primary' => true],
                    ['type' => 'email', 'name' => 'Dewi Kartika', 'value' => 'dewi.kartika@example.test'],
                    ['type' => 'emergency_contact', 'name' => 'Faisal Akbar', 'value' => '081280019002', 'relationship' => 'Suami'],
                ],
                'allergies' => [
                    ['allergen' => 'Makanan Laut (Udang)', 'reaction' => 'Gatal dan biduran ringan', 'severity' => 'mild', 'is_active' => true],
                ],
            ],
            [
                'patient_number' => 'RM-202701-0003',
                'full_name' => 'Rina Wulandari',
                'preferred_name' => 'Rina',
                'sex' => 'female',
                'date_of_birth' => '1996-11-05',
                'place_of_birth' => 'Yogyakarta',
                'marital_status' => 'Belum Menikah',
                'occupation' => 'Akuntan',
                'blood_type' => 'B+',
                'address' => 'Jl. Gandaria Tengah II No. 8',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12130',
                'nik' => '3174034511960003',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Rina Wulandari', 'value' => '081280010003', 'primary' => true],
                    ['type' => 'emergency_contact', 'name' => 'Endang Sulastri', 'value' => '081280019003', 'relationship' => 'Ibu'],
                ],
                'allergies' => [],
            ],
            [
                'patient_number' => 'RM-202701-0004',
                'full_name' => 'Hendri Kurniawan',
                'preferred_name' => 'Hendri',
                'sex' => 'male',
                'date_of_birth' => '1988-06-14',
                'place_of_birth' => 'Semarang',
                'marital_status' => 'Menikah',
                'occupation' => 'Wiraswasta',
                'blood_type' => 'AB+',
                'address' => 'Jl. Cinere Raya Blok C No. 19',
                'city' => 'Depok',
                'province' => 'Jawa Barat',
                'postal_code' => '16514',
                'nik' => '3174041406880004',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Hendri Kurniawan', 'value' => '081280010004', 'primary' => true],
                    ['type' => 'emergency_contact', 'name' => 'Lina Marlina', 'value' => '081280019004', 'relationship' => 'Istri'],
                ],
                'allergies' => [
                    ['allergen' => 'Aspirin / NSAID', 'reaction' => 'Nyeri lambung berat dan mual', 'severity' => 'moderate', 'is_active' => true],
                ],
            ],
            [
                'patient_number' => 'RM-202701-0005',
                'full_name' => 'Hj. Nurhayati',
                'preferred_name' => 'Bu Nur',
                'sex' => 'female',
                'date_of_birth' => '1958-01-29',
                'place_of_birth' => 'Bogor',
                'marital_status' => 'Cerai Mati',
                'occupation' => 'Pensiunan',
                'blood_type' => 'O+',
                'address' => 'Jl. Wijaya IX No. 4',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12160',
                'nik' => '3174056901580005',
                'notes' => 'Pasien lansia prioritas, hindari antibiotik golongan beta-laktam.',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Hj. Nurhayati', 'value' => '081280010005', 'primary' => true],
                    ['type' => 'emergency_contact', 'name' => 'Ilham Ramadhan', 'value' => '081280019005', 'relationship' => 'Anak'],
                ],
                'allergies' => [
                    ['allergen' => 'Penisilin', 'reaction' => 'Ruam menyeluruh dan sesak napas', 'severity' => 'severe', 'is_active' => true],
                    ['allergen' => 'Sulfonamida', 'reaction' => 'Gatal dan pembengkakan bibir', 'severity' => 'moderate', 'is_active' => true],
                ],
            ],
            [
                'patient_number' => 'RM-202701-0006',
                'full_name' => 'Bima Pratama',
                'preferred_name' => 'Bima',
                'sex' => 'male',
                'date_of_birth' => '1999-09-12',
                'place_of_birth' => 'Tangerang',
                'marital_status' => 'Belum Menikah',
                'occupation' => 'Programmer',
                'blood_type' => 'A+',
                'address' => 'Jl. Bintaro Utama Sektor 5 No. 31',
                'city' => 'Tangerang Selatan',
                'province' => 'Banten',
                'postal_code' => '15222',
                'nik' => '3174061209990006',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Bima Pratama', 'value' => '081280010006', 'primary' => true],
                    ['type' => 'email', 'name' => 'Bima Pratama', 'value' => 'bima.pratama@example.test'],
                ],
                'allergies' => [],
            ],
            [
                'patient_number' => 'RM-202701-0007',
                'full_name' => 'Sari Melati',
                'preferred_name' => 'Sari',
                'sex' => 'female',
                'date_of_birth' => '1994-04-03',
                'place_of_birth' => 'Surabaya',
                'marital_status' => 'Menikah',
                'occupation' => 'Guru',
                'blood_type' => 'B+',
                'address' => 'Jl. Kemang Utara IV No. 15',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12730',
                'nik' => '3174074304940007',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Sari Melati', 'value' => '081280010007', 'primary' => true],
                    ['type' => 'emergency_contact', 'name' => 'Bagus Nugraha', 'value' => '081280019007', 'relationship' => 'Suami'],
                ],
                'allergies' => [],
            ],
            [
                'patient_number' => 'RM-202701-0008',
                'full_name' => 'Putri Ayu Lestari',
                'preferred_name' => 'Putri',
                'sex' => 'female',
                'date_of_birth' => '1995-12-19',
                'place_of_birth' => 'Jakarta',
                'marital_status' => 'Menikah',
                'occupation' => 'Ibu Rumah Tangga',
                'blood_type' => 'O+',
                'address' => 'Jl. Cipete Raya No. 62',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12410',
                'nik' => '3174085912950008',
                'notes' => 'Pasien kontrol rutin KIA (G1P0A0, kehamilan trimester 2).',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Putri Ayu Lestari', 'value' => '081280010008', 'primary' => true],
                    ['type' => 'emergency_contact', 'name' => 'Reza Mahendra', 'value' => '081280019008', 'relationship' => 'Suami'],
                ],
                'allergies' => [],
            ],
            [
                'patient_number' => 'RM-202701-0009',
                'full_name' => 'Agus Salim',
                'preferred_name' => 'Pak Agus',
                'sex' => 'male',
                'date_of_birth' => '1982-07-25',
                'place_of_birth' => 'Padang',
                'marital_status' => 'Menikah',
                'occupation' => 'Pedagang',
                'blood_type' => 'A+',
                'address' => 'Jl. Kalibata Tengah No. 11',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12740',
                'nik' => '3174092507820009',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Agus Salim', 'value' => '081280010009', 'primary' => true],
                    ['type' => 'emergency_contact', 'name' => 'Murniati', 'value' => '081280019009', 'relationship' => 'Istri'],
                ],
                'allergies' => [
                    ['allergen' => 'Debu Rumah', 'reaction' => 'Bersin dan hidung tersumbat', 'severity' => 'mild', 'is_active' => true],
                    ['allergen' => 'Amoxicillin', 'reaction' => 'Riwayat ruam lama (tidak muncul saat uji ulang)', 'severity' => 'moderate', 'is_active' => false],
                ],
            ],
            [
                'patient_number' => 'RM-202701-0010',
                'full_name' => 'Yuniarti',
                'preferred_name' => 'Yuni',
                'sex' => 'female',
                'date_of_birth' => '1986-02-11',
                'place_of_birth' => 'Solo',
                'marital_status' => 'Menikah',
                'occupation' => 'Karyawan BUMN',
                'blood_type' => 'B+',
                'address' => 'Jl. Tebet Barat Dalam IV No. 23',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12810',
                'nik' => '3174105102860010',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Yuniarti', 'value' => '081280010010', 'primary' => true],
                ],
                'allergies' => [],
            ],
            [
                'patient_number' => 'RM-202701-0011',
                'full_name' => 'Rafi Alfarizi',
                'preferred_name' => 'Rafi',
                'sex' => 'male',
                'date_of_birth' => '2024-09-04',
                'place_of_birth' => 'Jakarta',
                'marital_status' => 'Belum Menikah',
                'occupation' => 'Balita',
                'blood_type' => 'O+',
                'address' => 'Jl. Petogogan II No. 9',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12160',
                'nik' => null,
                'notes' => 'Pasien anak, kartu identitas anak (NIK) belum diserahkan orang tua.',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Nadia (Ibu Rafi)', 'value' => '081280010011', 'primary' => true],
                    ['type' => 'emergency_contact', 'name' => 'Nadia Pratiwi', 'value' => '081280010011', 'relationship' => 'Ibu'],
                ],
                'allergies' => [],
            ],
            [
                'patient_number' => 'RM-202701-0012',
                'full_name' => 'Darmawan Saputra',
                'preferred_name' => 'Darmawan',
                'sex' => 'male',
                'date_of_birth' => '1979-10-08',
                'place_of_birth' => 'Palembang',
                'marital_status' => 'Menikah',
                'occupation' => 'Pengemudi',
                'blood_type' => 'A+',
                'address' => 'Jl. Mampang Prapatan VII No. 34',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12790',
                'nik' => null,
                'notes' => 'Pendaftaran cepat tanpa KTP, lengkapi NIK pada kunjungan berikutnya.',
                'contacts' => [
                    ['type' => 'phone', 'name' => 'Darmawan Saputra', 'value' => '081280010012', 'primary' => true],
                ],
                'allergies' => [],
            ],
        ];

        foreach ($patients as $row) {
            $patient = Patient::query()->firstOrCreate(
                [
                    'clinic_id' => $clinic->id,
                    'patient_number' => $row['patient_number'],
                ],
                [
                    'full_name' => $row['full_name'],
                    'preferred_name' => $row['preferred_name'] ?? null,
                    'sex' => $row['sex'],
                    'date_of_birth' => $row['date_of_birth'],
                    'place_of_birth' => $row['place_of_birth'] ?? null,
                    'marital_status' => $row['marital_status'] ?? null,
                    'occupation' => $row['occupation'] ?? null,
                    'blood_type' => $row['blood_type'] ?? null,
                    'address' => $row['address'] ?? null,
                    'city' => $row['city'] ?? null,
                    'province' => $row['province'] ?? null,
                    'postal_code' => $row['postal_code'] ?? null,
                    'status' => 'active',
                    'notes' => $row['notes'] ?? null,
                    'created_by' => $adminId,
                    'updated_by' => $adminId,
                ],
            );

            if (! empty($row['nik'])) {
                $nikExists = PatientIdentifier::query()
                    ->where('clinic_id', $clinic->id)
                    ->where('patient_id', $patient->id)
                    ->where('identifier_type', 'nik')
                    ->exists();

                if (! $nikExists) {
                    PatientIdentifier::query()->create([
                        'clinic_id' => $clinic->id,
                        'patient_id' => $patient->id,
                        'identifier_type' => 'nik',
                        'identifier_hash' => $patientService->hashIdentifier($row['nik']),
                        'identifier_value_encrypted' => Crypt::encryptString($row['nik']),
                        'is_primary' => true,
                        'verified_at' => now(),
                    ]);
                }
            }

            foreach ($row['contacts'] as $contact) {
                $exists = PatientContact::query()
                    ->where('patient_id', $patient->id)
                    ->where('contact_type', $contact['type'])
                    ->where('contact_value', $contact['value'])
                    ->exists();

                if (! $exists) {
                    PatientContact::query()->create([
                        'clinic_id' => $clinic->id,
                        'patient_id' => $patient->id,
                        'contact_type' => $contact['type'],
                        'contact_name' => $contact['name'] ?? null,
                        'contact_value' => $contact['value'],
                        'relationship' => $contact['relationship'] ?? null,
                        'is_primary' => (bool) ($contact['primary'] ?? false),
                    ]);
                }
            }

            foreach ($row['allergies'] as $allergy) {
                $exists = PatientAllergy::query()
                    ->where('patient_id', $patient->id)
                    ->where('allergen', $allergy['allergen'])
                    ->exists();

                if (! $exists) {
                    PatientAllergy::query()->create([
                        'clinic_id' => $clinic->id,
                        'patient_id' => $patient->id,
                        'allergen' => $allergy['allergen'],
                        'reaction' => $allergy['reaction'],
                        'severity' => $allergy['severity'],
                        'recorded_by' => $nurseId,
                        'recorded_at' => now()->subDays(14),
                        'is_active' => $allergy['is_active'],
                    ]);
                }
            }
        }
    }
}
