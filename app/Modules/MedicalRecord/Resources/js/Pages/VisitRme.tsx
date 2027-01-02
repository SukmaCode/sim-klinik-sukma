import { AlertBanner } from '@/components/clinic/AlertBanner';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Loader2, Plus, Trash2, X } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface AllergySummary {
    id: string;
    allergen: string;
    severity: string | null;
    reaction: string | null;
}

interface VitalItem {
    id: string;
    measured_at: string | null;
    recorder_name: string;
    systolic_mmhg: number | null;
    diastolic_mmhg: number | null;
    heart_rate_bpm: number | null;
    respiratory_rate: number | null;
    temperature_c: number | null;
    oxygen_saturation: number | null;
    weight_kg: number | null;
    height_cm: number | null;
    bmi: number | null;
    pain_scale: number | null;
    notes: string | null;
}

interface DiagnosisItem {
    id?: string;
    diagnosis_code: string | null;
    coding_system?: string | null;
    diagnosis_name: string;
    diagnosis_type: string;
    notes?: string | null;
}

interface ClinicalActionItem {
    id?: string;
    action_name: string;
    practitioner_name?: string | null;
    notes?: string | null;
}

interface AmendmentItem {
    id: string;
    version_number: number;
    reason: string;
    previous_content: Record<string, string | null>;
    amended_content: Record<string, string | null>;
    author_name: string;
    amended_at: string | null;
}

interface MedicalRecordItem {
    id: string;
    record_type: string;
    status: string;
    author_name: string;
    signer_name: string | null;
    subjective: string | null;
    objective: string | null;
    assessment: string | null;
    plan: string | null;
    notes: string | null;
    recorded_at: string | null;
    signed_at: string | null;
    diagnoses: DiagnosisItem[];
    clinical_actions: ClinicalActionItem[];
    amendments: AmendmentItem[];
}

interface PrescriptionSummary {
    id: string;
    prescription_number: string;
    status: string;
    prescribed_at: string | null;
    notes: string | null;
    items: Array<{
        id: string;
        medicine_name: string;
        unit_name: string;
        quantity_prescribed: number;
        quantity_dispensed: number;
        dosage: string | null;
        frequency: string | null;
        duration: string | null;
        status: string;
    }>;
}

interface MedicineOption {
    id: string;
    medicine_code: string;
    name: string;
    base_unit_id: string;
    unit_name: string;
    default_selling_price: number;
    available_stock: number;
}

interface LabTestOption {
    id: string;
    test_code: string;
    name: string;
    specimen_type: string | null;
    default_unit: string | null;
    reference_range: string | null;
    default_price: number;
}

interface LabOrderSummary {
    id: string;
    order_number: string;
    status: string;
    priority: string;
    ordered_by_name: string;
    ordered_at: string | null;
    notes: string | null;
    has_final_result: boolean;
    items: Array<{
        id: string;
        test_code: string;
        test_name: string;
        status: string;
        result_status: string | null;
        result: {
            status: string;
            result_text: string | null;
            result_numeric: number | null;
            result_unit: string | null;
            qualitative_flag: string | null;
            validator_name: string | null;
            version_count: number;
        } | null;
    }>;
}

interface VisitRmeProps {
    visit: {
        id: string;
        visit_number: string;
        status: string;
        chief_complaint: string | null;
        payment_guarantee: string | null;
        registered_at: string | null;
    };
    patient: {
        id: string;
        patient_number: string;
        full_name: string;
        sex: string | null;
        date_of_birth: string | null;
        has_nik: boolean;
        masked_nik: string | null;
        active_allergies: AllergySummary[];
    } | null;
    vitals: VitalItem[];
    records: MedicalRecordItem[];
    previousRecords: Array<{
        id: string;
        visit_id: string;
        record_type: string;
        assessment: string | null;
        plan: string | null;
        author_name: string;
        recorded_at: string | null;
    }>;
    services: Array<{ id: string; service_code: string; name: string; default_price: number }>;
    practitioners: Array<{ id: string; name: string; practitioner_type: string }>;
    prescriptions: PrescriptionSummary[];
    medicines: MedicineOption[];
    labOrders?: LabOrderSummary[];
    labTests?: LabTestOption[];
    permissions: {
        canCreate: boolean;
        canSign: boolean;
        canAmend: boolean;
        canPrescribe: boolean;
        canOrderLab?: boolean;
        canViewLab?: boolean;
    };
}

const RECORD_TYPE_LABELS: Record<string, string> = {
    nursing_assessment: 'Assessment Awal Keperawatan',
    doctor_note: 'Catatan Pemeriksaan Dokter',
    procedure_note: 'Catatan Tindakan',
    discharge_note: 'Catatan Pulang',
    other: 'Catatan Lainnya',
};

function recordTone(status: string): StatusTone {
    if (status === 'signed') return 'success';
    if (status === 'voided') return 'danger';
    return 'warning';
}

function rxTone(status: string): StatusTone {
    if (status === 'dispensed') return 'success';
    if (status === 'partially_dispensed' || status === 'processing') return 'warning';
    if (status === 'cancelled') return 'danger';
    return 'teal';
}

const RX_STATUS_LABELS: Record<string, string> = {
    created: 'Dibuat',
    queued: 'Antre Farmasi',
    processing: 'Diproses',
    partially_dispensed: 'Diserahkan Sebagian',
    dispensed: 'Sudah Diserahkan',
    cancelled: 'Dibatalkan',
};

export default function VisitRme({
    visit,
    patient,
    vitals,
    records,
    previousRecords,
    services,
    practitioners,
    prescriptions,
    medicines,
    labOrders = [],
    labTests = [],
    permissions,
}: VisitRmeProps) {
    const [editingRecordId, setEditingRecordId] = useState<string | null>(null);
    const [amendTarget, setAmendTarget] = useState<MedicalRecordItem | null>(null);

    const vitalForm = useForm({
        systolic_mmhg: '',
        diastolic_mmhg: '',
        heart_rate_bpm: '',
        respiratory_rate: '',
        temperature_c: '',
        oxygen_saturation: '',
        weight_kg: '',
        height_cm: '',
        pain_scale: '',
        notes: '',
    });

    const soapForm = useForm<{
        record_type: string;
        subjective: string;
        objective: string;
        assessment: string;
        plan: string;
        notes: string;
        diagnoses: Array<{ diagnosis_code: string; diagnosis_name: string; diagnosis_type: string }>;
        clinical_actions: Array<{ action_name: string; service_id: string; performed_by: string; notes: string }>;
    }>({
        record_type: permissions.canSign ? 'doctor_note' : 'nursing_assessment',
        subjective: '',
        objective: '',
        assessment: '',
        plan: '',
        notes: '',
        diagnoses: [],
        clinical_actions: [],
    });

    const amendForm = useForm({
        reason: '',
        subjective: '',
        objective: '',
        assessment: '',
        plan: '',
        notes: '',
    });

    const rxForm = useForm<{
        visit_id: string;
        notes: string;
        items: Array<{
            medicine_id: string;
            unit_id: string;
            quantity_prescribed: string;
            dosage: string;
            frequency: string;
            duration: string;
            instructions: string;
        }>;
    }>({
        visit_id: visit.id,
        notes: '',
        items: medicines.length > 0
            ? [
                  {
                      medicine_id: medicines[0].id,
                      unit_id: medicines[0].base_unit_id,
                      quantity_prescribed: '10',
                      dosage: '',
                      frequency: '3 x 1',
                      duration: '3 hari',
                      instructions: 'Sesudah makan',
                  },
              ]
            : [],
    });

    const labForm = useForm<{
        visit_id: string;
        priority: 'routine' | 'urgent';
        notes: string;
        test_ids: string[];
    }>({
        visit_id: visit.id,
        priority: 'routine',
        notes: '',
        test_ids: [],
    });

    useEffect(() => {
        if (!amendTarget) return;
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setAmendTarget(null);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [amendTarget]);

    const openAmendModal = (record: MedicalRecordItem) => {
        const latest = record.amendments.length > 0 ? record.amendments[record.amendments.length - 1].amended_content : null;
        amendForm.setData({
            reason: '',
            subjective: (latest?.subjective ?? record.subjective ?? '') as string,
            objective: (latest?.objective ?? record.objective ?? '') as string,
            assessment: (latest?.assessment ?? record.assessment ?? '') as string,
            plan: (latest?.plan ?? record.plan ?? '') as string,
            notes: (latest?.notes ?? record.notes ?? '') as string,
        });
        setAmendTarget(record);
    };

    const loadDraftForEdit = (record: MedicalRecordItem) => {
        setEditingRecordId(record.id);
        soapForm.setData({
            record_type: record.record_type,
            subjective: record.subjective ?? '',
            objective: record.objective ?? '',
            assessment: record.assessment ?? '',
            plan: record.plan ?? '',
            notes: record.notes ?? '',
            diagnoses: record.diagnoses.map((d) => ({
                diagnosis_code: d.diagnosis_code ?? '',
                diagnosis_name: d.diagnosis_name,
                diagnosis_type: d.diagnosis_type,
            })),
            clinical_actions: record.clinical_actions.map((a) => ({
                action_name: a.action_name,
                service_id: '',
                performed_by: '',
                notes: a.notes ?? '',
            })),
        });
    };

    const resetSoapForm = () => {
        setEditingRecordId(null);
        soapForm.setData({
            record_type: permissions.canSign ? 'doctor_note' : 'nursing_assessment',
            subjective: '',
            objective: '',
            assessment: '',
            plan: '',
            notes: '',
            diagnoses: [],
            clinical_actions: [],
        });
    };

    const submitVitals: FormEventHandler = (event) => {
        event.preventDefault();
        vitalForm.post(route('rme.vitals.store', visit.id), {
            preserveScroll: true,
            onSuccess: () => vitalForm.reset(),
        });
    };

    const submitSoap: FormEventHandler = (event) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => resetSoapForm(),
        };
        if (editingRecordId) {
            soapForm.put(route('rme.records.update', editingRecordId), options);
        } else {
            soapForm.post(route('rme.records.store', visit.id), options);
        }
    };

    const submitAmend: FormEventHandler = (event) => {
        event.preventDefault();
        if (!amendTarget) return;
        amendForm.post(route('rme.records.amend', amendTarget.id), {
            preserveScroll: true,
            onSuccess: () => setAmendTarget(null),
        });
    };

    const submitPrescription: FormEventHandler = (event) => {
        event.preventDefault();
        rxForm.post(route('pharmacy.prescriptions.store'), {
            preserveScroll: true,
            onSuccess: () => {
                rxForm.setData('notes', '');
            },
        });
    };

    const toggleLabTest = (testId: string) => {
        const exists = labForm.data.test_ids.includes(testId);
        labForm.setData(
            'test_ids',
            exists ? labForm.data.test_ids.filter((id) => id !== testId) : [...labForm.data.test_ids, testId],
        );
    };

    const submitLabOrder: FormEventHandler = (event) => {
        event.preventDefault();
        labForm.post(route('lab.orders.store'), {
            preserveScroll: true,
            onSuccess: () => {
                labForm.setData({ visit_id: visit.id, priority: 'routine', notes: '', test_ids: [] });
            },
        });
    };

    const addDiagnosisRow = () => {
        soapForm.setData('diagnoses', [
            ...soapForm.data.diagnoses,
            { diagnosis_code: '', diagnosis_name: '', diagnosis_type: soapForm.data.diagnoses.length === 0 ? 'primary' : 'secondary' },
        ]);
    };

    const addActionRow = () => {
        soapForm.setData('clinical_actions', [
            ...soapForm.data.clinical_actions,
            { action_name: '', service_id: '', performed_by: practitioners[0]?.id ?? '', notes: '' },
        ]);
    };

    const addRxRow = () => {
        if (medicines.length === 0) return;
        const first = medicines[0];
        rxForm.setData('items', [
            ...rxForm.data.items,
            {
                medicine_id: first.id,
                unit_id: first.base_unit_id,
                quantity_prescribed: '10',
                dosage: '',
                frequency: '3 x 1',
                duration: '3 hari',
                instructions: 'Sesudah makan',
            },
        ]);
    };

    const latestVital = vitals[0] ?? null;

    return (
        <ClinicShell
            title={`Lembar RME: ${patient?.full_name ?? 'Pasien'}`}
            subtitle={`Kunjungan ${visit.visit_number} | No. RM: ${patient?.patient_number ?? '-'} | Penjamin: ${visit.payment_guarantee ?? 'Umum'}`}
            actions={
                <Button asChild variant="outline">
                    <Link href={route('rme.index')}>Kembali ke Daftar RME</Link>
                </Button>
            }
        >
            <Head title={`RME ${patient?.patient_number ?? visit.visit_number}`} />

            {/* Sticky patient header & allergy warning */}
            <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:p-5 lg:sticky lg:top-4 lg:z-20">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusTag tone="teal">Status Kunjungan: {visit.status}</StatusTag>
                        <StatusTag tone={patient?.has_nik ? 'success' : 'warning'}>
                            {patient?.has_nik ? `NIK: ${patient.masked_nik}` : 'NIK belum dilengkapi'}
                        </StatusTag>
                        {visit.chief_complaint && (
                            <span className="text-[14px] text-[#465753]">Keluhan: {visit.chief_complaint}</span>
                        )}
                    </div>
                    {patient && (
                        <Link href={route('patients.show', patient.id)} className="text-[14px] font-semibold text-[#0F5C58] underline">
                            Profil Pasien
                        </Link>
                    )}
                </div>

                {patient && patient.active_allergies.length > 0 && (
                    <AlertBanner tone="warning" title="Peringatan Alergi Aktif">
                        {patient.active_allergies
                            .map((a) => `${a.allergen}${a.reaction ? ` (${a.reaction})` : ''}`)
                            .join(', ')}
                    </AlertBanner>
                )}
            </section>

            {/* Desktop 35% / 65% split */}
            <div className="grid gap-6 lg:grid-cols-[35fr_65fr]">
                {/* Left Column: Vitals & Historical RME */}
                <div className="space-y-6">
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                        <h2 className="text-lg font-bold text-[#162220]">Tanda Vital Kunjungan Ini</h2>

                        {latestVital ? (
                            <div className="grid grid-cols-2 gap-3 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3.5 text-[14px]">
                                <div>
                                    <p className="text-[12px] text-[#465753]">Tekanan Darah</p>
                                    <p className="tabular-nums font-bold text-[#162220]">
                                        {latestVital.systolic_mmhg ?? '-'}/{latestVital.diastolic_mmhg ?? '-'} mmHg
                                    </p>
                                </div>
                                <div>
                                    <p className="text-[12px] text-[#465753]">Nadi</p>
                                    <p className="tabular-nums font-bold text-[#162220]">{latestVital.heart_rate_bpm ?? '-'} bpm</p>
                                </div>
                                <div>
                                    <p className="text-[12px] text-[#465753]">Suhu</p>
                                    <p className="tabular-nums font-bold text-[#162220]">{latestVital.temperature_c ?? '-'} C</p>
                                </div>
                                <div>
                                    <p className="text-[12px] text-[#465753]">SpO2</p>
                                    <p className="tabular-nums font-bold text-[#162220]">{latestVital.oxygen_saturation ?? '-'} %</p>
                                </div>
                                <div>
                                    <p className="text-[12px] text-[#465753]">BB / TB</p>
                                    <p className="tabular-nums font-bold text-[#162220]">
                                        {latestVital.weight_kg ?? '-'} kg / {latestVital.height_cm ?? '-'} cm
                                    </p>
                                </div>
                                <div>
                                    <p className="text-[12px] text-[#465753]">IMT (BMI)</p>
                                    <p className="tabular-nums font-bold text-[#162220]">{latestVital.bmi ?? '-'}</p>
                                </div>
                            </div>
                        ) : (
                            <p className="text-[15px] text-[#465753]">Belum ada pengukuran tanda vital untuk kunjungan ini.</p>
                        )}

                        {permissions.canCreate && (
                            <form onSubmit={submitVitals} className="space-y-3 border-t border-[#D5DFDC] pt-4">
                                <h3 className="text-[15px] font-semibold text-[#162220]">Catat Tanda Vital Baru</h3>
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label htmlFor="vs-sys">Sistolik (mmHg)</Label>
                                        <Input
                                            id="vs-sys"
                                            type="number"
                                            value={vitalForm.data.systolic_mmhg}
                                            onChange={(e) => vitalForm.setData('systolic_mmhg', e.target.value)}
                                            className="tabular-nums"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="vs-dia">Diastolik (mmHg)</Label>
                                        <Input
                                            id="vs-dia"
                                            type="number"
                                            value={vitalForm.data.diastolic_mmhg}
                                            onChange={(e) => vitalForm.setData('diastolic_mmhg', e.target.value)}
                                            className="tabular-nums"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="vs-hr">Nadi (bpm)</Label>
                                        <Input
                                            id="vs-hr"
                                            type="number"
                                            value={vitalForm.data.heart_rate_bpm}
                                            onChange={(e) => vitalForm.setData('heart_rate_bpm', e.target.value)}
                                            className="tabular-nums"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="vs-rr">Napas (x/mnt)</Label>
                                        <Input
                                            id="vs-rr"
                                            type="number"
                                            value={vitalForm.data.respiratory_rate}
                                            onChange={(e) => vitalForm.setData('respiratory_rate', e.target.value)}
                                            className="tabular-nums"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="vs-temp">Suhu (C)</Label>
                                        <Input
                                            id="vs-temp"
                                            type="number"
                                            step="0.1"
                                            value={vitalForm.data.temperature_c}
                                            onChange={(e) => vitalForm.setData('temperature_c', e.target.value)}
                                            className="tabular-nums"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="vs-spo2">SpO2 (%)</Label>
                                        <Input
                                            id="vs-spo2"
                                            type="number"
                                            value={vitalForm.data.oxygen_saturation}
                                            onChange={(e) => vitalForm.setData('oxygen_saturation', e.target.value)}
                                            className="tabular-nums"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="vs-weight">Berat Badan (kg)</Label>
                                        <Input
                                            id="vs-weight"
                                            type="number"
                                            step="0.1"
                                            value={vitalForm.data.weight_kg}
                                            onChange={(e) => vitalForm.setData('weight_kg', e.target.value)}
                                            className="tabular-nums"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="vs-height">Tinggi Badan (cm)</Label>
                                        <Input
                                            id="vs-height"
                                            type="number"
                                            step="0.1"
                                            value={vitalForm.data.height_cm}
                                            onChange={(e) => vitalForm.setData('height_cm', e.target.value)}
                                            className="tabular-nums"
                                        />
                                    </div>
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="vs-pain">Skala Nyeri (0 sampai 10)</Label>
                                    <Input
                                        id="vs-pain"
                                        type="number"
                                        min="0"
                                        max="10"
                                        value={vitalForm.data.pain_scale}
                                        onChange={(e) => vitalForm.setData('pain_scale', e.target.value)}
                                        className="tabular-nums"
                                    />
                                </div>
                                <Button type="submit" variant="secondary" className="w-full" disabled={vitalForm.processing}>
                                    Simpan Tanda Vital
                                </Button>
                            </form>
                        )}
                    </section>

                    <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                        <h2 className="text-lg font-bold text-[#162220]">Riwayat RME Sebelumnya</h2>
                        {previousRecords.length === 0 ? (
                            <p className="text-[15px] text-[#465753]">Belum ada riwayat pemeriksaan sah pada kunjungan sebelumnya.</p>
                        ) : (
                            <ul className="space-y-2.5 text-[14px]">
                                {previousRecords.map((item) => (
                                    <li key={item.id} className="space-y-1 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3">
                                        <p className="font-semibold text-[#162220]">{RECORD_TYPE_LABELS[item.record_type] ?? item.record_type}</p>
                                        <p className="tabular-nums text-[12px] text-[#465753]">
                                            {item.recorded_at ? new Date(item.recorded_at).toLocaleString('id-ID') : '-'} | {item.author_name}
                                        </p>
                                        {item.assessment && <p className="text-[#162220]">A: {item.assessment}</p>}
                                        {item.plan && <p className="text-[#465753]">P: {item.plan}</p>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>

                {/* Right Column: SOAP Editor, Records List, Prescription Panel */}
                <div className="space-y-6">
                    {permissions.canCreate && (
                        <form onSubmit={submitSoap} className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-lg font-bold text-[#162220]">
                                    {editingRecordId ? 'Ubah Draft Catatan RME' : 'Tulis Catatan RME (SOAP)'}
                                </h2>
                                {editingRecordId && (
                                    <Button type="button" variant="outline" size="sm" onClick={resetSoapForm}>
                                        Batal Ubah
                                    </Button>
                                )}
                            </div>

                            {soapForm.errors.record_type && (
                                <AlertBanner tone="danger">{soapForm.errors.record_type}</AlertBanner>
                            )}

                            <div className="space-y-1.5">
                                <Label htmlFor="rme-type">Jenis Catatan</Label>
                                <select
                                    id="rme-type"
                                    value={soapForm.data.record_type}
                                    onChange={(e) => soapForm.setData('record_type', e.target.value)}
                                    disabled={editingRecordId !== null}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                >
                                    {permissions.canSign && <option value="doctor_note">Catatan Pemeriksaan Dokter</option>}
                                    <option value="nursing_assessment">Assessment Awal Keperawatan</option>
                                    {permissions.canSign && <option value="procedure_note">Catatan Tindakan</option>}
                                    {permissions.canSign && <option value="discharge_note">Catatan Pulang</option>}
                                </select>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="soap-s">Subjektif (Keluhan Pasien)</Label>
                                    <textarea
                                        id="soap-s"
                                        rows={3}
                                        value={soapForm.data.subjective}
                                        onChange={(e) => soapForm.setData('subjective', e.target.value)}
                                        className="w-full rounded-[8px] border border-[#9FB2AE] bg-white p-3 text-base text-[#162220] focus:border-[#0F5C58] focus:outline-2 focus:outline-offset-2 focus:outline-[#0F5C58]"
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="soap-o">Objektif (Temuan Pemeriksaan)</Label>
                                    <textarea
                                        id="soap-o"
                                        rows={3}
                                        value={soapForm.data.objective}
                                        onChange={(e) => soapForm.setData('objective', e.target.value)}
                                        className="w-full rounded-[8px] border border-[#9FB2AE] bg-white p-3 text-base text-[#162220] focus:border-[#0F5C58] focus:outline-2 focus:outline-offset-2 focus:outline-[#0F5C58]"
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="soap-a">Assessment (Penilaian Klinis)</Label>
                                    <textarea
                                        id="soap-a"
                                        rows={3}
                                        value={soapForm.data.assessment}
                                        onChange={(e) => soapForm.setData('assessment', e.target.value)}
                                        className="w-full rounded-[8px] border border-[#9FB2AE] bg-white p-3 text-base text-[#162220] focus:border-[#0F5C58] focus:outline-2 focus:outline-offset-2 focus:outline-[#0F5C58]"
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="soap-p">Plan (Rencana Terapi &amp; Edukasi)</Label>
                                    <textarea
                                        id="soap-p"
                                        rows={3}
                                        value={soapForm.data.plan}
                                        onChange={(e) => soapForm.setData('plan', e.target.value)}
                                        className="w-full rounded-[8px] border border-[#9FB2AE] bg-white p-3 text-base text-[#162220] focus:border-[#0F5C58] focus:outline-2 focus:outline-offset-2 focus:outline-[#0F5C58]"
                                    />
                                </div>
                            </div>

                            {/* Diagnoses */}
                            <div className="space-y-2.5 border-t border-[#D5DFDC] pt-4">
                                <div className="flex items-center justify-between">
                                    <h3 className="text-[15px] font-semibold text-[#162220]">Diagnosis</h3>
                                    <Button type="button" variant="outline" size="sm" onClick={addDiagnosisRow}>
                                        <Plus className="size-4 stroke-[2]" aria-hidden="true" />
                                        <span>Tambah Diagnosis</span>
                                    </Button>
                                </div>
                                {soapForm.data.diagnoses.map((diag, idx) => (
                                    <div key={idx} className="grid gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3 sm:grid-cols-[120px_1fr_140px_auto] sm:items-end">
                                        <div className="space-y-1">
                                            <Label htmlFor={`diag-code-${idx}`}>Kode ICD-10</Label>
                                            <Input
                                                id={`diag-code-${idx}`}
                                                value={diag.diagnosis_code}
                                                placeholder="Mis. J00"
                                                onChange={(e) => {
                                                    const next = [...soapForm.data.diagnoses];
                                                    next[idx].diagnosis_code = e.target.value;
                                                    soapForm.setData('diagnoses', next);
                                                }}
                                                className="tabular-nums"
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label htmlFor={`diag-name-${idx}`}>Nama Diagnosis</Label>
                                            <Input
                                                id={`diag-name-${idx}`}
                                                value={diag.diagnosis_name}
                                                required
                                                onChange={(e) => {
                                                    const next = [...soapForm.data.diagnoses];
                                                    next[idx].diagnosis_name = e.target.value;
                                                    soapForm.setData('diagnoses', next);
                                                }}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label htmlFor={`diag-type-${idx}`}>Jenis</Label>
                                            <select
                                                id={`diag-type-${idx}`}
                                                value={diag.diagnosis_type}
                                                onChange={(e) => {
                                                    const next = [...soapForm.data.diagnoses];
                                                    next[idx].diagnosis_type = e.target.value;
                                                    soapForm.setData('diagnoses', next);
                                                }}
                                                className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-2.5 text-base text-[#162220]"
                                            >
                                                <option value="primary">Primer</option>
                                                <option value="secondary">Sekunder</option>
                                                <option value="working">Kerja</option>
                                            </select>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                soapForm.setData(
                                                    'diagnoses',
                                                    soapForm.data.diagnoses.filter((_, i) => i !== idx),
                                                )
                                            }
                                            aria-label="Hapus diagnosis"
                                        >
                                            <Trash2 className="size-4 stroke-[2]" aria-hidden="true" />
                                        </Button>
                                    </div>
                                ))}
                            </div>

                            {/* Clinical actions */}
                            <div className="space-y-2.5 border-t border-[#D5DFDC] pt-4">
                                <div className="flex items-center justify-between">
                                    <h3 className="text-[15px] font-semibold text-[#162220]">Tindakan Klinis (Opsional ke Tagihan)</h3>
                                    <Button type="button" variant="outline" size="sm" onClick={addActionRow}>
                                        <Plus className="size-4 stroke-[2]" aria-hidden="true" />
                                        <span>Tambah Tindakan</span>
                                    </Button>
                                </div>
                                {soapForm.data.clinical_actions.map((act, idx) => (
                                    <div key={idx} className="grid gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                                        <div className="space-y-1">
                                            <Label htmlFor={`act-name-${idx}`}>Nama Tindakan</Label>
                                            <Input
                                                id={`act-name-${idx}`}
                                                value={act.action_name}
                                                required
                                                onChange={(e) => {
                                                    const next = [...soapForm.data.clinical_actions];
                                                    next[idx].action_name = e.target.value;
                                                    soapForm.setData('clinical_actions', next);
                                                }}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label htmlFor={`act-srv-${idx}`}>Tautkan Layanan Tagihan</Label>
                                            <select
                                                id={`act-srv-${idx}`}
                                                value={act.service_id}
                                                onChange={(e) => {
                                                    const next = [...soapForm.data.clinical_actions];
                                                    next[idx].service_id = e.target.value;
                                                    soapForm.setData('clinical_actions', next);
                                                }}
                                                className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-2.5 text-base text-[#162220]"
                                            >
                                                <option value="">Tidak ditagihkan terpisah</option>
                                                {services.map((srv) => (
                                                    <option key={srv.id} value={srv.id}>
                                                        {srv.name} (Rp {srv.default_price.toLocaleString('id-ID')})
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                soapForm.setData(
                                                    'clinical_actions',
                                                    soapForm.data.clinical_actions.filter((_, i) => i !== idx),
                                                )
                                            }
                                            aria-label="Hapus tindakan"
                                        >
                                            <Trash2 className="size-4 stroke-[2]" aria-hidden="true" />
                                        </Button>
                                    </div>
                                ))}
                            </div>

                            <div className="flex flex-wrap gap-2 pt-2">
                                <Button type="submit" size="lg" disabled={soapForm.processing}>
                                    {soapForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                    <span>{editingRecordId ? 'Perbarui Draft' : 'Simpan Draft'}</span>
                                </Button>
                            </div>
                        </form>
                    )}

                    {/* Recorded RME entries */}
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Catatan RME Kunjungan Ini ({records.length})</h2>
                        {records.length === 0 ? (
                            <p className="text-[15px] text-[#465753]">Belum ada catatan RME yang dibuat untuk kunjungan ini.</p>
                        ) : (
                            <div className="space-y-4">
                                {records.map((record) => (
                                    <article key={record.id} className="space-y-3 rounded-[10px] border border-[#D5DFDC] bg-[#F8F9F7] p-4">
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <h3 className="text-base font-bold text-[#162220]">
                                                    {RECORD_TYPE_LABELS[record.record_type] ?? record.record_type}
                                                </h3>
                                                <p className="tabular-nums text-[13px] text-[#465753]">
                                                    Oleh {record.author_name} |{' '}
                                                    {record.recorded_at ? new Date(record.recorded_at).toLocaleString('id-ID') : '-'}
                                                </p>
                                            </div>
                                            <StatusTag tone={recordTone(record.status)}>
                                                {record.status === 'signed' ? 'Sah (Terkunci)' : 'Draft'}
                                            </StatusTag>
                                        </div>

                                        <dl className="grid gap-2 text-[14px] sm:grid-cols-2">
                                            <div>
                                                <dt className="font-semibold text-[#465753]">Subjektif</dt>
                                                <dd className="whitespace-pre-line text-[#162220]">{record.subjective || '-'}</dd>
                                            </div>
                                            <div>
                                                <dt className="font-semibold text-[#465753]">Objektif</dt>
                                                <dd className="whitespace-pre-line text-[#162220]">{record.objective || '-'}</dd>
                                            </div>
                                            <div>
                                                <dt className="font-semibold text-[#465753]">Assessment</dt>
                                                <dd className="whitespace-pre-line text-[#162220]">{record.assessment || '-'}</dd>
                                            </div>
                                            <div>
                                                <dt className="font-semibold text-[#465753]">Plan</dt>
                                                <dd className="whitespace-pre-line text-[#162220]">{record.plan || '-'}</dd>
                                            </div>
                                        </dl>

                                        {record.diagnoses.length > 0 && (
                                            <div className="flex flex-wrap gap-2">
                                                {record.diagnoses.map((diag, idx) => (
                                                    <StatusTag key={diag.id ?? idx} tone="teal">
                                                        {diag.diagnosis_code ? `${diag.diagnosis_code} - ` : ''}
                                                        {diag.diagnosis_name} ({diag.diagnosis_type})
                                                    </StatusTag>
                                                ))}
                                            </div>
                                        )}

                                        {record.amendments.length > 0 && (
                                            <div className="space-y-2 border-t border-[#D5DFDC] pt-3">
                                                <p className="text-[13px] font-bold text-[#0F5C58]">Riwayat Amendemen</p>
                                                {record.amendments.map((amend) => (
                                                    <div key={amend.id} className="rounded-[8px] border border-[#EAC4AA] bg-[#FDF3EC] p-3 text-[13px] text-[#7A3511]">
                                                        <p className="font-semibold">
                                                            Versi {amend.version_number} oleh {amend.author_name} (
                                                            {amend.amended_at ? new Date(amend.amended_at).toLocaleString('id-ID') : '-'})
                                                        </p>
                                                        <p>Alasan: {amend.reason}</p>
                                                        {amend.amended_content?.assessment && (
                                                            <p className="mt-1 text-[#162220]">A (baru): {amend.amended_content.assessment}</p>
                                                        )}
                                                        {amend.amended_content?.plan && (
                                                            <p className="text-[#162220]">P (baru): {amend.amended_content.plan}</p>
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        )}

                                        <div className="flex flex-wrap gap-2 pt-1">
                                            {record.status === 'draft' && permissions.canCreate && (
                                                <Button type="button" variant="outline" size="sm" onClick={() => loadDraftForEdit(record)}>
                                                    Ubah Draft
                                                </Button>
                                            )}
                                            {record.status === 'draft' && permissions.canSign && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    onClick={() => router.post(route('rme.records.sign', record.id), {}, { preserveScroll: true })}
                                                >
                                                    Sahkan Catatan RME
                                                </Button>
                                            )}
                                            {record.status === 'signed' && permissions.canAmend && (
                                                <Button type="button" variant="outline" size="sm" onClick={() => openAmendModal(record)}>
                                                    Buat Amendemen
                                                </Button>
                                            )}
                                        </div>
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>

                    {/* Prescription Panel */}
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Resep Obat Kunjungan</h2>
                        <p className="text-[14px] text-[#465753]">
                            Pembuatan resep tidak memotong stok. Pengurangan stok hanya terjadi saat penyerahan obat di unit Farmasi.
                        </p>

                        {prescriptions.length > 0 && (
                            <div className="space-y-2.5">
                                {prescriptions.map((rx) => (
                                    <div key={rx.id} className="space-y-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3.5 text-[14px]">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="tabular-nums font-bold text-[#162220]">{rx.prescription_number}</p>
                                            <StatusTag tone={rxTone(rx.status)}>{RX_STATUS_LABELS[rx.status] ?? rx.status}</StatusTag>
                                        </div>
                                        <ul className="space-y-1 text-[#465753]">
                                            {rx.items.map((item) => (
                                                <li key={item.id} className="tabular-nums">
                                                    {item.medicine_name}: {item.quantity_prescribed} {item.unit_name}
                                                    {item.frequency ? ` (${item.frequency}` : ''}
                                                    {item.duration ? `, ${item.duration})` : item.frequency ? ')' : ''}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                ))}
                            </div>
                        )}

                        {permissions.canPrescribe && (
                            <form onSubmit={submitPrescription} className="space-y-3 border-t border-[#D5DFDC] pt-4">
                                <div className="flex items-center justify-between">
                                    <h3 className="text-[15px] font-semibold text-[#162220]">Buat Resep Baru</h3>
                                    <Button type="button" variant="outline" size="sm" onClick={addRxRow} disabled={medicines.length === 0}>
                                        <Plus className="size-4 stroke-[2]" aria-hidden="true" />
                                        <span>Tambah Obat</span>
                                    </Button>
                                </div>

                                {medicines.length === 0 ? (
                                    <p className="text-[14px] text-[#465753]">Master obat belum tersedia. Tambahkan obat melalui menu Stok &amp; Obat.</p>
                                ) : (
                                    <>
                                        {rxForm.data.items.map((row, idx) => (
                                            <div key={idx} className="grid gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3 sm:grid-cols-2">
                                                <div className="space-y-1 sm:col-span-2">
                                                    <Label htmlFor={`rx-med-${idx}`}>Obat</Label>
                                                    <select
                                                        id={`rx-med-${idx}`}
                                                        value={row.medicine_id}
                                                        onChange={(e) => {
                                                            const med = medicines.find((m) => m.id === e.target.value);
                                                            const next = [...rxForm.data.items];
                                                            next[idx].medicine_id = e.target.value;
                                                            next[idx].unit_id = med?.base_unit_id ?? '';
                                                            rxForm.setData('items', next);
                                                        }}
                                                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                                    >
                                                        {medicines.map((med) => (
                                                            <option key={med.id} value={med.id}>
                                                                {med.name} (Stok: {med.available_stock} {med.unit_name})
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>
                                                <div className="space-y-1">
                                                    <Label htmlFor={`rx-qty-${idx}`}>Jumlah</Label>
                                                    <Input
                                                        id={`rx-qty-${idx}`}
                                                        type="number"
                                                        min="1"
                                                        value={row.quantity_prescribed}
                                                        onChange={(e) => {
                                                            const next = [...rxForm.data.items];
                                                            next[idx].quantity_prescribed = e.target.value;
                                                            rxForm.setData('items', next);
                                                        }}
                                                        className="tabular-nums"
                                                        required
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label htmlFor={`rx-freq-${idx}`}>Aturan Pakai</Label>
                                                    <Input
                                                        id={`rx-freq-${idx}`}
                                                        value={row.frequency}
                                                        onChange={(e) => {
                                                            const next = [...rxForm.data.items];
                                                            next[idx].frequency = e.target.value;
                                                            rxForm.setData('items', next);
                                                        }}
                                                        placeholder="Contoh: 3 x 1"
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label htmlFor={`rx-dur-${idx}`}>Durasi</Label>
                                                    <Input
                                                        id={`rx-dur-${idx}`}
                                                        value={row.duration}
                                                        onChange={(e) => {
                                                            const next = [...rxForm.data.items];
                                                            next[idx].duration = e.target.value;
                                                            rxForm.setData('items', next);
                                                        }}
                                                        placeholder="Contoh: 3 hari"
                                                    />
                                                </div>
                                                <div className="flex items-end gap-2">
                                                    <div className="flex-1 space-y-1">
                                                        <Label htmlFor={`rx-ins-${idx}`}>Instruksi</Label>
                                                        <Input
                                                            id={`rx-ins-${idx}`}
                                                            value={row.instructions}
                                                            onChange={(e) => {
                                                                const next = [...rxForm.data.items];
                                                                next[idx].instructions = e.target.value;
                                                                rxForm.setData('items', next);
                                                            }}
                                                        />
                                                    </div>
                                                    {rxForm.data.items.length > 1 && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                rxForm.setData(
                                                                    'items',
                                                                    rxForm.data.items.filter((_, i) => i !== idx),
                                                                )
                                                            }
                                                            aria-label="Hapus obat"
                                                        >
                                                            <Trash2 className="size-4 stroke-[2]" aria-hidden="true" />
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}

                                        <div className="space-y-1">
                                            <Label htmlFor="rx-notes">Catatan Resep (Opsional)</Label>
                                            <Input
                                                id="rx-notes"
                                                value={rxForm.data.notes}
                                                onChange={(e) => rxForm.setData('notes', e.target.value)}
                                            />
                                        </div>

                                        <Button type="submit" variant="secondary" disabled={rxForm.processing}>
                                            Kirim Resep ke Farmasi
                                        </Button>
                                    </>
                                )}
                            </form>
                        )}
                    </section>

                    {/* Laboratory Order & Results Panel */}
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Order &amp; Hasil Laboratorium</h2>

                        {labOrders.length === 0 ? (
                            <p className="text-[14px] text-[#465753]">Belum ada order laboratorium untuk kunjungan ini.</p>
                        ) : (
                            <div className="space-y-3">
                                {labOrders.map((order) => (
                                    <div key={order.id} className="space-y-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3.5 text-[14px]">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="tabular-nums font-bold text-[#162220]">{order.order_number}</p>
                                                {order.priority === 'urgent' && <StatusTag tone="warning">Urgent</StatusTag>}
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <StatusTag tone={order.status === 'validated' ? 'success' : order.status === 'cancelled' || order.status === 'rejected' ? 'danger' : 'teal'}>
                                                    {order.status}
                                                </StatusTag>
                                                {order.has_final_result && permissions.canViewLab && (
                                                    <Button asChild variant="outline" size="sm">
                                                        <Link href={route('lab.orders.print', order.id)}>Cetak Hasil Lab</Link>
                                                    </Button>
                                                )}
                                            </div>
                                        </div>
                                        <ul className="space-y-1.5 text-[#162220]">
                                            {order.items.map((item) => (
                                                <li key={item.id} className="flex flex-wrap items-center justify-between gap-2">
                                                    <span>{item.test_name}</span>
                                                    {item.result ? (
                                                        <span className="tabular-nums font-semibold text-[#145336]">
                                                            {item.result.result_numeric !== null
                                                                ? `${item.result.result_numeric} ${item.result.result_unit ?? ''}`
                                                                : item.result.result_text ?? '-'}
                                                            {item.result.version_count > 0 ? ' (Terkoreksi)' : ''}
                                                        </span>
                                                    ) : (
                                                        <span className="text-[13px] text-[#465753]">
                                                            {item.result_status === 'draft' ? 'Menunggu validasi' : item.status}
                                                        </span>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                ))}
                            </div>
                        )}

                        {permissions.canOrderLab && (
                            <form onSubmit={submitLabOrder} className="space-y-3 border-t border-[#D5DFDC] pt-4">
                                <h3 className="text-[15px] font-semibold text-[#162220]">Buat Order Laboratorium</h3>
                                {labTests.length === 0 ? (
                                    <p className="text-[14px] text-[#465753]">Master pemeriksaan laboratorium belum tersedia.</p>
                                ) : (
                                    <>
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            {labTests.map((test) => {
                                                const checked = labForm.data.test_ids.includes(test.id);
                                                return (
                                                    <label
                                                        key={test.id}
                                                        className="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-3 py-2 text-[14px]"
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            checked={checked}
                                                            onChange={() => toggleLabTest(test.id)}
                                                            className="h-4 w-4 accent-[#0F5C58]"
                                                        />
                                                        <span className="min-w-0 flex-1">
                                                            <span className="block font-medium text-[#162220]">{test.name}</span>
                                                            <span className="tabular-nums text-[12px] text-[#465753]">
                                                                Rp {test.default_price.toLocaleString('id-ID')}
                                                            </span>
                                                        </span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                        {labForm.errors.test_ids && <p className="text-[13px] text-[#912018]">{labForm.errors.test_ids}</p>}
                                        <div className="grid gap-3 sm:grid-cols-[180px_1fr]">
                                            <div className="space-y-1">
                                                <Label htmlFor="lab-priority">Prioritas</Label>
                                                <select
                                                    id="lab-priority"
                                                    value={labForm.data.priority}
                                                    onChange={(e) => labForm.setData('priority', e.target.value as 'routine' | 'urgent')}
                                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                                >
                                                    <option value="routine">Rutin</option>
                                                    <option value="urgent">Urgent</option>
                                                </select>
                                            </div>
                                            <div className="space-y-1">
                                                <Label htmlFor="lab-notes">Indikasi / Catatan (Opsional)</Label>
                                                <Input
                                                    id="lab-notes"
                                                    value={labForm.data.notes}
                                                    onChange={(e) => labForm.setData('notes', e.target.value)}
                                                />
                                            </div>
                                        </div>
                                        <Button type="submit" variant="secondary" disabled={labForm.processing || labForm.data.test_ids.length === 0}>
                                            Kirim Order Laboratorium
                                        </Button>
                                    </>
                                )}
                            </form>
                        )}
                    </section>
                </div>
            </div>

            {/* Amendment Modal */}
            {amendTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="amend-title">
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setAmendTarget(null)} />
                    <form
                        onSubmit={submitAmend}
                        className="relative z-10 max-h-[90dvh] w-full max-w-[560px] space-y-4 overflow-y-auto rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg"
                    >
                        <div className="flex items-start justify-between gap-3">
                            <h2 id="amend-title" className="text-lg font-bold text-[#162220]">
                                Amendemen Catatan RME Sah
                            </h2>
                            <Button type="button" variant="outline" size="sm" onClick={() => setAmendTarget(null)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>

                        <AlertBanner tone="warning">
                            Catatan asli tetap terkunci dan tidak berubah. Amendemen disimpan sebagai versi baru pada riwayat audit.
                        </AlertBanner>

                        <div className="space-y-1.5">
                            <Label htmlFor="am-reason">Alasan Amendemen (Wajib)</Label>
                            <Input
                                id="am-reason"
                                value={amendForm.data.reason}
                                onChange={(e) => amendForm.setData('reason', e.target.value)}
                                placeholder="Jelaskan alasan koreksi atau tambahan catatan klinis"
                                required
                            />
                            {amendForm.errors.reason && <p className="text-[14px] font-medium text-[#912018]">{amendForm.errors.reason}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="am-s">Subjektif (Pembaruan)</Label>
                            <textarea
                                id="am-s"
                                rows={2}
                                value={amendForm.data.subjective}
                                onChange={(e) => amendForm.setData('subjective', e.target.value)}
                                className="w-full rounded-[8px] border border-[#9FB2AE] bg-white p-3 text-base text-[#162220]"
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="am-a">Assessment (Pembaruan)</Label>
                            <textarea
                                id="am-a"
                                rows={2}
                                value={amendForm.data.assessment}
                                onChange={(e) => amendForm.setData('assessment', e.target.value)}
                                className="w-full rounded-[8px] border border-[#9FB2AE] bg-white p-3 text-base text-[#162220]"
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="am-p">Plan (Pembaruan)</Label>
                            <textarea
                                id="am-p"
                                rows={2}
                                value={amendForm.data.plan}
                                onChange={(e) => amendForm.setData('plan', e.target.value)}
                                className="w-full rounded-[8px] border border-[#9FB2AE] bg-white p-3 text-base text-[#162220]"
                            />
                        </div>

                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <Button type="button" variant="outline" onClick={() => setAmendTarget(null)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={amendForm.processing}>
                                Simpan Amendemen
                            </Button>
                        </div>
                    </form>
                </div>
            )}
        </ClinicShell>
    );
}
