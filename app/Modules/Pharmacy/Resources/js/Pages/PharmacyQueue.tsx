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

interface QueueRow {
    id: string;
    prescription_number: string;
    visit_id: string;
    visit_number: string;
    patient_id: string;
    patient_name: string;
    patient_number: string;
    allergies: string[];
    prescriber_name: string;
    status: string;
    prescribed_at: string | null;
    notes: string | null;
    item_count: number;
}

interface BatchOption {
    id: string;
    batch_number: string;
    expiry_date: string | null;
    received_date: string;
    available_quantity: number;
    on_hand_quantity: number;
    days_to_expiry: number | null;
    expiring_soon: boolean;
    status: string;
}

interface SelectedItem {
    id: string;
    medicine_id: string;
    medicine_name: string;
    unit_name: string;
    unit_price: number;
    quantity_prescribed: number;
    quantity_dispensed: number;
    remaining_quantity: number;
    dosage: string | null;
    frequency: string | null;
    duration: string | null;
    instructions: string | null;
    status: string;
    batches: BatchOption[];
}

interface DispensingHistoryRow {
    id: string;
    dispensing_number: string;
    status: string;
    dispenser_name: string;
    dispensed_at: string | null;
    cancellation_reason: string | null;
    items: Array<{ medicine_name: string; quantity_dispensed: number }>;
}

interface PharmacyQueueProps {
    statusFilter: string;
    queue: QueueRow[];
    selected: {
        id: string;
        prescription_number: string;
        visit_id: string;
        visit_number: string;
        patient_name: string;
        patient_number: string;
        allergies: string[];
        prescriber_name: string;
        status: string;
        prescribed_at: string | null;
        notes: string | null;
        items: SelectedItem[];
        dispensings?: DispensingHistoryRow[];
    } | null;
    canDispense: boolean;
}

const RX_LABELS: Record<string, string> = {
    created: 'Dibuat',
    queued: 'Antre',
    processing: 'Diproses',
    partially_dispensed: 'Sebagian',
    dispensed: 'Selesai',
    cancelled: 'Dibatalkan',
};

function rxTone(status: string): StatusTone {
    if (status === 'dispensed') return 'success';
    if (status === 'partially_dispensed' || status === 'processing') return 'warning';
    if (status === 'cancelled') return 'danger';
    return 'teal';
}

export default function PharmacyQueue({ statusFilter, queue, selected, canDispense }: PharmacyQueueProps) {
    const [cancelTarget, setCancelTarget] = useState<DispensingHistoryRow | null>(null);
    const cancelForm = useForm<{ reason: string; dispensing?: string }>({ reason: '' });

    const form = useForm<{
        notes: string;
        items: Array<{
            prescription_item_id: string;
            medicine_batch_id: string;
            quantity_dispensed: string;
            mark_unavailable: boolean;
        }>;
    }>({
        notes: '',
        items: [],
    });

    useEffect(() => {
        if (!selected) {
            form.setData({ notes: '', items: [] });
            return;
        }

        form.setData({
            notes: '',
            items: selected.items.map((item) => {
                const firstBatch = item.batches[0];
                const defaultQty =
                    item.status === 'dispensed' || item.status === 'unavailable' || !firstBatch
                        ? '0'
                        : String(Math.min(item.remaining_quantity, firstBatch.available_quantity));

                return {
                    prescription_item_id: item.id,
                    medicine_batch_id: firstBatch?.id ?? '',
                    quantity_dispensed: defaultQty,
                    mark_unavailable: false,
                };
            }),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selected?.id]);

    const submitDispense: FormEventHandler = (event) => {
        event.preventDefault();
        if (!selected) return;

        form.post(route('pharmacy.prescriptions.dispense', selected.id), {
            preserveScroll: true,
        });
    };

    const submitCancelDispensing: FormEventHandler = (event) => {
        event.preventDefault();
        if (!cancelTarget) return;

        cancelForm.post(route('pharmacy.dispensings.cancel', cancelTarget.id), {
            preserveScroll: true,
            onSuccess: () => {
                setCancelTarget(null);
                cancelForm.reset('reason');
            },
        });
    };

    useEffect(() => {
        if (!cancelTarget) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setCancelTarget(null);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [cancelTarget]);

    return (
        <ClinicShell
            title="Farmasi & Resep"
            subtitle="Antrean resep masuk dengan pemilihan batch FEFO dan pemotongan stok saat penyerahan."
            actions={
                <Button asChild variant="outline">
                    <Link href={route('pharmacy.inventory.index')}>Kelola Stok &amp; Obat</Link>
                </Button>
            }
        >
            <Head title="Farmasi & Resep" />

            <div className="flex flex-wrap gap-2">
                {[
                    { key: 'active', label: 'Antrean Aktif' },
                    { key: 'done', label: 'Sudah Diserahkan' },
                    { key: 'all', label: 'Semua Resep' },
                ].map((tab) => (
                    <Button
                        key={tab.key}
                        type="button"
                        variant={statusFilter === tab.key ? 'default' : 'outline'}
                        onClick={() => router.get(route('pharmacy.index'), { status: tab.key }, { preserveState: false })}
                    >
                        {tab.label}
                    </Button>
                ))}
            </div>

            {queue.length === 0 ? (
                <DataState
                    variant="empty"
                    title="Belum ada resep pada filter ini"
                    description="Resep yang dikirim dokter dari lembar RME akan muncul otomatis di antrean farmasi."
                />
            ) : (
                <div className="grid gap-6 lg:grid-cols-[40fr_60fr]">
                    {/* Left: Prescription Queue */}
                    <section className="space-y-3">
                        <h2 className="text-lg font-bold text-[#162220]">Daftar Resep ({queue.length})</h2>
                        <div className="space-y-2.5">
                            {queue.map((row) => {
                                const isSelected = selected?.id === row.id;
                                return (
                                    <button
                                        key={row.id}
                                        type="button"
                                        onClick={() =>
                                            router.get(
                                                route('pharmacy.index'),
                                                { status: statusFilter, prescription_id: row.id },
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
                                                <p className="tabular-nums text-[13px] font-bold text-[#0F5C58]">{row.prescription_number}</p>
                                                <p className="text-base font-bold text-[#162220]">{row.patient_name}</p>
                                                <p className="tabular-nums text-[13px] text-[#465753]">
                                                    {row.patient_number} | {row.item_count} item obat
                                                </p>
                                            </div>
                                            <StatusTag tone={rxTone(row.status)}>{RX_LABELS[row.status] ?? row.status}</StatusTag>
                                        </div>
                                        {row.allergies.length > 0 && (
                                            <p className="mt-2 text-[13px] font-semibold text-[#8C3F16]">
                                                Alergi: {row.allergies.join(', ')}
                                            </p>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    </section>

                    {/* Right: Dispensing Detail with FEFO */}
                    <section className="rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        {!selected ? (
                            <p className="text-[15px] text-[#465753]">Pilih salah satu resep di sebelah kiri untuk memproses penyerahan.</p>
                        ) : (
                            <form onSubmit={submitDispense} className="space-y-5">
                                <div className="flex flex-wrap items-start justify-between gap-2 border-b border-[#D5DFDC] pb-4">
                                    <div>
                                        <p className="tabular-nums text-[13px] font-bold text-[#0F5C58]">
                                            {selected.prescription_number} | Kunjungan {selected.visit_number}
                                        </p>
                                        <h2 className="text-xl font-bold text-[#162220]">{selected.patient_name}</h2>
                                        <p className="text-[14px] text-[#465753]">
                                            No. RM: <span className="tabular-nums">{selected.patient_number}</span> | Penulis: {selected.prescriber_name}
                                        </p>
                                    </div>
                                    <StatusTag tone={rxTone(selected.status)}>{RX_LABELS[selected.status] ?? selected.status}</StatusTag>
                                </div>

                                {selected.allergies.length > 0 && (
                                    <AlertBanner tone="warning" title="Periksa Alergi Obat Pasien">
                                        {selected.allergies.join(', ')}
                                    </AlertBanner>
                                )}

                                {form.errors.items && <AlertBanner tone="danger">{form.errors.items}</AlertBanner>}

                                <div className="space-y-4">
                                    {selected.items.map((item, idx) => {
                                        const line = form.data.items[idx];
                                        const isDone = item.status === 'dispensed' || item.status === 'unavailable' || item.status === 'cancelled';
                                        const selectedBatch = item.batches.find((b) => b.id === line?.medicine_batch_id);

                                        return (
                                            <div key={item.id} className="space-y-3 rounded-[10px] border border-[#D5DFDC] bg-[#F8F9F7] p-4">
                                                <div className="flex flex-wrap items-start justify-between gap-2">
                                                    <div>
                                                        <p className="text-base font-bold text-[#162220]">{item.medicine_name}</p>
                                                        <p className="tabular-nums text-[14px] text-[#465753]">
                                                            Diresepkan: {item.quantity_prescribed} {item.unit_name} | Sudah diserahkan:{' '}
                                                            {item.quantity_dispensed} | Sisa: {item.remaining_quantity}
                                                        </p>
                                                        <p className="text-[13px] text-[#465753]">
                                                            {[item.frequency, item.duration, item.instructions].filter(Boolean).join(' | ') || '-'}
                                                        </p>
                                                    </div>
                                                    <StatusTag tone={item.status === 'dispensed' ? 'success' : item.status === 'unavailable' ? 'danger' : 'neutral'}>
                                                        {item.status}
                                                    </StatusTag>
                                                </div>

                                                {!isDone && canDispense && line && (
                                                    <div className="space-y-3 border-t border-[#D5DFDC] pt-3">
                                                        {item.batches.length === 0 ? (
                                                            <AlertBanner tone="warning">
                                                                Tidak ada batch tersedia (atau sudah kedaluwarsa) untuk obat ini.
                                                            </AlertBanner>
                                                        ) : (
                                                            <div className="grid gap-3 sm:grid-cols-[1fr_140px]">
                                                                <div className="space-y-1">
                                                                    <Label htmlFor={`batch-${item.id}`}>Batch (Urutan FEFO)</Label>
                                                                    <select
                                                                        id={`batch-${item.id}`}
                                                                        value={line.medicine_batch_id}
                                                                        disabled={line.mark_unavailable}
                                                                        onChange={(e) => {
                                                                            const next = [...form.data.items];
                                                                            next[idx].medicine_batch_id = e.target.value;
                                                                            form.setData('items', next);
                                                                        }}
                                                                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                                                    >
                                                                        {item.batches.map((b) => (
                                                                            <option key={b.id} value={b.id}>
                                                                                {b.batch_number} | ED: {b.expiry_date ?? 'Tanpa ED'} | Stok:{' '}
                                                                                {b.available_quantity}
                                                                            </option>
                                                                        ))}
                                                                    </select>
                                                                </div>
                                                                <div className="space-y-1">
                                                                    <Label htmlFor={`qty-${item.id}`}>Jumlah Serah</Label>
                                                                    <Input
                                                                        id={`qty-${item.id}`}
                                                                        type="number"
                                                                        min="0"
                                                                        max={item.remaining_quantity}
                                                                        step="any"
                                                                        disabled={line.mark_unavailable}
                                                                        value={line.quantity_dispensed}
                                                                        onChange={(e) => {
                                                                            const next = [...form.data.items];
                                                                            next[idx].quantity_dispensed = e.target.value;
                                                                            form.setData('items', next);
                                                                        }}
                                                                        className="tabular-nums"
                                                                    />
                                                                </div>
                                                            </div>
                                                        )}

                                                        {selectedBatch?.expiring_soon && (
                                                            <AlertBanner tone="warning">
                                                                Peringatan kedaluwarsa dekat: batch{' '}
                                                                <strong className="tabular-nums">{selectedBatch.batch_number}</strong> tersisa{' '}
                                                                <strong className="tabular-nums">{selectedBatch.days_to_expiry} hari</strong> lagi.
                                                            </AlertBanner>
                                                        )}

                                                        <label className="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-[14px] text-[#162220]">
                                                            <input
                                                                type="checkbox"
                                                                checked={line.mark_unavailable}
                                                                onChange={(e) => {
                                                                    const next = [...form.data.items];
                                                                    next[idx].mark_unavailable = e.target.checked;
                                                                    if (e.target.checked) next[idx].quantity_dispensed = '0';
                                                                    form.setData('items', next);
                                                                }}
                                                                className="h-4 w-4 accent-[#0F5C58]"
                                                            />
                                                            <span>Tandai obat tidak tersedia (stok kosong di klinik)</span>
                                                        </label>
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>

                                {canDispense && !['dispensed', 'cancelled'].includes(selected.status) && (
                                    <div className="space-y-4 border-t border-[#D5DFDC] pt-4">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="dsp-notes">Catatan Penyerahan (Opsional)</Label>
                                            <Input
                                                id="dsp-notes"
                                                value={form.data.notes}
                                                onChange={(e) => form.setData('notes', e.target.value)}
                                                placeholder="Contoh: Edukasi cara pakai sudah disampaikan"
                                            />
                                        </div>

                                        <Button type="submit" size="lg" className="w-full sm:w-auto" disabled={form.processing}>
                                            {form.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                            <span>Konfirmasi Penyerahan &amp; Potong Stok</span>
                                        </Button>
                                    </div>
                                )}

                                {selected.dispensings && selected.dispensings.length > 0 && (
                                    <div className="space-y-2 border-t border-[#D5DFDC] pt-4">
                                        <h3 className="text-[15px] font-bold text-[#162220]">Riwayat Penyerahan ({selected.dispensings.length})</h3>
                                        {selected.dispensings.map((dsp) => (
                                            <div key={dsp.id} className="flex flex-wrap items-start justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3 text-[13px]">
                                                <div>
                                                    <p className="tabular-nums font-bold text-[#162220]">{dsp.dispensing_number}</p>
                                                    <p className="text-[#465753]">
                                                        {dsp.items.map((i) => `${i.medicine_name} (${i.quantity_dispensed})`).join(', ')}
                                                    </p>
                                                    {dsp.cancellation_reason && (
                                                        <p className="text-[#912018]">Alasan batal: {dsp.cancellation_reason}</p>
                                                    )}
                                                </div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <StatusTag tone={dsp.status === 'cancelled' ? 'danger' : 'success'}>{dsp.status}</StatusTag>
                                                    {canDispense && dsp.status !== 'cancelled' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="destructive"
                                                            onClick={() => setCancelTarget(dsp)}
                                                        >
                                                            Batalkan Penyerahan
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </form>
                        )}
                    </section>
                </div>
            )}

            {cancelTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="cancel-dsp-title">
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setCancelTarget(null)} />
                    <form
                        onSubmit={submitCancelDispensing}
                        className="relative z-10 w-full max-w-[460px] space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg"
                    >
                        <div className="flex items-start justify-between gap-2">
                            <h2 id="cancel-dsp-title" className="text-lg font-bold text-[#162220]">
                                Batalkan {cancelTarget.dispensing_number}
                            </h2>
                            <Button type="button" variant="outline" size="sm" onClick={() => setCancelTarget(null)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>
                        <AlertBanner tone="warning">
                            Stok akan dikembalikan ke batch asal melalui mutasi return_in. Pembatalan ditolak bila obat sudah masuk tagihan lunas.
                        </AlertBanner>
                        <div className="space-y-1.5">
                            <Label htmlFor="dsp-cancel-reason">Alasan Pembatalan (Wajib)</Label>
                            <Input
                                id="dsp-cancel-reason"
                                value={cancelForm.data.reason}
                                onChange={(e) => cancelForm.setData('reason', e.target.value)}
                                required
                            />
                            {cancelForm.errors.dispensing && <p className="text-[13px] text-[#912018]">{cancelForm.errors.dispensing}</p>}
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => setCancelTarget(null)}>
                                Batal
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
