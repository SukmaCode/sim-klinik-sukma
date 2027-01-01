<?php

namespace Database\Seeders;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Audit\Models\ActivityLog;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Billing\Models\ReceiptPrintLog;
use App\Modules\Billing\Models\Refund;
use App\Modules\Clinic\Models\Practitioner;
use App\Modules\Clinic\Models\ServiceCatalog;
use App\Modules\MedicalRecord\Models\ClinicalAction;
use App\Modules\MedicalRecord\Models\Diagnosis;
use App\Modules\MedicalRecord\Models\MedicalRecord;
use App\Modules\MedicalRecord\Models\MedicalRecordAccessLog;
use App\Modules\MedicalRecord\Models\MedicalRecordAmendment;
use App\Modules\MedicalRecord\Models\VitalSign;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Models\Dispensing;
use App\Modules\Pharmacy\Models\DispensingItem;
use App\Modules\Pharmacy\Models\Medicine;
use App\Modules\Pharmacy\Models\MedicineBatch;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use App\Modules\Pharmacy\Models\StockMovement;
use App\Modules\Visit\Models\Appointment;
use App\Modules\Visit\Models\QueueCall;
use App\Modules\Visit\Models\QueueEntry;
use App\Modules\Visit\Models\QueueType;
use App\Modules\Visit\Models\Visit;
use App\Modules\Visit\Models\VisitService;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OutpatientDemoSeeder extends Seeder
{
    public function run(): void
    {
        $clinic = Clinic::query()->where('clinic_code', 'KLINIK-UTAMA')->firstOrFail();

        // Idempotent guard: hindari duplikasi transaksi, pemotongan stok ulang, atau benturan trigger append-only.
        if (Visit::query()->where('clinic_id', $clinic->id)->exists()) {
            return;
        }

        $users = User::query()
            ->where('clinic_id', $clinic->id)
            ->get()
            ->keyBy('username');

        $practitioners = Practitioner::query()
            ->where('clinic_id', $clinic->id)
            ->with('user:id,username')
            ->get()
            ->keyBy(fn (Practitioner $p) => $p->user?->username);

        $patients = Patient::query()
            ->where('clinic_id', $clinic->id)
            ->get()
            ->keyBy('patient_number');

        $services = ServiceCatalog::query()
            ->where('clinic_id', $clinic->id)
            ->get()
            ->keyBy('service_code');

        $queueTypes = QueueType::query()
            ->where('clinic_id', $clinic->id)
            ->get()
            ->keyBy('code');

        $medicines = Medicine::query()
            ->where('clinic_id', $clinic->id)
            ->get()
            ->keyBy('medicine_code');

        $methods = PaymentMethod::query()
            ->where('clinic_id', $clinic->id)
            ->get()
            ->keyBy('code');

        $owner = $users->get('owner');
        $admin = $users->get('admin') ?? $owner;
        $drUmum = $users->get('dokter_umum') ?? $owner;
        $drGigi = $users->get('dokter_gigi') ?? $drUmum;
        $drKia = $users->get('dokter_kia') ?? $drUmum;
        $nurse = $users->get('perawat') ?? $owner;
        $pharmacist = $users->get('farmasi') ?? $owner;
        $cashier = $users->get('kasir') ?? $owner;

        $pDrUmum = $practitioners->get('dokter_umum');
        $pDrGigi = $practitioners->get('dokter_gigi');
        $pDrKia = $practitioners->get('dokter_kia');

        DB::transaction(function () use (
            $clinic,
            $owner,
            $admin,
            $drUmum,
            $drGigi,
            $drKia,
            $nurse,
            $pharmacist,
            $cashier,
            $pDrUmum,
            $pDrGigi,
            $pDrKia,
            $patients,
            $services,
            $queueTypes,
            $medicines,
            $methods,
        ): void {
            $today = now();
            $yesterday = now()->subDay();
            $twoDaysAgo = now()->subDays(2);
            $twoWeeksAgo = now()->subDays(14);

            $todayShiftId = $this->seedCashierShifts($clinic, $cashier, $owner, $yesterday, $today);

            // ================================================================
            // 1. RIWAYAT 14 HARI LALU — Completed (Poli Umum, Ahmad Hidayat)
            //    Agar lembar RME kunjungan hari ini menampilkan riwayat sebelumnya.
            // ================================================================
            $v1Time = $twoWeeksAgo->copy()->setTime(9, 10);
            $v1 = $this->createVisit($clinic, "VIS-{$twoWeeksAgo->format('Ymd')}-0001", $patients['RM-202701-0001'], $pDrUmum, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Pusing ringan dan tengkuk terasa tegang sejak 3 hari',
                'status' => 'completed',
                'registered_at' => $v1Time,
                'started_at' => $v1Time->copy()->addMinutes(12),
                'completed_at' => $v1Time->copy()->addMinutes(45),
                'actor_id' => $admin->id,
            ]);
            $v1Srv = $this->addVisitService($clinic, $v1, $services['SRV-UMUM'], $pDrUmum?->id, $admin->id, 'completed', $v1Time->copy()->addMinutes(20));
            $this->addVitals($clinic, $v1, $nurse, $v1Time->copy()->addMinutes(8), 146, 92, 82, 18, 36.6, 98, 74, 170, 2);
            $v1Rme = $this->createSignedDoctorNote($clinic, $v1, $drUmum, $v1Time->copy()->addMinutes(25), [
                'subjective' => 'Pasien mengeluh kepala pusing dan tengkuk tegang 3 hari terakhir. Riwayat tekanan darah tinggi sebelumnya.',
                'objective' => 'KU baik, TD 146/92 mmHg, Nadi 82x/menit, suhu 36.6 C, bunyi jantung reguler.',
                'assessment' => 'Hipertensi esensial derajat I',
                'plan' => 'Mulai terapi Amlodipine 5 mg 1x1 pagi, diet rendah garam, kontrol ulang 2 minggu.',
            ], [
                ['code' => 'I10', 'name' => 'Hipertensi esensial (primer)', 'type' => 'primary'],
            ]);
            $v1DispItems = $this->createDispensedPrescription($clinic, $v1, $drUmum, $pharmacist, "RX-{$twoWeeksAgo->format('Ymd')}-0001", "DSP-{$twoWeeksAgo->format('Ymd')}-0001", $v1Time->copy()->addMinutes(30), [
                ['medicine' => $medicines['OBT-AML-5'], 'qty' => 30, 'dosage' => '1 tablet', 'frequency' => '1 x 1 pagi', 'duration' => '30 hari', 'instructions' => 'Diminum rutin setiap pagi sesudah sarapan'],
            ]);
            $v1Inv = $this->createInvoiceWithItems($clinic, $v1, $cashier, "INV-{$twoWeeksAgo->format('Ymd')}-0001", [$v1Srv], $v1DispItems, 0, $v1Time->copy()->addMinutes(38));
            $this->recordPaymentWithReceipt($clinic, $v1Inv, $methods['TRANSFER'], $cashier, "PAY-{$twoWeeksAgo->format('Ymd')}-0001", "RCP-{$twoWeeksAgo->format('Ymd')}-0001", $v1Inv->total_amount, $v1Time->copy()->addMinutes(42), null, 'Transfer BCA a.n. Ahmad Hidayat');

            // ================================================================
            // 2. RIWAYAT 2 HARI LALU — Completed + RME Amendment v2 + Split Payment + Reprint
            // ================================================================
            $v2Time = $twoDaysAgo->copy()->setTime(10, 15);
            $v2 = $this->createVisit($clinic, "VIS-{$twoDaysAgo->format('Ymd')}-0001", $patients['RM-202701-0002'], $pDrGigi, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Gusi mudah berdarah saat menyikat gigi dan karang gigi menumpuk',
                'status' => 'completed',
                'registered_at' => $v2Time,
                'started_at' => $v2Time->copy()->addMinutes(10),
                'completed_at' => $v2Time->copy()->addMinutes(65),
                'actor_id' => $admin->id,
            ]);
            $v2Srv1 = $this->addVisitService($clinic, $v2, $services['SRV-GIGI'], $pDrGigi?->id, $admin->id, 'completed', $v2Time->copy()->addMinutes(15));
            $v2Srv2 = $this->addVisitService($clinic, $v2, $services['SRV-SCALING'], $pDrGigi?->id, $drGigi->id, 'completed', $v2Time->copy()->addMinutes(35), 'Scaling rahang atas & bawah');
            $this->addVitals($clinic, $v2, $nurse, $v2Time->copy()->addMinutes(6), 114, 74, 76, 18, 36.5, 99, 54, 160, 1);
            $v2Rme = $this->createSignedDoctorNote($clinic, $v2, $drGigi, $v2Time->copy()->addMinutes(45), [
                'subjective' => 'Gusi berdarah saat sikat gigi sejak 1 bulan, tidak ada nyeri berdenyut.',
                'objective' => 'Kalkulus supragingiva regio anterior bawah dan posterior atas, gingiva hiperemis ringan.',
                'assessment' => 'Gingivitis kronis et causa kalkulus',
                'plan' => 'Dilakukan scaling ultrasonik penuh dan edukasi teknik menyikat gigi.',
            ], [
                ['code' => 'K05.1', 'name' => 'Gingivitis kronis', 'type' => 'primary'],
            ], [
                ['name' => 'Scaling supragingiva & polishing', 'practitioner_id' => $pDrGigi?->id, 'notes' => 'Rahang atas dan bawah'],
            ]);
            MedicalRecordAmendment::query()->create([
                'medical_record_id' => $v2Rme->id,
                'version_number' => 2,
                'reason' => 'Menambahkan anjuran kontrol berkala 6 bulan dan obat kumur antiseptik',
                'previous_content' => [
                    'subjective' => $v2Rme->subjective,
                    'objective' => $v2Rme->objective,
                    'assessment' => $v2Rme->assessment,
                    'plan' => $v2Rme->plan,
                    'notes' => $v2Rme->notes,
                ],
                'amended_content' => [
                    'subjective' => $v2Rme->subjective,
                    'objective' => $v2Rme->objective,
                    'assessment' => $v2Rme->assessment,
                    'plan' => 'Dilakukan scaling ultrasonik penuh, edukasi teknik menyikat gigi, obat kumur antiseptik 2x/hari selama 5 hari, kontrol rutin 6 bulan.',
                    'notes' => $v2Rme->notes,
                ],
                'amended_by' => $drGigi->id,
                'amended_at' => $v2Time->copy()->addMinutes(50),
            ]);
            $v2DispItems = $this->createDispensedPrescription($clinic, $v2, $drGigi, $pharmacist, "RX-{$twoDaysAgo->format('Ymd')}-0001", "DSP-{$twoDaysAgo->format('Ymd')}-0001", $v2Time->copy()->addMinutes(52), [
                ['medicine' => $medicines['OBT-ASMEF-500'], 'qty' => 10, 'dosage' => '1 tablet', 'frequency' => '3 x 1 bila nyeri', 'duration' => '3 hari', 'instructions' => 'Diminum sesudah makan bila ngilu'],
            ]);
            $v2Inv = $this->createInvoiceWithItems($clinic, $v2, $cashier, "INV-{$twoDaysAgo->format('Ymd')}-0001", [$v2Srv1, $v2Srv2], $v2DispItems, 15000, $v2Time->copy()->addMinutes(56), 'Diskon paket scaling pasien umum');
            $v2Pay1 = $this->recordPaymentWithReceipt($clinic, $v2Inv, $methods['CASH'], $cashier, "PAY-{$twoDaysAgo->format('Ymd')}-0001", "RCP-{$twoDaysAgo->format('Ymd')}-0001", 125000, $v2Time->copy()->addMinutes(60), null, 'Pembayaran tunai sebagian', true);
            $this->recordPaymentWithReceipt($clinic, $v2Inv, $methods['TRANSFER'], $cashier, "PAY-{$twoDaysAgo->format('Ymd')}-0002", "RCP-{$twoDaysAgo->format('Ymd')}-0002", 100000, $v2Time->copy()->addMinutes(62), null, 'Pelunasan via transfer bank');

            // ================================================================
            // 3. KEMARIN — Void Invoice + Refunded Payment + Open Invoice
            // ================================================================
            $v3Time = $yesterday->copy()->setTime(11, 0);
            $v3 = $this->createVisit($clinic, "VIS-{$yesterday->format('Ymd')}-0001", $patients['RM-202701-0009'], $pDrUmum, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Cek gula darah rutin dan badan mudah lelah',
                'status' => 'ready_to_close',
                'registered_at' => $v3Time,
                'started_at' => $v3Time->copy()->addMinutes(10),
                'actor_id' => $admin->id,
            ]);
            $v3Srv1 = $this->addVisitService($clinic, $v3, $services['SRV-UMUM'], $pDrUmum?->id, $admin->id, 'completed', $v3Time->copy()->addMinutes(15));
            $v3Srv2 = $this->addVisitService($clinic, $v3, $services['SRV-GDS'], $pDrUmum?->id, $drUmum->id, 'completed', $v3Time->copy()->addMinutes(18), 'GDS 188 mg/dL');
            $this->addVitals($clinic, $v3, $nurse, $v3Time->copy()->addMinutes(7), 128, 82, 78, 18, 36.7, 98, 72, 168, 0);
            $this->createSignedDoctorNote($clinic, $v3, $drUmum, $v3Time->copy()->addMinutes(25), [
                'subjective' => 'Kontrol gula darah berkala, sering haus pada malam hari.',
                'objective' => 'KU baik, GDS 188 mg/dL, TD 128/82 mmHg.',
                'assessment' => 'Diabetes melitus tipe 2 tanpa komplikasi',
                'plan' => 'Lanjutkan Metformin 500 mg 2x1, edukasi diet rendah indeks glikemik, cek GDP bulan depan.',
            ], [
                ['code' => 'E11.9', 'name' => 'Diabetes melitus tipe 2 tanpa komplikasi', 'type' => 'primary'],
            ]);
            $v3DispItems = $this->createDispensedPrescription($clinic, $v3, $drUmum, $pharmacist, "RX-{$yesterday->format('Ymd')}-0001", "DSP-{$yesterday->format('Ymd')}-0001", $v3Time->copy()->addMinutes(32), [
                ['medicine' => $medicines['OBT-MET-500'], 'qty' => 20, 'dosage' => '1 tablet', 'frequency' => '2 x 1', 'duration' => '10 hari', 'instructions' => 'Diminum bersama atau segera sesudah makan'],
            ]);
            // Invoice 1 di-void oleh Owner karena salah input diskon
            $v3VoidInv = $this->createInvoiceWithItems($clinic, $v3, $cashier, "INV-{$yesterday->format('Ymd')}-0001", [$v3Srv1], [], 10000, $v3Time->copy()->addMinutes(36));
            $v3VoidInv->forceFill([
                'status' => 'void',
                'voided_by' => $owner->id,
                'voided_at' => $v3Time->copy()->addMinutes(40),
                'void_reason' => 'Invoice diterbitkan sebelum obat farmasi masuk tagihan',
                'balance_due' => 0,
            ])->save();
            // Invoice 2 (gabungan lengkap) — pernah dibayar & direfund penuh, kini kembali status open
            $v3OpenInv = $this->createInvoiceWithItems($clinic, $v3, $cashier, "INV-{$yesterday->format('Ymd')}-0002", [$v3Srv1, $v3Srv2], $v3DispItems, 0, $v3Time->copy()->addMinutes(45));
            $v3RefundedPay = $this->recordPaymentWithReceipt($clinic, $v3OpenInv, $methods['TRANSFER'], $cashier, "PAY-{$yesterday->format('Ymd')}-0001", "RCP-{$yesterday->format('Ymd')}-0001", $v3OpenInv->total_amount, $v3Time->copy()->addMinutes(48), null, 'Transfer bank keliru nominal pengirim');
            Refund::query()->create([
                'clinic_id' => $clinic->id,
                'payment_id' => $v3RefundedPay->id,
                'refund_number' => "RFD-{$yesterday->format('Ymd')}-0001",
                'amount' => $v3RefundedPay->amount,
                'status' => 'succeeded',
                'reason' => 'Pengembalian dana transfer salah rekening pengirim, pasien akan melunasi tunai',
                'requested_by' => $owner->id,
                'approved_by' => $owner->id,
                'processed_at' => $v3Time->copy()->addMinutes(55),
                'provider_response' => [],
            ]);
            $v3RefundedPay->forceFill(['status' => 'refunded'])->save();
            $v3OpenInv->forceFill([
                'status' => 'open',
                'amount_paid' => 0,
                'balance_due' => $v3OpenInv->total_amount,
            ])->save();

            // ================================================================
            // 4. HARI INI (A-01) — Completed (Ahmad Hidayat, Kontrol Hipertensi)
            // ================================================================
            $t4 = $today->copy()->setTime(8, 15);
            $v4 = $this->createVisit($clinic, "VIS-{$today->format('Ymd')}-0001", $patients['RM-202701-0001'], $pDrUmum, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Kontrol rutin tekanan darah dan evaluasi hasil terapi 2 minggu',
                'status' => 'completed',
                'registered_at' => $t4,
                'started_at' => $t4->copy()->addMinutes(10),
                'completed_at' => $t4->copy()->addMinutes(45),
                'actor_id' => $admin->id,
            ]);
            $this->createQueueWithCalls($clinic, $queueTypes['A'], $v4, $today, 1, 'completed', 0, $admin, $t4, ['call', 'start', 'complete']);
            $v4Srv1 = $this->addVisitService($clinic, $v4, $services['SRV-UMUM'], $pDrUmum?->id, $admin->id, 'completed', $t4->copy()->addMinutes(15));
            $v4Srv2 = $this->addVisitService($clinic, $v4, $services['SRV-EKG'], $pDrUmum?->id, $drUmum->id, 'completed', $t4->copy()->addMinutes(22), 'EKG kontrol hipertensi');
            $this->addVitals($clinic, $v4, $nurse, $t4->copy()->addMinutes(6), 132, 84, 76, 18, 36.5, 99, 73.5, 170, 0);
            $this->createSignedDoctorNote($clinic, $v4, $drUmum, $t4->copy()->addMinutes(28), [
                'subjective' => 'Pasien kontrol rutin setelah 2 minggu minum Amlodipine 5 mg. Keluhan pusing sudah hilang.',
                'objective' => 'KU baik, TD 132/84 mmHg (membaik dari 146/92), EKG irama sinus normal tanpa tanda iskemia.',
                'assessment' => 'Hipertensi esensial terkontrol baik',
                'plan' => 'Lanjutkan Amlodipine 5 mg 1x1, pertahankan diet rendah garam dan olahraga ringan, kontrol 1 bulan.',
            ], [
                ['code' => 'I10', 'name' => 'Hipertensi esensial (primer)', 'type' => 'primary'],
            ], [
                ['name' => 'Perekaman EKG 12 Lead', 'practitioner_id' => $pDrUmum?->id, 'notes' => 'Irama sinus normal'],
            ]);
            $v4DispItems = $this->createDispensedPrescription($clinic, $v4, $drUmum, $pharmacist, "RX-{$today->format('Ymd')}-0001", "DSP-{$today->format('Ymd')}-0001", $t4->copy()->addMinutes(35), [
                ['medicine' => $medicines['OBT-AML-5'], 'qty' => 30, 'dosage' => '1 tablet', 'frequency' => '1 x 1 pagi', 'duration' => '30 hari', 'instructions' => 'Lanjutkan rutin tiap pagi'],
            ]);
            $v4Inv = $this->createInvoiceWithItems($clinic, $v4, $cashier, "INV-{$today->format('Ymd')}-0001", [$v4Srv1, $v4Srv2], $v4DispItems, 0, $t4->copy()->addMinutes(40));
            $this->recordPaymentWithReceipt($clinic, $v4Inv, $methods['CASH'], $cashier, "PAY-{$today->format('Ymd')}-0001", "RCP-{$today->format('Ymd')}-0001", $v4Inv->total_amount, $t4->copy()->addMinutes(43), $todayShiftId, 'Pembayaran tunai lunas');

            // ================================================================
            // 5. HARI INI (A-02) — ready_to_close dengan Invoice partially_paid
            // ================================================================
            $t5 = $today->copy()->setTime(8, 35);
            $v5 = $this->createVisit($clinic, "VIS-{$today->format('Ymd')}-0002", $patients['RM-202701-0003'], $pDrUmum, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Batuk berdahak, demam ringan, dan pilek sejak 2 hari',
                'status' => 'ready_to_close',
                'registered_at' => $t5,
                'started_at' => $t5->copy()->addMinutes(12),
                'actor_id' => $admin->id,
            ]);
            $this->createQueueWithCalls($clinic, $queueTypes['A'], $v5, $today, 2, 'completed', 0, $admin, $t5, ['call', 'start', 'complete']);
            $v5Srv = $this->addVisitService($clinic, $v5, $services['SRV-UMUM'], $pDrUmum?->id, $admin->id, 'completed', $t5->copy()->addMinutes(18));
            $this->addVitals($clinic, $v5, $nurse, $t5->copy()->addMinutes(8), 112, 72, 86, 20, 37.9, 98, 52, 158, 2);
            $this->createSignedDoctorNote($clinic, $v5, $drUmum, $t5->copy()->addMinutes(24), [
                'subjective' => 'Demam ringan, batuk berdahak putih, dan pilek sejak 2 hari lalu. Tidak sesak napas.',
                'objective' => 'Suhu 37.9 C, faring sedikit hiperemis, auskultasi paru vesikuler tanpa ronki/wheezing.',
                'assessment' => 'Infeksi saluran napas atas akut (ISPA)',
                'plan' => 'Terapi simptomatik Paracetamol dan sirup batuk, istirahat cukup dan perbanyak air hangat.',
            ], [
                ['code' => 'J06.9', 'name' => 'Infeksi saluran napas atas akut, tidak spesifik', 'type' => 'primary'],
            ]);
            $v5DispItems = $this->createDispensedPrescription($clinic, $v5, $drUmum, $pharmacist, "RX-{$today->format('Ymd')}-0002", "DSP-{$today->format('Ymd')}-0002", $t5->copy()->addMinutes(32), [
                ['medicine' => $medicines['OBT-PCM-500'], 'qty' => 10, 'dosage' => '1 tablet', 'frequency' => '3 x 1 bila demam', 'duration' => '3 hari', 'instructions' => 'Sesudah makan'],
                ['medicine' => $medicines['OBT-OBH-100'], 'qty' => 1, 'dosage' => '15 ml', 'frequency' => '3 x 1 sendok takar', 'duration' => '5 hari', 'instructions' => 'Kocok dahulu sebelum diminum'],
            ]);
            $v5Inv = $this->createInvoiceWithItems($clinic, $v5, $cashier, "INV-{$today->format('Ymd')}-0002", [$v5Srv], $v5DispItems, 0, $t5->copy()->addMinutes(36));
            $this->recordPaymentWithReceipt($clinic, $v5Inv, $methods['CASH'], $cashier, "PAY-{$today->format('Ymd')}-0002", "RCP-{$today->format('Ymd')}-0002", 50000, $t5->copy()->addMinutes(39), $todayShiftId, 'Uang muka tunai, sisa akan ditransfer');

            // ================================================================
            // 6. HARI INI (A-03) — ready_to_close BELUM DITAGIH (siap Buat Invoice)
            // ================================================================
            $t6 = $today->copy()->setTime(9, 5);
            $v6 = $this->createVisit($clinic, "VIS-{$today->format('Ymd')}-0003", $patients['RM-202701-0004'], $pDrUmum, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Nyeri ulu hati perih disertai mual setelah telat makan',
                'status' => 'ready_to_close',
                'registered_at' => $t6,
                'started_at' => $t6->copy()->addMinutes(10),
                'actor_id' => $admin->id,
            ]);
            $this->createQueueWithCalls($clinic, $queueTypes['A'], $v6, $today, 3, 'completed', 0, $admin, $t6, ['call', 'start', 'complete']);
            $this->addVisitService($clinic, $v6, $services['SRV-UMUM'], $pDrUmum?->id, $admin->id, 'completed', $t6->copy()->addMinutes(15));
            $this->addVisitService($clinic, $v6, $services['SRV-TIND-01'], $pDrUmum?->id, $drUmum->id, 'completed', $t6->copy()->addMinutes(20), 'Observasi nyeri epigastrium');
            $this->addVitals($clinic, $v6, $nurse, $t6->copy()->addMinutes(6), 122, 78, 80, 18, 36.7, 99, 68, 172, 4);
            $this->createSignedDoctorNote($clinic, $v6, $drUmum, $t6->copy()->addMinutes(25), [
                'subjective' => 'Nyeri ulu hati perih sejak semalam, mual tanpa muntah. Riwayat alergi NSAID/Aspirin.',
                'objective' => 'Nyeri tekan epigastrium (+), bising usus normal, tidak ada tanda perdarahan saluran cerna.',
                'assessment' => 'Gastritis akut',
                'plan' => 'Omeprazole 20 mg 2x1 sebelum makan, hindari makanan pedas/asam/kopi serta obat NSAID.',
            ], [
                ['code' => 'K29.7', 'name' => 'Gastritis, tidak spesifik', 'type' => 'primary'],
            ], [
                ['name' => 'Observasi nyeri epigastrium', 'practitioner_id' => $pDrUmum?->id, 'notes' => 'Pasien membaik setelah observasi 15 menit'],
            ]);
            // Dispensing 10 kapsul Omeprazole membuat stok OBT-OMP-20 turun dari 25 -> 15 (di bawah minimum_stock 20)
            $this->createDispensedPrescription($clinic, $v6, $drUmum, $pharmacist, "RX-{$today->format('Ymd')}-0003", "DSP-{$today->format('Ymd')}-0003", $t6->copy()->addMinutes(32), [
                ['medicine' => $medicines['OBT-OMP-20'], 'qty' => 10, 'dosage' => '1 kapsul', 'frequency' => '2 x 1', 'duration' => '5 hari', 'instructions' => 'Diminum 30 menit sebelum makan'],
            ]);

            // ================================================================
            // 7. HARI INI (A-04, Prioritas) — follow_up_required + Resep QUEUED (Alergi Penisilin!)
            // ================================================================
            $t7 = $today->copy()->setTime(9, 25);
            $v7 = $this->createVisit($clinic, "VIS-{$today->format('Ymd')}-0004", $patients['RM-202701-0005'], $pDrUmum, [
                'payment_guarantee' => 'BPJS',
                'chief_complaint' => 'Demam tinggi, nyeri menelan, dan hidung meler sejak kemarin sore',
                'status' => 'follow_up_required',
                'registered_at' => $t7,
                'started_at' => $t7->copy()->addMinutes(8),
                'actor_id' => $admin->id,
            ]);
            $this->createQueueWithCalls($clinic, $queueTypes['A'], $v7, $today, 4, 'completed', 1, $admin, $t7, ['priority_change', 'call', 'start', 'complete']);
            $this->addVisitService($clinic, $v7, $services['SRV-UMUM'], $pDrUmum?->id, $admin->id, 'completed', $t7->copy()->addMinutes(12));
            $this->addVitals($clinic, $v7, $nurse, $t7->copy()->addMinutes(5), 138, 86, 88, 20, 38.2, 97, 58, 154, 3);
            MedicalRecord::query()->create([
                'clinic_id' => $clinic->id,
                'visit_id' => $v7->id,
                'patient_id' => $v7->patient_id,
                'record_type' => 'nursing_assessment',
                'author_user_id' => $nurse->id,
                'subjective' => 'Pasien lansia mengeluh meriang dan tenggorokan nyeri. Alergi berat Penisilin terverifikasi.',
                'objective' => 'Suhu 38.2 C, TD 138/86 mmHg, kesadaran compos mentis.',
                'assessment' => 'Hipertermia ringan, risiko alergi obat beta-laktam',
                'plan' => 'Kompres hangat dan lanjutkan pemeriksaan dokter umum.',
                'structured_data' => [],
                'status' => 'draft',
                'recorded_at' => $t7->copy()->addMinutes(6),
            ]);
            $this->createSignedDoctorNote($clinic, $v7, $drUmum, $t7->copy()->addMinutes(20), [
                'subjective' => 'Demam sejak kemarin sore disertai nyeri menelan dan bersin. Riwayat alergi Penisilin & Sulfa.',
                'objective' => 'Suhu 38.2 C, faring hiperemis T1-T1 tanpa eksudat purulen.',
                'assessment' => 'Faringitis akut viral + febris',
                'plan' => 'Paracetamol 500 mg 3x1 bila demam, Cetirizine 10 mg 1x1 malam. Tanpa antibiotik (alergi Penisilin).',
            ], [
                ['code' => 'J02.9', 'name' => 'Faringitis akut, tidak spesifik', 'type' => 'primary'],
                ['code' => 'R50.9', 'name' => 'Demam tidak spesifik', 'type' => 'secondary'],
            ]);
            $rx7 = Prescription::query()->create([
                'clinic_id' => $clinic->id,
                'visit_id' => $v7->id,
                'patient_id' => $v7->patient_id,
                'prescription_number' => "RX-{$today->format('Ymd')}-0004",
                'prescribed_by' => $drUmum->id,
                'status' => 'queued',
                'prescribed_at' => $t7->copy()->addMinutes(22),
                'notes' => 'PERHATIAN: Pasien alergi Penisilin & Sulfa — terapi simptomatik saja.',
            ]);
            PrescriptionItem::query()->create([
                'prescription_id' => $rx7->id,
                'medicine_id' => $medicines['OBT-PCM-500']->id,
                'quantity_prescribed' => 10,
                'unit_id' => $medicines['OBT-PCM-500']->base_unit_id,
                'dosage' => '1 tablet',
                'frequency' => '3 x 1 bila demam',
                'duration' => '3 hari',
                'instructions' => 'Diminum sesudah makan',
                'quantity_dispensed' => 0,
                'status' => 'pending',
            ]);
            PrescriptionItem::query()->create([
                'prescription_id' => $rx7->id,
                'medicine_id' => $medicines['OBT-CET-10']->id,
                'quantity_prescribed' => 5,
                'unit_id' => $medicines['OBT-CET-10']->base_unit_id,
                'dosage' => '1 tablet',
                'frequency' => '1 x 1 malam',
                'duration' => '5 hari',
                'instructions' => 'Diminum menjelang tidur',
                'quantity_dispensed' => 0,
                'status' => 'pending',
            ]);

            // ================================================================
            // 8. HARI INI (C-01) — follow_up_required + Resep PARTIALLY DISPENSED
            // ================================================================
            $t8 = $today->copy()->setTime(9, 45);
            $v8 = $this->createVisit($clinic, "VIS-{$today->format('Ymd')}-0005", $patients['RM-202701-0008'], $pDrKia, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Kontrol kehamilan rutin usia kandungan 22 minggu',
                'status' => 'follow_up_required',
                'registered_at' => $t8,
                'started_at' => $t8->copy()->addMinutes(10),
                'actor_id' => $admin->id,
            ]);
            $this->createQueueWithCalls($clinic, $queueTypes['C'], $v8, $today, 1, 'completed', 0, $admin, $t8, ['call', 'start', 'complete']);
            $this->addVisitService($clinic, $v8, $services['SRV-KIA'], $pDrKia?->id, $admin->id, 'completed', $t8->copy()->addMinutes(15));
            $this->addVisitService($clinic, $v8, $services['SRV-ANC'], $pDrKia?->id, $drKia->id, 'completed', $t8->copy()->addMinutes(22), 'Pemeriksaan ANC rutin & DJJ');
            $this->addVitals($clinic, $v8, $nurse, $t8->copy()->addMinutes(6), 110, 70, 82, 18, 36.6, 99, 60, 161, 0);
            $this->createSignedDoctorNote($clinic, $v8, $drKia, $t8->copy()->addMinutes(28), [
                'subjective' => 'Kontrol kehamilan rutin G1P0A0 22 minggu. Gerak janin aktif, mual sudah berkurang.',
                'objective' => 'TD 110/70 mmHg, TFU sesuai usia kehamilan, DJJ 144x/menit reguler, edema tungkai (-).',
                'assessment' => 'Kehamilan normal trimester II (G1P0A0 22 minggu)',
                'plan' => 'Suplementasi Tablet Tambah Darah 1x1 malam dan Vitamin C, kontrol ulang 4 minggu.',
            ], [
                ['code' => 'Z34.9', 'name' => 'Pengawasan kehamilan normal, tidak spesifik', 'type' => 'primary'],
            ]);
            $rx8 = Prescription::query()->create([
                'clinic_id' => $clinic->id,
                'visit_id' => $v8->id,
                'patient_id' => $v8->patient_id,
                'prescription_number' => "RX-{$today->format('Ymd')}-0005",
                'prescribed_by' => $drKia->id,
                'status' => 'partially_dispensed',
                'prescribed_at' => $t8->copy()->addMinutes(30),
                'notes' => 'Suplemen rutin ibu hamil trimester 2',
            ]);
            $rx8ItemFe = PrescriptionItem::query()->create([
                'prescription_id' => $rx8->id,
                'medicine_id' => $medicines['OBT-FE-TAB']->id,
                'quantity_prescribed' => 30,
                'unit_id' => $medicines['OBT-FE-TAB']->base_unit_id,
                'dosage' => '1 tablet',
                'frequency' => '1 x 1 malam',
                'duration' => '30 hari',
                'instructions' => 'Diminum bersama air putih atau jus jeruk',
                'quantity_dispensed' => 15,
                'status' => 'partially_dispensed',
            ]);
            PrescriptionItem::query()->create([
                'prescription_id' => $rx8->id,
                'medicine_id' => $medicines['OBT-VITC-500']->id,
                'quantity_prescribed' => 10,
                'unit_id' => $medicines['OBT-VITC-500']->base_unit_id,
                'dosage' => '1 tablet',
                'frequency' => '1 x 1 pagi',
                'duration' => '10 hari',
                'instructions' => 'Sesudah sarapan',
                'quantity_dispensed' => 0,
                'status' => 'pending',
            ]);
            $this->dispenseSingleItem($clinic, $rx8, $rx8ItemFe, $medicines['OBT-FE-TAB'], 15, $pharmacist, "DSP-{$today->format('Ymd')}-0004", 'partially_dispensed', $t8->copy()->addMinutes(34));

            // ================================================================
            // 9. HARI INI (B-01) — in_service dengan DRAFT RME (siap diedit & disahkan dokter)
            // ================================================================
            $t9 = $today->copy()->setTime(10, 5);
            $v9 = $this->createVisit($clinic, "VIS-{$today->format('Ymd')}-0006", $patients['RM-202701-0006'], $pDrGigi, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Gigi geraham bawah kanan ngilu saat minum dingin',
                'status' => 'in_service',
                'registered_at' => $t9,
                'started_at' => $t9->copy()->addMinutes(12),
                'actor_id' => $admin->id,
            ]);
            $this->createQueueWithCalls($clinic, $queueTypes['B'], $v9, $today, 1, 'serving', 0, $nurse, $t9, ['call', 'start']);
            $this->addVisitService($clinic, $v9, $services['SRV-GIGI'], $pDrGigi?->id, $admin->id, 'ordered');
            $this->addVitals($clinic, $v9, $nurse, $t9->copy()->addMinutes(8), 118, 76, 74, 18, 36.5, 99, 67, 173, 5);
            MedicalRecord::query()->create([
                'clinic_id' => $clinic->id,
                'visit_id' => $v9->id,
                'patient_id' => $v9->patient_id,
                'record_type' => 'nursing_assessment',
                'author_user_id' => $nurse->id,
                'subjective' => 'Pasien mengeluh gigi geraham kanan bawah ngilu bila terkena dingin sejak 1 minggu.',
                'objective' => 'Skala nyeri 5/10, TD 118/76 mmHg, tidak tampak pembengkakan pipi.',
                'assessment' => 'Nyeri dental lokal',
                'plan' => 'Siapkan ruang pemeriksaan poli gigi.',
                'structured_data' => [],
                'status' => 'draft',
                'recorded_at' => $t9->copy()->addMinutes(9),
            ]);
            $v9Draft = MedicalRecord::query()->create([
                'clinic_id' => $clinic->id,
                'visit_id' => $v9->id,
                'patient_id' => $v9->patient_id,
                'record_type' => 'doctor_note',
                'author_user_id' => $drGigi->id,
                'subjective' => 'Ngilu singkat saat minum es pada regio 46, tidak ada nyeri spontan malam hari.',
                'objective' => 'Karies mencapai dentin pada gigi 46, sondasi (+), perkusi (-), vitalitas (+).',
                'assessment' => 'Karies dentin (pulpitis reversibel) gigi 46',
                'plan' => 'Rencana penambalan komposit gigi 46 — draft menunggu finalisasi tindakan.',
                'structured_data' => [],
                'status' => 'draft',
                'recorded_at' => $t9->copy()->addMinutes(16),
            ]);
            Diagnosis::query()->create([
                'clinic_id' => $clinic->id,
                'visit_id' => $v9->id,
                'medical_record_id' => $v9Draft->id,
                'diagnosis_code' => 'K02.1',
                'coding_system' => 'ICD-10',
                'diagnosis_name' => 'Karies dentin',
                'diagnosis_type' => 'working',
                'recorded_by' => $drGigi->id,
                'recorded_at' => $t9->copy()->addMinutes(16),
            ]);

            // ================================================================
            // 10. HARI INI (B-02) — waiting dengan antrean CALLED (banner panggil aktif)
            // ================================================================
            $t10 = $today->copy()->setTime(10, 20);
            $v10 = $this->createVisit($clinic, "VIS-{$today->format('Ymd')}-0007", $patients['RM-202701-0007'], $pDrGigi, [
                'payment_guarantee' => 'Asuransi',
                'chief_complaint' => 'Konsultasi tambalan gigi lama yang mulai terlepas',
                'status' => 'waiting',
                'registered_at' => $t10,
                'actor_id' => $admin->id,
            ]);
            $this->createQueueWithCalls($clinic, $queueTypes['B'], $v10, $today, 2, 'called', 0, $admin, $t10, ['call']);
            $this->addVisitService($clinic, $v10, $services['SRV-GIGI'], $pDrGigi?->id, $admin->id, 'ordered');

            // ================================================================
            // 11. HARI INI (A-05) — waiting (Pasien Balita tanpa NIK)
            // ================================================================
            $t11 = $today->copy()->setTime(10, 30);
            $v11 = $this->createVisit($clinic, "VIS-{$today->format('Ymd')}-0008", $patients['RM-202701-0011'], $pDrUmum, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Batuk pilek ringan sejak pagi dan nafsu makan menurun',
                'status' => 'waiting',
                'registered_at' => $t11,
                'actor_id' => $admin->id,
            ]);
            $this->createQueueWithCalls($clinic, $queueTypes['A'], $v11, $today, 5, 'waiting', 0, $admin, $t11, []);
            $this->addVisitService($clinic, $v11, $services['SRV-UMUM'], $pDrUmum?->id, $admin->id, 'ordered');

            // ================================================================
            // 12. HARI INI (A-06) — cancelled
            // ================================================================
            $t12 = $today->copy()->setTime(10, 40);
            $v12 = $this->createVisit($clinic, "VIS-{$today->format('Ymd')}-0009", $patients['RM-202701-0010'], $pDrUmum, [
                'payment_guarantee' => 'Umum',
                'chief_complaint' => 'Permintaan surat keterangan sehat',
                'status' => 'cancelled',
                'registered_at' => $t12,
                'cancelled_at' => $t12->copy()->addMinutes(12),
                'actor_id' => $admin->id,
            ]);
            $this->createQueueWithCalls($clinic, $queueTypes['A'], $v12, $today, 6, 'cancelled', 0, $admin, $t12, ['cancel']);
            $this->addVisitService($clinic, $v12, $services['SRV-SURAT'], $pDrUmum?->id, $admin->id, 'cancelled');

            // ================================================================
            // 13. JANJI TEMU MENDATANG (Appointments) & AUDIT LOG RINGKAS
            // ================================================================
            $tomorrow = $today->copy()->addDay();
            $nextTwoDays = $today->copy()->addDays(2);

            Appointment::query()->create([
                'clinic_id' => $clinic->id,
                'appointment_number' => "APT-{$tomorrow->format('Ymd')}-0001",
                'patient_id' => $patients['RM-202701-0012']->id,
                'practitioner_id' => $pDrUmum?->id,
                'service_id' => $services['SRV-UMUM']->id,
                'scheduled_at' => $tomorrow->copy()->setTime(9, 0),
                'duration_min' => 15,
                'status' => 'confirmed',
                'booking_source' => 'phone',
                'notes' => 'Pasien diminta membawa KTP asli untuk melengkapi NIK',
                'created_by' => $admin->id,
            ]);

            Appointment::query()->create([
                'clinic_id' => $clinic->id,
                'appointment_number' => "APT-{$tomorrow->format('Ymd')}-0002",
                'patient_id' => $patients['RM-202701-0006']->id,
                'practitioner_id' => $pDrGigi?->id,
                'service_id' => $services['SRV-TAMBAL']->id,
                'scheduled_at' => $tomorrow->copy()->setTime(10, 30),
                'duration_min' => 30,
                'status' => 'booked',
                'booking_source' => 'staff',
                'notes' => 'Tindak lanjut penambalan gigi komposit 46',
                'created_by' => $admin->id,
            ]);

            Appointment::query()->create([
                'clinic_id' => $clinic->id,
                'appointment_number' => "APT-{$nextTwoDays->format('Ymd')}-0001",
                'patient_id' => $patients['RM-202701-0008']->id,
                'practitioner_id' => $pDrKia?->id,
                'service_id' => $services['SRV-ANC']->id,
                'scheduled_at' => $nextTwoDays->copy()->setTime(9, 30),
                'duration_min' => 20,
                'status' => 'confirmed',
                'booking_source' => 'phone',
                'notes' => 'Evaluasi hasil lab kehamilan',
                'created_by' => $admin->id,
            ]);

            ActivityLog::query()->create([
                'clinic_id' => $clinic->id,
                'actor_user_id' => $owner->id,
                'actor_type' => 'system',
                'module' => 'clinic',
                'action' => 'seeder.demo_initialized',
                'record_type' => 'clinics',
                'record_id' => $clinic->id,
                'new_values' => [
                    'visits_seeded' => 12,
                    'appointments_seeded' => 3,
                ],
                'reason' => 'Inisialisasi data demo operasional rawat jalan SIM Klinik',
            ]);
        });
    }

    private function seedCashierShifts(Clinic $clinic, User $cashier, User $owner, CarbonInterface $yesterday, CarbonInterface $today): string
    {
        $closedId = (string) Str::uuid();
        DB::table('cashier_shifts')->insert([
            'id' => $closedId,
            'clinic_id' => $clinic->id,
            'shift_number' => "SHF-{$yesterday->format('Ymd')}-001",
            'cashier_user_id' => $cashier->id,
            'status' => 'reviewed',
            'opened_at' => $yesterday->copy()->setTime(8, 0),
            'opening_cash' => 500000,
            'closed_at' => $yesterday->copy()->setTime(17, 0),
            'expected_cash' => 500000,
            'actual_cash' => 500000,
            'cash_difference' => 0,
            'closing_notes' => 'Kas tutup shift sesuai tanpa selisih.',
            'reviewed_by' => $owner->id,
            'reviewed_at' => $yesterday->copy()->setTime(17, 30),
            'created_at' => $yesterday->copy()->setTime(8, 0),
            'updated_at' => $yesterday->copy()->setTime(17, 30),
        ]);

        $openId = (string) Str::uuid();
        DB::table('cashier_shifts')->insert([
            'id' => $openId,
            'clinic_id' => $clinic->id,
            'shift_number' => "SHF-{$today->format('Ymd')}-001",
            'cashier_user_id' => $cashier->id,
            'status' => 'open',
            'opened_at' => $today->copy()->setTime(8, 0),
            'opening_cash' => 500000,
            'created_at' => $today->copy()->setTime(8, 0),
            'updated_at' => $today->copy()->setTime(8, 0),
        ]);

        return $openId;
    }

    /** @param array<string, mixed> $attrs */
    private function createVisit(Clinic $clinic, string $visitNumber, Patient $patient, ?Practitioner $practitioner, array $attrs): Visit
    {
        return Visit::query()->create([
            'clinic_id' => $clinic->id,
            'visit_number' => $visitNumber,
            'patient_id' => $patient->id,
            'primary_practitioner_id' => $practitioner?->id,
            'visit_type' => 'outpatient',
            'registration_type' => $attrs['registration_type'] ?? 'walk_in',
            'payment_guarantee' => $attrs['payment_guarantee'] ?? 'Umum',
            'chief_complaint' => $attrs['chief_complaint'] ?? null,
            'status' => $attrs['status'],
            'registered_at' => $attrs['registered_at'],
            'started_at' => $attrs['started_at'] ?? null,
            'completed_at' => $attrs['completed_at'] ?? null,
            'cancelled_at' => $attrs['cancelled_at'] ?? null,
            'created_by' => $attrs['actor_id'],
            'updated_by' => $attrs['actor_id'],
        ]);
    }

    private function addVisitService(
        Clinic $clinic,
        Visit $visit,
        ServiceCatalog $service,
        ?string $practitionerId,
        string $actorId,
        string $status,
        ?CarbonInterface $performedAt = null,
        ?string $notes = null,
    ): VisitService {
        $price = (float) $service->default_price;

        return VisitService::query()->create([
            'clinic_id' => $clinic->id,
            'visit_id' => $visit->id,
            'service_id' => $service->id,
            'performed_by' => $practitionerId,
            'quantity' => 1,
            'unit_price' => $price,
            'discount_amount' => 0,
            'line_total' => $price,
            'status' => $status,
            'performed_at' => $performedAt,
            'notes' => $notes,
            'created_by' => $actorId,
        ]);
    }

    /** @param list<string> $callSequence */
    private function createQueueWithCalls(
        Clinic $clinic,
        QueueType $queueType,
        Visit $visit,
        CarbonInterface $date,
        int $number,
        string $finalStatus,
        int $priority,
        User $actor,
        CarbonInterface $baseTime,
        array $callSequence,
    ): QueueEntry {
        $display = strtoupper($queueType->code).'-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);

        $entry = QueueEntry::query()->create([
            'clinic_id' => $clinic->id,
            'queue_type_id' => $queueType->id,
            'visit_id' => $visit->id,
            'queue_date' => $date->toDateString(),
            'queue_number' => $number,
            'display_number' => $display,
            'priority_level' => $priority,
            'status' => $finalStatus,
            'called_at' => in_array($finalStatus, ['called', 'serving', 'completed'], true) ? $baseTime->copy()->addMinutes(5) : null,
            'serving_at' => in_array($finalStatus, ['serving', 'completed'], true) ? $baseTime->copy()->addMinutes(10) : null,
            'completed_at' => $finalStatus === 'completed' ? $baseTime->copy()->addMinutes(30) : null,
            'created_by' => $actor->id,
        ]);

        $prev = 'waiting';
        foreach ($callSequence as $idx => $callType) {
            $next = match ($callType) {
                'call', 'recall' => 'called',
                'start' => 'serving',
                'complete' => 'completed',
                'cancel' => 'cancelled',
                'skip' => 'skipped',
                default => $prev,
            };

            QueueCall::query()->create([
                'queue_entry_id' => $entry->id,
                'called_by' => $actor->id,
                'call_type' => $callType,
                'previous_status' => $prev,
                'new_status' => $next,
                'notes' => $callType === 'priority_change'
                    ? 'Prioritas pasien lansia'
                    : ($callType === 'cancel' ? 'Pasien menunda kunjungan' : null),
            ]);

            $prev = $next;
        }

        return $entry;
    }

    private function addVitals(
        Clinic $clinic,
        Visit $visit,
        User $nurse,
        CarbonInterface $measuredAt,
        float $sys,
        float $dia,
        float $hr,
        float $rr,
        float $temp,
        float $spo2,
        float $weight,
        float $height,
        int $pain,
    ): VitalSign {
        $bmi = round($weight / (($height / 100) ** 2), 2);

        return VitalSign::query()->create([
            'clinic_id' => $clinic->id,
            'visit_id' => $visit->id,
            'patient_id' => $visit->patient_id,
            'recorded_by' => $nurse->id,
            'measured_at' => $measuredAt,
            'systolic_mmhg' => $sys,
            'diastolic_mmhg' => $dia,
            'heart_rate_bpm' => $hr,
            'respiratory_rate' => $rr,
            'temperature_c' => $temp,
            'oxygen_saturation' => $spo2,
            'weight_kg' => $weight,
            'height_cm' => $height,
            'bmi' => $bmi,
            'pain_scale' => $pain,
        ]);
    }

    /**
     * @param  array{subjective: string, objective: string, assessment: string, plan: string, notes?: ?string}  $soap
     * @param  list<array{code: string, name: string, type: string}>  $diagnoses
     * @param  list<array{name: string, practitioner_id: ?string, notes?: ?string}>  $actions
     */
    private function createSignedDoctorNote(
        Clinic $clinic,
        Visit $visit,
        User $doctor,
        CarbonInterface $signedAt,
        array $soap,
        array $diagnoses,
        array $actions = [],
    ): MedicalRecord {
        $record = MedicalRecord::query()->create([
            'clinic_id' => $clinic->id,
            'visit_id' => $visit->id,
            'patient_id' => $visit->patient_id,
            'record_type' => 'doctor_note',
            'author_user_id' => $doctor->id,
            'signed_by' => $doctor->id,
            'subjective' => $soap['subjective'],
            'objective' => $soap['objective'],
            'assessment' => $soap['assessment'],
            'plan' => $soap['plan'],
            'notes' => $soap['notes'] ?? null,
            'structured_data' => [],
            'status' => 'signed',
            'recorded_at' => $signedAt->copy()->subMinutes(5),
            'signed_at' => $signedAt,
        ]);

        foreach ($diagnoses as $diag) {
            Diagnosis::query()->create([
                'clinic_id' => $clinic->id,
                'visit_id' => $visit->id,
                'medical_record_id' => $record->id,
                'diagnosis_code' => $diag['code'],
                'coding_system' => 'ICD-10',
                'diagnosis_name' => $diag['name'],
                'diagnosis_type' => $diag['type'],
                'recorded_by' => $doctor->id,
                'recorded_at' => $signedAt,
            ]);
        }

        foreach ($actions as $act) {
            ClinicalAction::query()->create([
                'clinic_id' => $clinic->id,
                'visit_id' => $visit->id,
                'medical_record_id' => $record->id,
                'action_name' => $act['name'],
                'performed_by' => $act['practitioner_id'],
                'performed_at' => $signedAt,
                'notes' => $act['notes'] ?? null,
                'created_by' => $doctor->id,
            ]);
        }

        MedicalRecordAccessLog::query()->create([
            'clinic_id' => $clinic->id,
            'medical_record_id' => $record->id,
            'patient_id' => $visit->patient_id,
            'user_id' => $doctor->id,
            'action' => 'sign',
            'purpose' => 'Pengesahan catatan rekam medis dokter',
            'access_granted' => true,
            'accessed_at' => $signedAt,
        ]);

        return $record;
    }

    /**
     * @param  list<array{medicine: Medicine, qty: float|int, dosage: string, frequency: string, duration: string, instructions: string}>  $items
     * @return list<DispensingItem>
     */
    private function createDispensedPrescription(
        Clinic $clinic,
        Visit $visit,
        User $doctor,
        User $pharmacist,
        string $rxNumber,
        string $dspNumber,
        CarbonInterface $dispensedAt,
        array $items,
    ): array {
        $rx = Prescription::query()->create([
            'clinic_id' => $clinic->id,
            'visit_id' => $visit->id,
            'patient_id' => $visit->patient_id,
            'prescription_number' => $rxNumber,
            'prescribed_by' => $doctor->id,
            'status' => 'dispensed',
            'prescribed_at' => $dispensedAt->copy()->subMinutes(5),
        ]);

        $dispensing = Dispensing::query()->create([
            'clinic_id' => $clinic->id,
            'prescription_id' => $rx->id,
            'dispensing_number' => $dspNumber,
            'status' => 'dispensed',
            'dispensed_by' => $pharmacist->id,
            'dispensed_at' => $dispensedAt,
        ]);

        $createdDispensingItems = [];

        foreach ($items as $row) {
            /** @var Medicine $medicine */
            $medicine = $row['medicine'];
            $qty = (float) $row['qty'];

            $rxItem = PrescriptionItem::query()->create([
                'prescription_id' => $rx->id,
                'medicine_id' => $medicine->id,
                'quantity_prescribed' => $qty,
                'unit_id' => $medicine->base_unit_id,
                'dosage' => $row['dosage'],
                'frequency' => $row['frequency'],
                'duration' => $row['duration'],
                'instructions' => $row['instructions'],
                'quantity_dispensed' => $qty,
                'status' => 'dispensed',
            ]);

            $batch = MedicineBatch::query()
                ->where('clinic_id', $clinic->id)
                ->where('medicine_id', $medicine->id)
                ->where('status', 'available')
                ->where('on_hand_quantity', '>=', $qty)
                ->orderByRaw('expiry_date IS NULL ASC, expiry_date ASC, received_date ASC')
                ->firstOrFail();

            $after = round($batch->on_hand_quantity - $qty, 3);
            $batch->forceFill([
                'on_hand_quantity' => $after,
                'status' => $after <= 0 ? 'depleted' : 'available',
            ])->save();

            $createdDispensingItems[] = DispensingItem::query()->create([
                'dispensing_id' => $dispensing->id,
                'prescription_item_id' => $rxItem->id,
                'medicine_id' => $medicine->id,
                'medicine_batch_id' => $batch->id,
                'unit_id' => $medicine->base_unit_id,
                'quantity_dispensed' => $qty,
                'unit_price_snapshot' => round((float) $medicine->default_selling_price, 0),
            ]);

            StockMovement::query()->create([
                'clinic_id' => $clinic->id,
                'medicine_id' => $medicine->id,
                'medicine_batch_id' => $batch->id,
                'movement_type' => 'dispensing',
                'quantity_delta' => -$qty,
                'quantity_after' => $after,
                'source_type' => 'dispensings',
                'source_id' => $dispensing->id,
                'reason' => "Penyerahan resep {$rxNumber} ({$dspNumber})",
                'performed_by' => $pharmacist->id,
                'occurred_at' => $dispensedAt,
            ]);
        }

        return $createdDispensingItems;
    }

    private function dispenseSingleItem(
        Clinic $clinic,
        Prescription $rx,
        PrescriptionItem $rxItem,
        Medicine $medicine,
        float $qty,
        User $pharmacist,
        string $dspNumber,
        string $status,
        CarbonInterface $dispensedAt,
    ): DispensingItem {
        $dispensing = Dispensing::query()->create([
            'clinic_id' => $clinic->id,
            'prescription_id' => $rx->id,
            'dispensing_number' => $dspNumber,
            'status' => $status,
            'dispensed_by' => $pharmacist->id,
            'dispensed_at' => $dispensedAt,
            'notes' => 'Penyerahan parsial tahap pertama',
        ]);

        $batch = MedicineBatch::query()
            ->where('clinic_id', $clinic->id)
            ->where('medicine_id', $medicine->id)
            ->where('status', 'available')
            ->where('on_hand_quantity', '>=', $qty)
            ->orderByRaw('expiry_date IS NULL ASC, expiry_date ASC, received_date ASC')
            ->firstOrFail();

        $after = round($batch->on_hand_quantity - $qty, 3);
        $batch->forceFill([
            'on_hand_quantity' => $after,
            'status' => $after <= 0 ? 'depleted' : 'available',
        ])->save();

        $dispensingItem = DispensingItem::query()->create([
            'dispensing_id' => $dispensing->id,
            'prescription_item_id' => $rxItem->id,
            'medicine_id' => $medicine->id,
            'medicine_batch_id' => $batch->id,
            'unit_id' => $medicine->base_unit_id,
            'quantity_dispensed' => $qty,
            'unit_price_snapshot' => round((float) $medicine->default_selling_price, 0),
        ]);

        StockMovement::query()->create([
            'clinic_id' => $clinic->id,
            'medicine_id' => $medicine->id,
            'medicine_batch_id' => $batch->id,
            'movement_type' => 'dispensing',
            'quantity_delta' => -$qty,
            'quantity_after' => $after,
            'source_type' => 'dispensings',
            'source_id' => $dispensing->id,
            'reason' => "Penyerahan parsial resep {$rx->prescription_number} ({$dspNumber})",
            'performed_by' => $pharmacist->id,
            'occurred_at' => $dispensedAt,
        ]);

        return $dispensingItem;
    }

    /**
     * @param  list<VisitService>  $visitServices
     * @param  list<DispensingItem>  $dispensingItems
     */
    private function createInvoiceWithItems(
        Clinic $clinic,
        Visit $visit,
        User $cashier,
        string $invoiceNumber,
        array $visitServices,
        array $dispensingItems,
        float $discount,
        CarbonInterface $issuedAt,
        ?string $notes = null,
    ): Invoice {
        $serviceMap = ServiceCatalog::query()
            ->whereIn('id', collect($visitServices)->pluck('service_id')->all())
            ->get()
            ->keyBy('id');

        $medicineMap = Medicine::query()
            ->whereIn('id', collect($dispensingItems)->pluck('medicine_id')->all())
            ->with('baseUnit:id,unit_name')
            ->get()
            ->keyBy('id');

        $lines = [];
        foreach ($visitServices as $vs) {
            $srv = $serviceMap->get($vs->service_id);
            $unitPrice = round((float) $vs->unit_price, 0);
            $qty = (float) $vs->quantity;
            $lineTotal = round($unitPrice * $qty, 0);

            $lines[] = [
                'item_type' => 'service',
                'source_type' => 'visit_services',
                'source_id' => $vs->id,
                'service_id' => $vs->service_id,
                'item_code_snapshot' => $srv?->service_code,
                'description_snapshot' => $srv?->name ?? 'Layanan Klinik',
                'quantity' => $qty,
                'unit_name_snapshot' => 'Layanan',
                'unit_price' => $unitPrice,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'line_total' => $lineTotal,
            ];
        }

        foreach ($dispensingItems as $di) {
            $med = $medicineMap->get($di->medicine_id);
            $unitPrice = round((float) $di->unit_price_snapshot, 0);
            $qty = (float) $di->quantity_dispensed;
            $lineTotal = round($unitPrice * $qty, 0);

            $lines[] = [
                'item_type' => 'medicine',
                'source_type' => 'dispensing_items',
                'source_id' => $di->id,
                'service_id' => null,
                'item_code_snapshot' => $med?->medicine_code,
                'description_snapshot' => $med?->name ?? 'Obat',
                'quantity' => $qty,
                'unit_name_snapshot' => $med?->baseUnit?->unit_name ?? 'Unit',
                'unit_price' => $unitPrice,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'line_total' => $lineTotal,
            ];
        }

        $subtotal = array_sum(array_column($lines, 'line_total'));
        $total = max(0, $subtotal - $discount);

        $invoice = Invoice::query()->create([
            'clinic_id' => $clinic->id,
            'invoice_number' => $invoiceNumber,
            'visit_id' => $visit->id,
            'patient_id' => $visit->patient_id,
            'status' => 'open',
            'currency' => 'IDR',
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => 0,
            'rounding_amount' => 0,
            'total_amount' => $total,
            'amount_paid' => 0,
            'balance_due' => $total,
            'issued_at' => $issuedAt,
            'created_by' => $cashier->id,
            'notes' => $notes,
        ]);

        foreach ($lines as $line) {
            InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                ...$line,
            ]);
        }

        return $invoice;
    }

    private function recordPaymentWithReceipt(
        Clinic $clinic,
        Invoice $invoice,
        PaymentMethod $method,
        User $cashier,
        string $paymentNumber,
        string $receiptNumber,
        float $amount,
        CarbonInterface $paidAt,
        ?string $shiftId = null,
        ?string $notes = null,
        bool $addReprint = false,
    ): Payment {
        $payment = Payment::query()->create([
            'clinic_id' => $clinic->id,
            'invoice_id' => $invoice->id,
            'payment_method_id' => $method->id,
            'cashier_shift_id' => $shiftId,
            'payment_number' => $paymentNumber,
            'provider' => null,
            'provider_transaction_id' => null,
            'idempotency_key' => null,
            'amount' => $amount,
            'currency' => 'IDR',
            'status' => 'paid',
            'paid_at' => $paidAt,
            'processed_by' => $cashier->id,
            'provider_payload' => [],
            'notes' => $notes,
        ]);

        $newPaid = round($invoice->amount_paid + $amount, 0);
        $newBalance = max(0, round($invoice->total_amount - $newPaid, 0));
        $invoice->forceFill([
            'amount_paid' => $newPaid,
            'balance_due' => $newBalance,
            'status' => $newBalance <= 0 ? 'paid' : 'partially_paid',
        ])->save();

        $receipt = Receipt::query()->create([
            'clinic_id' => $clinic->id,
            'payment_id' => $payment->id,
            'receipt_number' => $receiptNumber,
            'generated_at' => $paidAt,
            'generated_by' => $cashier->id,
        ]);

        ReceiptPrintLog::query()->create([
            'receipt_id' => $receipt->id,
            'printed_by' => $cashier->id,
            'print_type' => 'original',
            'printed_at' => $paidAt,
            'notes' => 'Penerbitan struk asli saat pembayaran',
        ]);

        if ($addReprint) {
            ReceiptPrintLog::query()->create([
                'receipt_id' => $receipt->id,
                'printed_by' => $cashier->id,
                'print_type' => 'reprint',
                'printed_at' => $paidAt->copy()->addMinutes(5),
                'notes' => 'Cetak ulang salinan struk atas permintaan pasien',
            ]);
        }

        return $payment;
    }
}
