import { AlertBanner } from '@/components/clinic/AlertBanner';
import { DataState } from '@/components/clinic/DataState';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface UnitItem {
    id: string;
    unit_code: string;
    unit_name: string;
}

interface MedicineItem {
    id: string;
    medicine_code: string;
    name: string;
    generic_name: string | null;
    dosage_form: string | null;
    strength: string | null;
    base_unit_id: string;
    unit_name: string;
    minimum_stock: number;
    default_selling_price: number;
    is_prescription: boolean;
    is_active: boolean;
    available_stock: number;
}

interface BatchItem {
    id: string;
    medicine_id: string;
    medicine_name: string;
    batch_number: string;
    expiry_date: string | null;
    received_date: string;
    unit_cost: number;
    on_hand_quantity: number;
    reserved_quantity: number;
    available_quantity: number;
    days_to_expiry: number | null;
    expiring_soon: boolean;
    is_expired: boolean;
    status: string;
}

interface MovementItem {
    id: string;
    medicine_name: string;
    batch_number: string;
    movement_type: string;
    quantity_delta: number;
    quantity_after: number | null;
    reason: string | null;
    actor_name: string;
    occurred_at: string | null;
}

interface InventoryIndexProps {
    units: UnitItem[];
    medicines: MedicineItem[];
    batches: BatchItem[];
    movements: MovementItem[];
    permissions: {
        canReceive: boolean;
        canAdjust: boolean;
    };
}

function formatRupiah(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value);
}

export default function InventoryIndex({ units, medicines, batches, movements, permissions }: InventoryIndexProps) {
    const [tab, setTab] = useState<'medicines' | 'batches' | 'movements'>('medicines');

    const medForm = useForm({
        medicine_code: '',
        name: '',
        generic_name: '',
        dosage_form: '',
        strength: '',
        base_unit_id: units[0]?.id ?? '',
        minimum_stock: '10',
        default_selling_price: '0',
    });

    const batchForm = useForm({
        medicine_id: medicines[0]?.id ?? '',
        batch_number: '',
        expiry_date: '',
        unit_cost: '0',
        quantity: '10',
        notes: '',
    });

    const adjustForm = useForm({
        batch_id: batches[0]?.id ?? '',
        movement_type: 'adjustment_out',
        quantity_delta: '-1',
        reason: '',
    });

    const submitMedicine: FormEventHandler = (event) => {
        event.preventDefault();
        medForm.post(route('pharmacy.medicines.store'), {
            preserveScroll: true,
            onSuccess: () => medForm.reset('medicine_code', 'name', 'generic_name', 'dosage_form', 'strength'),
        });
    };

    const submitBatch: FormEventHandler = (event) => {
        event.preventDefault();
        batchForm.post(route('pharmacy.batches.store'), {
            preserveScroll: true,
            onSuccess: () => batchForm.reset('batch_number', 'expiry_date', 'notes'),
        });
    };

    const submitAdjust: FormEventHandler = (event) => {
        event.preventDefault();
        if (!adjustForm.data.batch_id) return;
        adjustForm.post(route('pharmacy.batches.adjust', adjustForm.data.batch_id), {
            preserveScroll: true,
            onSuccess: () => adjustForm.reset('reason'),
        });
    };

    return (
        <ClinicShell
            title="Stok & Obat"
            subtitle="Master obat, harga jual dasar, saldo batch berbasis FEFO, dan ledger mutasi stok."
            actions={
                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="outline">
                        <Link href={route('pharmacy.procurement.index')}>Pengadaan &amp; Supplier</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={route('pharmacy.opnames.index')}>Stok Opname</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={route('pharmacy.index')}>Antrean Resep</Link>
                    </Button>
                </div>
            }
        >
            <Head title="Stok & Obat" />

            <div className="flex flex-wrap gap-2">
                <Button type="button" variant={tab === 'medicines' ? 'default' : 'outline'} onClick={() => setTab('medicines')}>
                    Master Obat ({medicines.length})
                </Button>
                <Button type="button" variant={tab === 'batches' ? 'default' : 'outline'} onClick={() => setTab('batches')}>
                    Batch &amp; FEFO ({batches.length})
                </Button>
                <Button type="button" variant={tab === 'movements' ? 'default' : 'outline'} onClick={() => setTab('movements')}>
                    Ledger Mutasi Stok ({movements.length})
                </Button>
            </div>

            {tab === 'medicines' && (
                <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
                    <section className="space-y-3">
                        {medicines.length === 0 ? (
                            <DataState variant="empty" title="Belum ada master obat" description="Tambahkan obat pertama menggunakan formulir di samping." />
                        ) : (
                            <div className="space-y-2.5">
                                {medicines.map((med) => (
                                    <article
                                        key={med.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4"
                                    >
                                        <div>
                                            <p className="tabular-nums text-[12px] font-semibold text-[#0F5C58]">{med.medicine_code}</p>
                                            <h2 className="text-base font-bold text-[#162220]">{med.name}</h2>
                                            <p className="text-[14px] text-[#465753]">
                                                {med.dosage_form ?? '-'} | Harga jual: <span className="tabular-nums font-semibold text-[#162220]">{formatRupiah(med.default_selling_price)}</span>
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <StatusTag tone={med.available_stock <= med.minimum_stock ? 'warning' : 'success'}>
                                                <span className="tabular-nums">
                                                    Stok: {med.available_stock} {med.unit_name}
                                                </span>
                                            </StatusTag>
                                        </div>
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>

                    {permissions.canReceive && (
                        <form onSubmit={submitMedicine} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h2 className="text-lg font-bold text-[#162220]">Tambah Master Obat</h2>
                            <div className="space-y-1">
                                <Label htmlFor="med-code">Kode Obat</Label>
                                <Input
                                    id="med-code"
                                    value={medForm.data.medicine_code}
                                    onChange={(e) => medForm.setData('medicine_code', e.target.value)}
                                    placeholder="Mis. OBT-IBU-400"
                                    required
                                />
                                {medForm.errors.medicine_code && <p className="text-[13px] text-[#912018]">{medForm.errors.medicine_code}</p>}
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="med-name">Nama Obat</Label>
                                <Input id="med-name" value={medForm.data.name} onChange={(e) => medForm.setData('name', e.target.value)} required />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="med-unit">Satuan Dasar</Label>
                                <select
                                    id="med-unit"
                                    value={medForm.data.base_unit_id}
                                    onChange={(e) => medForm.setData('base_unit_id', e.target.value)}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    required
                                >
                                    {units.map((u) => (
                                        <option key={u.id} value={u.id}>
                                            {u.unit_name} ({u.unit_code})
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="med-price">Harga Jual (Rp)</Label>
                                    <Input
                                        id="med-price"
                                        type="number"
                                        min="0"
                                        value={medForm.data.default_selling_price}
                                        onChange={(e) => medForm.setData('default_selling_price', e.target.value)}
                                        className="tabular-nums"
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="med-min">Stok Minimum</Label>
                                    <Input
                                        id="med-min"
                                        type="number"
                                        min="0"
                                        value={medForm.data.minimum_stock}
                                        onChange={(e) => medForm.setData('minimum_stock', e.target.value)}
                                        className="tabular-nums"
                                    />
                                </div>
                            </div>
                            <Button type="submit" className="w-full" disabled={medForm.processing}>
                                Simpan Master Obat
                            </Button>
                        </form>
                    )}
                </div>
            )}

            {tab === 'batches' && (
                <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
                    <section className="space-y-3">
                        {batches.length === 0 ? (
                            <DataState variant="empty" title="Belum ada batch obat" description="Catat penerimaan stok batch untuk mulai menggunakan FEFO." />
                        ) : (
                            <div className="space-y-2.5">
                                {batches.map((batch) => (
                                    <article key={batch.id} className="space-y-2 rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <p className="font-bold text-[#162220]">{batch.medicine_name}</p>
                                                <p className="tabular-nums text-[14px] text-[#465753]">
                                                    Batch: {batch.batch_number} | ED: {batch.expiry_date ?? 'Tanpa ED'} | Masuk: {batch.received_date}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap gap-1.5">
                                                <StatusTag tone={batch.status === 'available' ? 'success' : batch.status === 'depleted' ? 'neutral' : 'danger'}>
                                                    {batch.status}
                                                </StatusTag>
                                                <StatusTag tone="teal">
                                                    <span className="tabular-nums">Sisa: {batch.available_quantity}</span>
                                                </StatusTag>
                                            </div>
                                        </div>
                                        {batch.expiring_soon && batch.status === 'available' && (
                                            <AlertBanner tone={batch.is_expired ? 'danger' : 'warning'}>
                                                {batch.is_expired
                                                    ? 'Batch sudah melewati tanggal kedaluwarsa.'
                                                    : `Batch mendekati kedaluwarsa (${batch.days_to_expiry} hari tersisa).`}
                                            </AlertBanner>
                                        )}
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>

                    <div className="space-y-6">
                        {permissions.canReceive && medicines.length > 0 && (
                            <form onSubmit={submitBatch} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                                <h2 className="text-lg font-bold text-[#162220]">Terima Stok Batch</h2>
                                <div className="space-y-1">
                                    <Label htmlFor="bt-med">Obat</Label>
                                    <select
                                        id="bt-med"
                                        value={batchForm.data.medicine_id}
                                        onChange={(e) => batchForm.setData('medicine_id', e.target.value)}
                                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    >
                                        {medicines.map((m) => (
                                            <option key={m.id} value={m.id}>
                                                {m.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="bt-no">Nomor Batch</Label>
                                    <Input
                                        id="bt-no"
                                        value={batchForm.data.batch_number}
                                        onChange={(e) => batchForm.setData('batch_number', e.target.value)}
                                        required
                                    />
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label htmlFor="bt-exp">Kedaluwarsa</Label>
                                        <Input
                                            id="bt-exp"
                                            type="date"
                                            value={batchForm.data.expiry_date}
                                            onChange={(e) => batchForm.setData('expiry_date', e.target.value)}
                                            className="tabular-nums"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="bt-qty">Jumlah Masuk</Label>
                                        <Input
                                            id="bt-qty"
                                            type="number"
                                            min="1"
                                            value={batchForm.data.quantity}
                                            onChange={(e) => batchForm.setData('quantity', e.target.value)}
                                            className="tabular-nums"
                                            required
                                        />
                                    </div>
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="bt-cost">Harga Beli Satuan (Rp)</Label>
                                    <Input
                                        id="bt-cost"
                                        type="number"
                                        min="0"
                                        value={batchForm.data.unit_cost}
                                        onChange={(e) => batchForm.setData('unit_cost', e.target.value)}
                                        className="tabular-nums"
                                    />
                                </div>
                                <Button type="submit" className="w-full" disabled={batchForm.processing}>
                                    Catat Penerimaan Batch
                                </Button>
                            </form>
                        )}

                        {permissions.canAdjust && batches.length > 0 && (
                            <form onSubmit={submitAdjust} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                                <h2 className="text-lg font-bold text-[#162220]">Penyesuaian Stok (Audit)</h2>
                                <div className="space-y-1">
                                    <Label htmlFor="adj-batch">Batch</Label>
                                    <select
                                        id="adj-batch"
                                        value={adjustForm.data.batch_id}
                                        onChange={(e) => adjustForm.setData('batch_id', e.target.value)}
                                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    >
                                        {batches.map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {b.medicine_name} ({b.batch_number}) - Sisa {b.on_hand_quantity}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label htmlFor="adj-type">Jenis Mutasi</Label>
                                        <select
                                            id="adj-type"
                                            value={adjustForm.data.movement_type}
                                            onChange={(e) => adjustForm.setData('movement_type', e.target.value)}
                                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-2 text-base text-[#162220]"
                                        >
                                            <option value="adjustment_in">Penyesuaian +</option>
                                            <option value="adjustment_out">Penyesuaian -</option>
                                            <option value="damaged">Rusak</option>
                                            <option value="expired">Kedaluwarsa</option>
                                        </select>
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="adj-delta">Delta (+/-)</Label>
                                        <Input
                                            id="adj-delta"
                                            type="number"
                                            step="any"
                                            value={adjustForm.data.quantity_delta}
                                            onChange={(e) => adjustForm.setData('quantity_delta', e.target.value)}
                                            className="tabular-nums"
                                            required
                                        />
                                    </div>
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="adj-reason">Alasan Penyesuaian (Wajib)</Label>
                                    <Input
                                        id="adj-reason"
                                        value={adjustForm.data.reason}
                                        onChange={(e) => adjustForm.setData('reason', e.target.value)}
                                        placeholder="Jelaskan alasan koreksi stok"
                                        required
                                    />
                                    {adjustForm.errors.quantity_delta && (
                                        <p className="text-[13px] text-[#912018]">{adjustForm.errors.quantity_delta}</p>
                                    )}
                                </div>
                                <Button type="submit" variant="secondary" className="w-full" disabled={adjustForm.processing}>
                                    Simpan Penyesuaian
                                </Button>
                            </form>
                        )}
                    </div>
                </div>
            )}

            {tab === 'movements' && (
                <section className="space-y-3">
                    {movements.length === 0 ? (
                        <DataState variant="empty" title="Belum ada mutasi stok" description="Semua penerimaan, penyerahan, dan penyesuaian tercatat di sini." />
                    ) : (
                        <div className="space-y-2.5">
                            {movements.map((mv) => (
                                <article key={mv.id} className="flex flex-wrap items-center justify-between gap-2 rounded-[10px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                    <div>
                                        <p className="font-bold text-[#162220]">
                                            {mv.medicine_name} ({mv.batch_number})
                                        </p>
                                        <p className="text-[#465753]">
                                            {mv.movement_type} | {mv.reason ?? '-'} | Oleh: {mv.actor_name}
                                        </p>
                                        <p className="tabular-nums text-[12px] text-[#465753]">
                                            {mv.occurred_at ? new Date(mv.occurred_at).toLocaleString('id-ID') : '-'}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <StatusTag tone={mv.quantity_delta > 0 ? 'success' : 'warning'}>
                                            <span className="tabular-nums">
                                                {mv.quantity_delta > 0 ? `+${mv.quantity_delta}` : mv.quantity_delta}
                                            </span>
                                        </StatusTag>
                                        {mv.quantity_after !== null && (
                                            <span className="tabular-nums text-[13px] text-[#465753]">Saldo: {mv.quantity_after}</span>
                                        )}
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            )}
        </ClinicShell>
    );
}
