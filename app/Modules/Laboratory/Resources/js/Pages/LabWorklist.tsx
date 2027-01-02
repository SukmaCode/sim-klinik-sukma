import { AlertBanner } from '@/components/clinic/AlertBanner';
import { DataState } from '@/components/clinic/DataState';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Loader2, X } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface OrderQueueRow {
    id: string;
    order_number: string;
    visit_id: string;
    visit_number: string;
    patient_name: string;
    patient_number: string;
    ordered_by_name: string;
    status: string;
    priority: string;
    ordered_at: string | null;
    item_count: number;
}

interface SampleRow {
    id: string;
    sample_code: string;
    specimen_type: string;
    status: string;
    rejection_reason: string | null;
    collector_name: string;
    collected_at: string | null;
}

interface ResultVersionRow {
    id: string;
    version_number: number;
    previous_result: Record<string, string | number | null>;
    corrected_result: Record<string, string | number | null>;
    correction_reason: string;
    corrector_name: string;
    corrected_at: string | null;
}

interface LabResultRow {
    id: string;
    result_text: string | null;
    result_numeric: number | null;
    result_unit: string | null;
    reference_min: number | null;
    reference_max: number | null;
    qualitative_flag: string | null;
    interpretation: string | null;
    status: string;
    enterer_name: string;
    validator_name: string | null;
    entered_at: string | null;
    validated_at: string | null;
    versions: ResultVersionRow[];
}

interface OrderItemDetail {
    id: string;
    test_code: string;
    test_name: string;
    specimen_type: string | null;
    default_unit: string | null;
    reference_range: string | null;
    price_snapshot: number;
    status: string;
    sample: {
        sample_code: string;
        status: string;
        rejection_reason: string | null;
    } | null;
    result: LabResultRow | null;
}

interface LabWorklistProps {
    statusFilter: string;
    priorityFilter: string;
    orders: OrderQueueRow[];
    selected: {
        id: string;
        order_number: string;
        visit_id: string;
        visit_number: string;
        patient_name: string;
        patient_number: string;
        ordered_by_name: string;
        status: string;
        priority: string;
        ordered_at: string | null;
        completed_at: string | null;
        notes: string | null;
        has_final_result: boolean;
        samples: SampleRow[];
        items: OrderItemDetail[];
    } | null;
    permissions: {
        canEnter: boolean;
        canValidate: boolean;
        canCancel: boolean;
        canManageTests: boolean;
    };
}

const ORDER_STATUS_LABELS: Record<string, string> = {
    ordered: 'Order Baru',
    sample_collected: 'Sampel Diterima',
    processing: 'Diproses',
    validated: 'Tervalidasi',
    cancelled: 'Dibatalkan',
    rejected: 'Sampel Ditolak',
    needs_recollection: 'Ambil Ulang Sampel',
};

function statusTone(status: string): StatusTone {
    if (status === 'validated') return 'success';
    if (status === 'cancelled' || status === 'rejected') return 'danger';
    if (status === 'needs_recollection' || status === 'processing') return 'warning';
    return 'teal';
}

function flagLabel(flag: string | null): string {
    switch (flag) {
        case 'normal':
            return 'Normal';
        case 'low':
            return 'Rendah';
        case 'high':
            return 'Tinggi';
        case 'critical':
            return 'Kritis';
        case 'abnormal':
            return 'Abnormal';
        default:
            return '-';
    }
}

export default function LabWorklist({ statusFilter, priorityFilter, orders, selected, permissions }: LabWorklistProps) {
    const [correctTarget, setCorrectTarget] = useState<{ item: OrderItemDetail; result: LabResultRow } | null>(null);
    const [cancelOpen, setCancelOpen] = useState(false);

    const sampleForm = useForm({
        specimen_type: 'Darah EDTA',
        status: 'received',
        rejection_reason: '',
    });

    const cancelForm = useForm<{ reason: string; order?: string }>({
        reason: '',
    });

    const correctForm = useForm({
        correction_reason: '',
        result_text: '',
        result_numeric: '',
        result_unit: '',
        reference_min: '',
        reference_max: '',
        qualitative_flag: 'normal',
        interpretation: '',
    });

    useEffect(() => {
        if (!selected) return;
        const firstSpecimen = selected.items.find((i) => i.specimen_type)?.specimen_type ?? 'Darah EDTA';
        sampleForm.setData({
            specimen_type: firstSpecimen,
            status: 'received',
            rejection_reason: '',
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selected?.id]);

    useEffect(() => {
        if (!correctTarget && !cancelOpen) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setCorrectTarget(null);
                setCancelOpen(false);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [correctTarget, cancelOpen]);

    const openCorrection = (item: OrderItemDetail, result: LabResultRow) => {
        correctForm.setData({
            correction_reason: '',
            result_text: result.result_text ?? '',
            result_numeric: result.result_numeric !== null ? String(result.result_numeric) : '',
            result_unit: result.result_unit ?? item.default_unit ?? '',
            reference_min: result.reference_min !== null ? String(result.reference_min) : '',
            reference_max: result.reference_max !== null ? String(result.reference_max) : '',
            qualitative_flag: result.qualitative_flag ?? 'normal',
            interpretation: result.interpretation ?? '',
        });
        setCorrectTarget({ item, result });
    };

    const submitSample: FormEventHandler = (event) => {
        event.preventDefault();
        if (!selected) return;
        sampleForm.post(route('lab.orders.samples.store', selected.id), {
            preserveScroll: true,
        });
    };

    const submitCancel: FormEventHandler = (event) => {
        event.preventDefault();
        if (!selected) return;
        cancelForm.post(route('lab.orders.cancel', selected.id), {
            preserveScroll: true,
            onSuccess: () => setCancelOpen(false),
        });
    };

    const submitCorrection: FormEventHandler = (event) => {
        event.preventDefault();
        if (!correctTarget) return;
        correctForm.post(route('lab.results.correct', correctTarget.result.id), {
            preserveScroll: true,
            onSuccess: () => setCorrectTarget(null),
        });
    };

    const canRecordSample =
        permissions.canEnter && selected !== null && !['validated', 'cancelled'].includes(selected.status);

    const canCancelOrder =
        permissions.canCancel && selected !== null && !['validated', 'cancelled'].includes(selected.status);

    return (
        <ClinicShell
            title="Laboratorium"
            subtitle="Antrean order pemeriksaan, pencatatan sampel, input hasil, validasi final, dan riwayat koreksi berversi."
            actions={
                <Button asChild variant="outline">
                    <Link href={route('lab.tests.index')}>Master Pemeriksaan Lab</Link>
                </Button>
            }
        >
            <Head title="Laboratorium" />

            <div className="flex flex-wrap items-center gap-2">
                {[
                    { key: 'active', label: 'Antrean Aktif' },
                    { key: 'done', label: 'Selesai / Batal' },
                    { key: 'all', label: 'Semua Order' },
                ].map((tab) => (
                    <Button
                        key={tab.key}
                        type="button"
                        variant={statusFilter === tab.key ? 'default' : 'outline'}
                        onClick={() =>
                            router.get(route('lab.index'), { status: tab.key, priority: priorityFilter }, { preserveState: false })
                        }
                    >
                        {tab.label}
                    </Button>
                ))}
                <select
                    aria-label="Filter prioritas order lab"
                    value={priorityFilter}
                    onChange={(e) => router.get(route('lab.index'), { status: statusFilter, priority: e.target.value })}
                    className="flex h-11 rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-[15px] text-[#162220]"
                >
                    <option value="all">Semua Prioritas</option>
                    <option value="urgent">Prioritas Urgent</option>
                    <option value="routine">Rutin</option>
                </select>
            </div>

            {orders.length === 0 ? (
                <DataState
                    variant="empty"
                    title="Belum ada order laboratorium pada filter ini"
                    description="Order pemeriksaan yang dikirim dokter dari lembar RME akan tampil di daftar kerja laboratorium."
                />
            ) : (
                <div className="grid gap-6 lg:grid-cols-[40fr_60fr]">
                    {/* Left: Order Queue */}
                    <section className="space-y-3">
                        <h2 className="text-lg font-bold text-[#162220]">Antrean Order ({orders.length})</h2>
                        <div className="space-y-2.5">
                            {orders.map((row) => {
                                const isSelected = selected?.id === row.id;
                                return (
                                    <button
                                        key={row.id}
                                        type="button"
                                        onClick={() =>
                                            router.get(
                                                route('lab.index'),
                                                { status: statusFilter, priority: priorityFilter, order_id: row.id },
                                                { preserveScroll: true },
                                            )
                                        }
                                        className={
                                            isSelected
                                                ? 'w-full rounded-[12px] border-2 border-[#0F5C58] bg-[#E7F1EF] p-4 text-left'
                                                : 'w-full rounded-[12px] border border-[#D5DFDC] bg-white p-4 text-left hover:bg-[#F8F9F7]'
                                        }
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <p className="tabular-nums text-[13px] font-bold text-[#0F5C58]">{row.order_number}</p>
                                                <p className="text-base font-bold text-[#162220]">{row.patient_name}</p>
                                                <p className="tabular-nums text-[13px] text-[#465753]">
                                                    {row.patient_number} | {row.item_count} tes
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap gap-1.5">
                                                {row.priority === 'urgent' && <StatusTag tone="warning">Urgent</StatusTag>}
                                                <StatusTag tone={statusTone(row.status)}>
                                                    {ORDER_STATUS_LABELS[row.status] ?? row.status}
                                                </StatusTag>
                                            </div>
                                        </div>
                                        <p className="mt-1.5 text-[13px] text-[#465753]">Pengirim: {row.ordered_by_name}</p>
                                    </button>
                                );
                            })}
                        </div>
                    </section>

                    {/* Right: Sample & Result Detail */}
                    <section className="space-y-6 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        {!selected ? (
                            <p className="text-[15px] text-[#465753]">Pilih order laboratorium di sebelah kiri untuk memproses sampel dan hasil.</p>
                        ) : (
                            <>
                                <div className="flex flex-wrap items-start justify-between gap-3 border-b border-[#D5DFDC] pb-4">
                                    <div>
                                        <p className="tabular-nums text-[13px] font-bold text-[#0F5C58]">
                                            {selected.order_number} | Kunjungan {selected.visit_number}
                                        </p>
                                        <h2 className="text-xl font-bold text-[#162220]">{selected.patient_name}</h2>
                                        <p className="text-[14px] text-[#465753]">
                                            No. RM: <span className="tabular-nums">{selected.patient_number}</span> | Dokter: {selected.ordered_by_name}
                                        </p>
                                        {selected.notes && <p className="mt-1 text-[14px] text-[#162220]">Catatan: {selected.notes}</p>}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {selected.priority === 'urgent' && <StatusTag tone="warning">Urgent</StatusTag>}
                                        <StatusTag tone={statusTone(selected.status)}>
                                            {ORDER_STATUS_LABELS[selected.status] ?? selected.status}
                                        </StatusTag>
                                    </div>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    {selected.has_final_result && (
                                        <Button asChild variant="outline" size="sm">
                                            <Link href={route('lab.orders.print', selected.id)}>Cetak Hasil Lab</Link>
                                        </Button>
                                    )}
                                    {canCancelOrder && (
                                        <Button type="button" variant="destructive" size="sm" onClick={() => setCancelOpen(true)}>
                                            Batalkan Order
                                        </Button>
                                    )}
                                </div>

                                {/* Sample Recording */}
                                {canRecordSample && (
                                    <form onSubmit={submitSample} className="space-y-3 rounded-[10px] border border-[#D5DFDC] bg-[#F8F9F7] p-4">
                                        <h3 className="text-base font-bold text-[#162220]">Catat / Verifikasi Sampel</h3>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <div className="space-y-1">
                                                <Label htmlFor="smp-type">Jenis Spesimen</Label>
                                                <Input
                                                    id="smp-type"
                                                    value={sampleForm.data.specimen_type}
                                                    onChange={(e) => sampleForm.setData('specimen_type', e.target.value)}
                                                    required
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label htmlFor="smp-status">Status Sampel</Label>
                                                <select
                                                    id="smp-status"
                                                    value={sampleForm.data.status}
                                                    onChange={(e) => sampleForm.setData('status', e.target.value)}
                                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                                >
                                                    <option value="collected">Diambil</option>
                                                    <option value="received">Diterima Lab</option>
                                                    <option value="needs_recollection">Perlu Pengambilan Ulang</option>
                                                    <option value="rejected">Ditolak</option>
                                                </select>
                                            </div>
                                        </div>
                                        {['rejected', 'needs_recollection'].includes(sampleForm.data.status) && (
                                            <div className="space-y-1">
                                                <Label htmlFor="smp-reason">Alasan Penolakan / Pengambilan Ulang (Wajib)</Label>
                                                <Input
                                                    id="smp-reason"
                                                    value={sampleForm.data.rejection_reason}
                                                    onChange={(e) => sampleForm.setData('rejection_reason', e.target.value)}
                                                    placeholder="Misal: Sampel lisis atau volume tidak mencukupi"
                                                    required
                                                />
                                                {sampleForm.errors.rejection_reason && (
                                                    <p className="text-[13px] text-[#912018]">{sampleForm.errors.rejection_reason}</p>
                                                )}
                                            </div>
                                        )}
                                        <Button type="submit" variant="secondary" disabled={sampleForm.processing}>
                                            {sampleForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                            <span>Simpan Status Sampel</span>
                                        </Button>
                                    </form>
                                )}

                                {selected.samples.length > 0 && (
                                    <div className="space-y-2">
                                        <h3 className="text-[15px] font-bold text-[#162220]">Riwayat Sampel ({selected.samples.length})</h3>
                                        <ul className="space-y-1.5 text-[13px]">
                                            {selected.samples.map((smp) => (
                                                <li
                                                    key={smp.id}
                                                    className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-3 py-2"
                                                >
                                                    <div>
                                                        <span className="tabular-nums font-semibold text-[#162220]">{smp.sample_code}</span> |{' '}
                                                        {smp.specimen_type} ({smp.collector_name})
                                                        {smp.rejection_reason && (
                                                            <p className="text-[#8C3F16]">Alasan: {smp.rejection_reason}</p>
                                                        )}
                                                    </div>
                                                    <StatusTag tone={statusTone(smp.status)}>{smp.status}</StatusTag>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}

                                {/* Test Items & Result Entry */}
                                <div className="space-y-4">
                                    <h3 className="text-base font-bold text-[#162220]">Item Pemeriksaan &amp; Hasil ({selected.items.length})</h3>
                                    {selected.items.map((item) => (
                                        <LabItemCard
                                            key={`${item.id}-${item.result?.status ?? 'none'}-${item.result?.versions.length ?? 0}`}
                                            item={item}
                                            orderStatus={selected.status}
                                            canEnter={permissions.canEnter}
                                            canValidate={permissions.canValidate}
                                            onOpenCorrection={openCorrection}
                                        />
                                    ))}
                                </div>
                            </>
                        )}
                    </section>
                </div>
            )}

            {/* Correction Modal */}
            {correctTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="lab-correct-title">
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setCorrectTarget(null)} />
                    <form
                        onSubmit={submitCorrection}
                        className="relative z-10 max-h-[90dvh] w-full max-w-[540px] space-y-4 overflow-y-auto rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg"
                    >
                        <div className="flex items-start justify-between gap-2">
                            <h2 id="lab-correct-title" className="text-lg font-bold text-[#162220]">
                                Koreksi Hasil Tervalidasi: {correctTarget.item.test_name}
                            </h2>
                            <Button type="button" variant="outline" size="sm" onClick={() => setCorrectTarget(null)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>

                        <AlertBanner tone="warning">
                            Hasil sebelumnya tetap tersimpan di riwayat versi append-only dan tidak akan hilang.
                        </AlertBanner>

                        <div className="space-y-1.5">
                            <Label htmlFor="cr-reason">Alasan Koreksi (Wajib Audit)</Label>
                            <Input
                                id="cr-reason"
                                value={correctForm.data.correction_reason}
                                onChange={(e) => correctForm.setData('correction_reason', e.target.value)}
                                required
                            />
                            {correctForm.errors.correction_reason && (
                                <p className="text-[13px] text-[#912018]">{correctForm.errors.correction_reason}</p>
                            )}
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="cr-num">Hasil Angka</Label>
                                <Input
                                    id="cr-num"
                                    type="number"
                                    step="any"
                                    value={correctForm.data.result_numeric}
                                    onChange={(e) => correctForm.setData('result_numeric', e.target.value)}
                                    className="tabular-nums"
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="cr-unit">Satuan</Label>
                                <Input
                                    id="cr-unit"
                                    value={correctForm.data.result_unit}
                                    onChange={(e) => correctForm.setData('result_unit', e.target.value)}
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="cr-min">Rujukan Min</Label>
                                <Input
                                    id="cr-min"
                                    type="number"
                                    step="any"
                                    value={correctForm.data.reference_min}
                                    onChange={(e) => correctForm.setData('reference_min', e.target.value)}
                                    className="tabular-nums"
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="cr-max">Rujukan Maks</Label>
                                <Input
                                    id="cr-max"
                                    type="number"
                                    step="any"
                                    value={correctForm.data.reference_max}
                                    onChange={(e) => correctForm.setData('reference_max', e.target.value)}
                                    className="tabular-nums"
                                />
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="cr-text">Hasil Teks / Kualitatif</Label>
                                <Input
                                    id="cr-text"
                                    value={correctForm.data.result_text}
                                    onChange={(e) => correctForm.setData('result_text', e.target.value)}
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="cr-flag">Penanda</Label>
                                <select
                                    id="cr-flag"
                                    value={correctForm.data.qualitative_flag}
                                    onChange={(e) => correctForm.setData('qualitative_flag', e.target.value)}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                >
                                    <option value="normal">Normal</option>
                                    <option value="low">Rendah</option>
                                    <option value="high">Tinggi</option>
                                    <option value="abnormal">Abnormal</option>
                                    <option value="critical">Kritis</option>
                                </select>
                            </div>
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="cr-interp">Interpretasi</Label>
                            <Input
                                id="cr-interp"
                                value={correctForm.data.interpretation}
                                onChange={(e) => correctForm.setData('interpretation', e.target.value)}
                            />
                        </div>

                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => setCorrectTarget(null)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={correctForm.processing}>
                                Simpan Versi Koreksi
                            </Button>
                        </div>
                    </form>
                </div>
            )}

            {/* Cancel Order Modal */}
            {cancelOpen && selected && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="lab-cancel-title">
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setCancelOpen(false)} />
                    <form
                        onSubmit={submitCancel}
                        className="relative z-10 w-full max-w-[460px] space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg"
                    >
                        <div className="flex items-start justify-between gap-2">
                            <h2 id="lab-cancel-title" className="text-lg font-bold text-[#162220]">
                                Batalkan Order {selected.order_number}
                            </h2>
                            <Button type="button" variant="outline" size="sm" onClick={() => setCancelOpen(false)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="lab-cancel-reason">Alasan Pembatalan (Wajib Audit)</Label>
                            <Input
                                id="lab-cancel-reason"
                                value={cancelForm.data.reason}
                                onChange={(e) => cancelForm.setData('reason', e.target.value)}
                                required
                            />
                            {cancelForm.errors.order && <p className="text-[13px] text-[#912018]">{cancelForm.errors.order}</p>}
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => setCancelOpen(false)}>
                                Tutup
                            </Button>
                            <Button type="submit" variant="destructive" disabled={cancelForm.processing}>
                                Konfirmasi Batalkan
                            </Button>
                        </div>
                    </form>
                </div>
            )}
        </ClinicShell>
    );
}

interface LabItemCardProps {
    item: OrderItemDetail;
    orderStatus: string;
    canEnter: boolean;
    canValidate: boolean;
    onOpenCorrection: (item: OrderItemDetail, result: LabResultRow) => void;
}

function LabItemCard({ item, orderStatus, canEnter, canValidate, onOpenCorrection }: LabItemCardProps) {
    const result = item.result;
    const isFinal = result !== null && ['validated', 'corrected'].includes(result.status);
    const isClosed = ['cancelled', 'rejected'].includes(item.status) || ['cancelled', 'rejected'].includes(orderStatus);

    const form = useForm({
        result_text: result?.result_text ?? '',
        result_numeric: result?.result_numeric !== null && result?.result_numeric !== undefined ? String(result.result_numeric) : '',
        result_unit: result?.result_unit ?? item.default_unit ?? '',
        reference_min: result?.reference_min !== null && result?.reference_min !== undefined ? String(result.reference_min) : '',
        reference_max: result?.reference_max !== null && result?.reference_max !== undefined ? String(result.reference_max) : '',
        qualitative_flag: result?.qualitative_flag ?? 'normal',
        interpretation: result?.interpretation ?? '',
    });

    const submitResult: FormEventHandler = (event) => {
        event.preventDefault();
        form.post(route('lab.items.result.save', item.id), { preserveScroll: true });
    };

    return (
        <article className="space-y-3 rounded-[10px] border border-[#D5DFDC] bg-[#F8F9F7] p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p className="tabular-nums text-[12px] font-semibold text-[#0F5C58]">{item.test_code}</p>
                    <h4 className="text-base font-bold text-[#162220]">{item.test_name}</h4>
                    <p className="text-[13px] text-[#465753]">
                        Rujukan master: {item.reference_range ?? '-'} | Satuan: {item.default_unit ?? '-'}
                    </p>
                </div>
                <StatusTag tone={statusTone(item.status)}>{ORDER_STATUS_LABELS[item.status] ?? item.status}</StatusTag>
            </div>

            {isFinal && result && (
                <div className="space-y-2 rounded-[8px] border border-[#D5DFDC] bg-white p-3.5 text-[14px]">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="tabular-nums text-base font-bold text-[#162220]">
                            {result.result_numeric !== null ? `${result.result_numeric} ${result.result_unit ?? ''}` : result.result_text ?? '-'}
                        </p>
                        <StatusTag tone={result.qualitative_flag === 'critical' ? 'danger' : result.qualitative_flag === 'normal' ? 'success' : 'warning'}>
                            {flagLabel(result.qualitative_flag)}
                        </StatusTag>
                    </div>
                    {result.result_numeric !== null && result.result_text && <p className="text-[#162220]">Catatan hasil: {result.result_text}</p>}
                    {result.interpretation && <p className="text-[#465753]">Interpretasi: {result.interpretation}</p>}
                    <p className="tabular-nums text-[12px] text-[#465753]">
                        Status: {result.status === 'corrected' ? 'Terkoreksi' : 'Final'} | Validator: {result.validator_name ?? '-'} |{' '}
                        {result.validated_at ? new Date(result.validated_at).toLocaleString('id-ID') : '-'}
                    </p>

                    {result.versions.length > 0 && (
                        <div className="space-y-1.5 border-t border-[#D5DFDC] pt-2">
                            <p className="text-[12px] font-bold text-[#8C3F16]">Riwayat Koreksi ({result.versions.length})</p>
                            {result.versions.map((ver) => (
                                <div key={ver.id} className="rounded-[6px] border border-[#EAC4AA] bg-[#FDF3EC] px-2.5 py-2 text-[12px] text-[#7A3511]">
                                    <p className="font-semibold">
                                        Versi {ver.version_number} oleh {ver.corrector_name} (
                                        {ver.corrected_at ? new Date(ver.corrected_at).toLocaleString('id-ID') : '-'})
                                    </p>
                                    <p>Alasan: {ver.correction_reason}</p>
                                </div>
                            ))}
                        </div>
                    )}

                    {canValidate && (
                        <div className="pt-1">
                            <Button type="button" variant="outline" size="sm" onClick={() => onOpenCorrection(item, result)}>
                                Koreksi Hasil Tervalidasi
                            </Button>
                        </div>
                    )}
                </div>
            )}

            {!isFinal && !isClosed && canEnter && (
                <form onSubmit={submitResult} className="space-y-3 border-t border-[#D5DFDC] pt-3">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="space-y-1">
                            <Label htmlFor={`res-num-${item.id}`}>Hasil Angka</Label>
                            <Input
                                id={`res-num-${item.id}`}
                                type="number"
                                step="any"
                                value={form.data.result_numeric}
                                onChange={(e) => form.setData('result_numeric', e.target.value)}
                                className="tabular-nums"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor={`res-unit-${item.id}`}>Satuan</Label>
                            <Input
                                id={`res-unit-${item.id}`}
                                value={form.data.result_unit}
                                onChange={(e) => form.setData('result_unit', e.target.value)}
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor={`res-min-${item.id}`}>Rujukan Min</Label>
                            <Input
                                id={`res-min-${item.id}`}
                                type="number"
                                step="any"
                                value={form.data.reference_min}
                                onChange={(e) => form.setData('reference_min', e.target.value)}
                                className="tabular-nums"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor={`res-max-${item.id}`}>Rujukan Maks</Label>
                            <Input
                                id={`res-max-${item.id}`}
                                type="number"
                                step="any"
                                value={form.data.reference_max}
                                onChange={(e) => form.setData('reference_max', e.target.value)}
                                className="tabular-nums"
                            />
                            {form.errors.reference_max && <p className="text-[13px] text-[#912018]">{form.errors.reference_max}</p>}
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor={`res-text-${item.id}`}>Hasil Teks / Kualitatif</Label>
                            <Input
                                id={`res-text-${item.id}`}
                                value={form.data.result_text}
                                onChange={(e) => form.setData('result_text', e.target.value)}
                                placeholder="Misal: Negatif / Positif"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor={`res-flag-${item.id}`}>Penanda Hasil</Label>
                            <select
                                id={`res-flag-${item.id}`}
                                value={form.data.qualitative_flag}
                                onChange={(e) => form.setData('qualitative_flag', e.target.value)}
                                className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                            >
                                <option value="normal">Normal</option>
                                <option value="low">Rendah</option>
                                <option value="high">Tinggi</option>
                                <option value="abnormal">Abnormal</option>
                                <option value="critical">Kritis</option>
                            </select>
                        </div>
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor={`res-interp-${item.id}`}>Interpretasi / Catatan Lab</Label>
                        <Input
                            id={`res-interp-${item.id}`}
                            value={form.data.interpretation}
                            onChange={(e) => form.setData('interpretation', e.target.value)}
                        />
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" variant="secondary" disabled={form.processing}>
                            Simpan Draft Hasil
                        </Button>
                        {result && result.status === 'draft' && canValidate && (
                            <Button
                                type="button"
                                onClick={() => router.post(route('lab.results.validate', result.id), {}, { preserveScroll: true })}
                            >
                                Validasi Hasil Final
                            </Button>
                        )}
                    </div>
                </form>
            )}
        </article>
    );
}
