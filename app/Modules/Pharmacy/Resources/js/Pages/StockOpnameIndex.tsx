import { DataState } from '@/components/clinic/DataState';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface OpnameItem {
    id: string;
    medicine_name: string;
    batch_number: string;
    system_quantity: number;
    counted_quantity: number;
    variance_quantity: number;
    notes: string | null;
}

interface OpnameRow {
    id: string;
    opname_number: string;
    status: string;
    notes: string | null;
    counter_name: string;
    approver_name: string | null;
    counted_at: string | null;
    approved_at: string | null;
    items: OpnameItem[];
}

interface StockOpnameIndexProps {
    opnames: OpnameRow[];
    canOpname: boolean;
}

export default function StockOpnameIndex({ opnames, canOpname }: StockOpnameIndexProps) {
    const newForm = useForm({ notes: '' });

    const startOpname: FormEventHandler = (e) => {
        e.preventDefault();
        newForm.post(route('pharmacy.opnames.store'), { preserveScroll: true, onSuccess: () => newForm.reset() });
    };

    return (
        <ClinicShell
            title="Stok Opname Farmasi"
            subtitle="Snapshot saldo batch aktif, hitung fisik, dan persetujuan penyesuaian otomatis ke ledger mutasi."
            actions={
                <Button asChild variant="outline">
                    <Link href={route('pharmacy.inventory.index')}>Kembali ke Stok &amp; Obat</Link>
                </Button>
            }
        >
            <Head title="Stok Opname" />

            {canOpname && (
                <form onSubmit={startOpname} className="flex flex-col gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:flex-row sm:items-end sm:p-5">
                    <div className="flex-1 space-y-1">
                        <Label htmlFor="so-notes">Catatan Stok Opname Baru (Opsional)</Label>
                        <Input
                            id="so-notes"
                            value={newForm.data.notes}
                            onChange={(e) => newForm.setData('notes', e.target.value)}
                            placeholder="Misal: Opname bulanan gudang farmasi"
                        />
                    </div>
                    <Button type="submit" size="lg" disabled={newForm.processing}>
                        Mulai Stok Opname Baru
                    </Button>
                </form>
            )}

            {opnames.length === 0 ? (
                <DataState variant="empty" title="Belum ada sesi stok opname" description="Klik tombol Mulai Stok Opname Baru untuk membuat snapshot batch aktif." />
            ) : (
                <div className="space-y-4">
                    {opnames.map((op) => (
                        <OpnameCard key={`${op.id}-${op.status}`} opname={op} canOpname={canOpname} />
                    ))}
                </div>
            )}
        </ClinicShell>
    );
}

function OpnameCard({ opname, canOpname }: { opname: OpnameRow; canOpname: boolean }) {
    const editable = canOpname && ['draft', 'counting', 'pending_approval'].includes(opname.status);
    const form = useForm({
        items: opname.items.map((i) => ({
            id: i.id,
            counted_quantity: String(i.counted_quantity),
            notes: i.notes ?? '',
        })),
    });

    const submitCounts: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('pharmacy.opnames.counts', opname.id), { preserveScroll: true });
    };

    return (
        <article className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p className="tabular-nums text-[13px] font-bold text-[#0F5C58]">{opname.opname_number}</p>
                    <p className="text-[14px] text-[#465753]">
                        Penghitung: {opname.counter_name}
                        {opname.approver_name ? ` | Disetujui: ${opname.approver_name}` : ''}
                    </p>
                </div>
                <StatusTag tone={opname.status === 'approved' ? 'success' : 'warning'}>{opname.status}</StatusTag>
            </div>

            <form onSubmit={submitCounts} className="space-y-2.5">
                {opname.items.map((item, idx) => (
                    <div key={item.id} className="grid gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3 sm:grid-cols-[1fr_110px_140px_110px] sm:items-center">
                        <div>
                            <p className="font-semibold text-[#162220]">{item.medicine_name}</p>
                            <p className="tabular-nums text-[12px] text-[#465753]">Batch: {item.batch_number}</p>
                        </div>
                        <p className="tabular-nums text-[14px] text-[#465753]">Sistem: {item.system_quantity}</p>
                        {editable ? (
                            <Input
                                aria-label={`Hitung fisik ${item.batch_number}`}
                                type="number"
                                min="0"
                                step="any"
                                value={form.data.items[idx].counted_quantity}
                                onChange={(e) => {
                                    const next = [...form.data.items];
                                    next[idx].counted_quantity = e.target.value;
                                    form.setData('items', next);
                                }}
                                className="h-11 tabular-nums"
                            />
                        ) : (
                            <p className="tabular-nums text-[14px] font-semibold">Fisik: {item.counted_quantity}</p>
                        )}
                        <p className="tabular-nums text-[14px] font-bold">
                            Selisih: {item.variance_quantity > 0 ? `+${item.variance_quantity}` : item.variance_quantity}
                        </p>
                    </div>
                ))}

                {editable && (
                    <div className="flex flex-wrap gap-2 pt-2">
                        <Button type="submit" variant="secondary" disabled={form.processing}>
                            Simpan Hitung Fisik
                        </Button>
                        {opname.status === 'pending_approval' && (
                            <Button
                                type="button"
                                onClick={() => router.post(route('pharmacy.opnames.approve', opname.id), {}, { preserveScroll: true })}
                            >
                                Setujui &amp; Sesuaikan Stok
                            </Button>
                        )}
                    </div>
                )}
            </form>
        </article>
    );
}
