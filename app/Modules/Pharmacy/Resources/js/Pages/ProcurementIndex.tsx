import { DataState } from '@/components/clinic/DataState';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface ProcurementIndexProps {
    suppliers: Array<{ id: string; supplier_code: string; name: string; contact_name: string | null; phone: string | null }>;
    medicines: Array<{ id: string; medicine_code: string; name: string; unit_name: string }>;
    purchaseOrders: Array<{
        id: string;
        purchase_order_no: string;
        supplier_id: string;
        supplier_name: string;
        status: string;
        subtotal: number;
        ordered_at: string | null;
        items: Array<{ id: string; medicine_id: string; medicine_name: string; quantity_ordered: number; quantity_received: number; unit_cost: number }>;
    }>;
    goodsReceipts: Array<{
        id: string;
        receipt_number: string;
        supplier_name: string;
        po_number: string | null;
        received_at: string | null;
        items: Array<{ medicine_name: string; batch_number: string; quantity_received: number; unit_cost: number }>;
    }>;
    canReceive: boolean;
}

function formatRupiah(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value);
}

export default function ProcurementIndex({ suppliers, medicines, purchaseOrders, goodsReceipts, canReceive }: ProcurementIndexProps) {
    const [tab, setTab] = useState<'po' | 'gr'>('po');

    const supplierForm = useForm({ supplier_code: '', name: '', contact_name: '', phone: '' });
    const poForm = useForm({
        supplier_id: suppliers[0]?.id ?? '',
        expected_at: '',
        medicine_id: medicines[0]?.id ?? '',
        quantity_ordered: '10',
        unit_cost: '0',
    });
    const grForm = useForm({
        supplier_id: suppliers[0]?.id ?? '',
        purchase_order_id: '',
        medicine_id: medicines[0]?.id ?? '',
        batch_number: '',
        expiry_date: '',
        quantity_received: '10',
        unit_cost: '0',
    });

    const submitSupplier: FormEventHandler = (e) => {
        e.preventDefault();
        supplierForm.post(route('pharmacy.suppliers.store'), { preserveScroll: true, onSuccess: () => supplierForm.reset() });
    };

    const submitPo: FormEventHandler = (e) => {
        e.preventDefault();
        poForm.transform((d) => ({
            supplier_id: d.supplier_id,
            expected_at: d.expected_at || null,
            items: [{ medicine_id: d.medicine_id, quantity_ordered: Number(d.quantity_ordered), unit_cost: Number(d.unit_cost) }],
        }));
        poForm.post(route('pharmacy.po.store'), { preserveScroll: true });
    };

    const submitGr: FormEventHandler = (e) => {
        e.preventDefault();
        grForm.transform((d) => ({
            supplier_id: d.supplier_id,
            purchase_order_id: d.purchase_order_id || null,
            items: [
                {
                    medicine_id: d.medicine_id,
                    batch_number: d.batch_number,
                    expiry_date: d.expiry_date || null,
                    quantity_received: Number(d.quantity_received),
                    unit_cost: Number(d.unit_cost),
                },
            ],
        }));
        grForm.post(route('pharmacy.gr.store'), { preserveScroll: true, onSuccess: () => grForm.setData('batch_number', '') });
    };

    return (
        <ClinicShell
            title="Pengadaan & Supplier Farmasi"
            subtitle="Kelola supplier, Purchase Order, dan penerimaan barang langsung ke saldo batch FEFO."
            actions={
                <Button asChild variant="outline">
                    <Link href={route('pharmacy.inventory.index')}>Kembali ke Stok &amp; Obat</Link>
                </Button>
            }
        >
            <Head title="Pengadaan Farmasi" />

            <div className="flex flex-wrap gap-2">
                <Button type="button" variant={tab === 'po' ? 'default' : 'outline'} onClick={() => setTab('po')}>
                    Supplier &amp; PO ({purchaseOrders.length})
                </Button>
                <Button type="button" variant={tab === 'gr' ? 'default' : 'outline'} onClick={() => setTab('gr')}>
                    Penerimaan Barang ({goodsReceipts.length})
                </Button>
            </div>

            {tab === 'po' && (
                <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
                    <div className="space-y-4">
                        <section className="space-y-2.5">
                            <h2 className="text-lg font-bold text-[#162220]">Daftar Supplier ({suppliers.length})</h2>
                            {suppliers.length === 0 ? (
                                <DataState variant="empty" title="Belum ada supplier" description="Tambahkan supplier obat melalui formulir di samping." />
                            ) : (
                                suppliers.map((s) => (
                                    <div key={s.id} className="rounded-[10px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                        <p className="tabular-nums text-[12px] font-semibold text-[#0F5C58]">{s.supplier_code}</p>
                                        <p className="font-bold text-[#162220]">{s.name}</p>
                                        <p className="text-[#465753]">{[s.contact_name, s.phone].filter(Boolean).join(' | ') || '-'}</p>
                                    </div>
                                ))
                            )}
                        </section>

                        <section className="space-y-2.5">
                            <h2 className="text-lg font-bold text-[#162220]">Purchase Order ({purchaseOrders.length})</h2>
                            {purchaseOrders.length === 0 ? (
                                <DataState variant="empty" title="Belum ada Purchase Order" description="Buat PO baru setelah menambahkan supplier." />
                            ) : (
                                purchaseOrders.map((po) => (
                                    <article key={po.id} className="space-y-2 rounded-[10px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p className="tabular-nums font-bold text-[#0F5C58]">{po.purchase_order_no}</p>
                                                <p className="font-semibold text-[#162220]">{po.supplier_name}</p>
                                            </div>
                                            <StatusTag tone={po.status === 'received' ? 'success' : 'teal'}>{po.status}</StatusTag>
                                        </div>
                                        <p className="tabular-nums font-semibold">{formatRupiah(po.subtotal)}</p>
                                        <ul className="space-y-1 text-[13px] text-[#465753]">
                                            {po.items.map((i) => (
                                                <li key={i.id} className="tabular-nums">
                                                    {i.medicine_name}: {i.quantity_received}/{i.quantity_ordered}
                                                </li>
                                            ))}
                                        </ul>
                                    </article>
                                ))
                            )}
                        </section>
                    </div>

                    {canReceive && (
                        <div className="space-y-6">
                            <form onSubmit={submitSupplier} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                                <h2 className="text-base font-bold text-[#162220]">Tambah Supplier</h2>
                                <div className="space-y-1">
                                    <Label htmlFor="sup-code">Kode Supplier</Label>
                                    <Input id="sup-code" value={supplierForm.data.supplier_code} onChange={(e) => supplierForm.setData('supplier_code', e.target.value)} required />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="sup-name">Nama Supplier / PBF</Label>
                                    <Input id="sup-name" value={supplierForm.data.name} onChange={(e) => supplierForm.setData('name', e.target.value)} required />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="sup-phone">Telepon</Label>
                                    <Input id="sup-phone" value={supplierForm.data.phone} onChange={(e) => supplierForm.setData('phone', e.target.value)} className="tabular-nums" />
                                </div>
                                <Button type="submit" className="w-full" disabled={supplierForm.processing}>
                                    Simpan Supplier
                                </Button>
                            </form>

                            {suppliers.length > 0 && medicines.length > 0 && (
                                <form onSubmit={submitPo} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                                    <h2 className="text-base font-bold text-[#162220]">Buat Purchase Order</h2>
                                    <div className="space-y-1">
                                        <Label htmlFor="po-sup">Supplier</Label>
                                        <select
                                            id="po-sup"
                                            value={poForm.data.supplier_id}
                                            onChange={(e) => poForm.setData('supplier_id', e.target.value)}
                                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base"
                                        >
                                            {suppliers.map((s) => (
                                                <option key={s.id} value={s.id}>
                                                    {s.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="po-med">Obat</Label>
                                        <select
                                            id="po-med"
                                            value={poForm.data.medicine_id}
                                            onChange={(e) => poForm.setData('medicine_id', e.target.value)}
                                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base"
                                        >
                                            {medicines.map((m) => (
                                                <option key={m.id} value={m.id}>
                                                    {m.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="space-y-1">
                                            <Label htmlFor="po-qty">Jumlah</Label>
                                            <Input id="po-qty" type="number" min="1" value={poForm.data.quantity_ordered} onChange={(e) => poForm.setData('quantity_ordered', e.target.value)} className="tabular-nums" required />
                                        </div>
                                        <div className="space-y-1">
                                            <Label htmlFor="po-cost">Harga Satuan (Rp)</Label>
                                            <Input id="po-cost" type="number" min="0" value={poForm.data.unit_cost} onChange={(e) => poForm.setData('unit_cost', e.target.value)} className="tabular-nums" required />
                                        </div>
                                    </div>
                                    <Button type="submit" variant="secondary" className="w-full" disabled={poForm.processing}>
                                        Kirim PO
                                    </Button>
                                </form>
                            )}
                        </div>
                    )}
                </div>
            )}

            {tab === 'gr' && (
                <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
                    <section className="space-y-2.5">
                        <h2 className="text-lg font-bold text-[#162220]">Riwayat Penerimaan Barang ({goodsReceipts.length})</h2>
                        {goodsReceipts.length === 0 ? (
                            <DataState variant="empty" title="Belum ada penerimaan barang" description="Catat penerimaan barang untuk menambah saldo batch FEFO." />
                        ) : (
                            goodsReceipts.map((gr) => (
                                <article key={gr.id} className="space-y-1.5 rounded-[10px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="tabular-nums font-bold text-[#0F5C58]">{gr.receipt_number}</p>
                                        {gr.po_number && <StatusTag tone="teal">PO: {gr.po_number}</StatusTag>}
                                    </div>
                                    <p className="font-semibold text-[#162220]">{gr.supplier_name}</p>
                                    <ul className="space-y-0.5 text-[13px] text-[#465753]">
                                        {gr.items.map((i, idx) => (
                                            <li key={idx} className="tabular-nums">
                                                {i.medicine_name} (Batch {i.batch_number}): +{i.quantity_received} @ {formatRupiah(i.unit_cost)}
                                            </li>
                                        ))}
                                    </ul>
                                </article>
                            ))
                        )}
                    </section>

                    {canReceive && suppliers.length > 0 && medicines.length > 0 && (
                        <form onSubmit={submitGr} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h2 className="text-base font-bold text-[#162220]">Terima Barang Baru</h2>
                            <div className="space-y-1">
                                <Label htmlFor="gr-sup">Supplier</Label>
                                <select id="gr-sup" value={grForm.data.supplier_id} onChange={(e) => grForm.setData('supplier_id', e.target.value)} className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base">
                                    {suppliers.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="gr-po">Tautan PO (Opsional)</Label>
                                <select id="gr-po" value={grForm.data.purchase_order_id} onChange={(e) => grForm.setData('purchase_order_id', e.target.value)} className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base">
                                    <option value="">Tanpa PO</option>
                                    {purchaseOrders.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.purchase_order_no}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="gr-med">Obat</Label>
                                <select id="gr-med" value={grForm.data.medicine_id} onChange={(e) => grForm.setData('medicine_id', e.target.value)} className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base">
                                    {medicines.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="gr-batch">Nomor Batch</Label>
                                <Input id="gr-batch" value={grForm.data.batch_number} onChange={(e) => grForm.setData('batch_number', e.target.value)} required />
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="gr-exp">Kedaluwarsa</Label>
                                    <Input id="gr-exp" type="date" value={grForm.data.expiry_date} onChange={(e) => grForm.setData('expiry_date', e.target.value)} className="tabular-nums" />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="gr-qty">Jumlah</Label>
                                    <Input id="gr-qty" type="number" min="1" value={grForm.data.quantity_received} onChange={(e) => grForm.setData('quantity_received', e.target.value)} className="tabular-nums" required />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="gr-cost">Harga Beli Satuan (Rp)</Label>
                                <Input id="gr-cost" type="number" min="0" value={grForm.data.unit_cost} onChange={(e) => grForm.setData('unit_cost', e.target.value)} className="tabular-nums" required />
                            </div>
                            <Button type="submit" className="w-full" disabled={grForm.processing}>
                                Catat Penerimaan &amp; Tambah Stok
                            </Button>
                        </form>
                    )}
                </div>
            )}
        </ClinicShell>
    );
}
