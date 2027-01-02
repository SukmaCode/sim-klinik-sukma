import { DataState } from '@/components/clinic/DataState';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, router } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface ReportsIndexProps {
    filters: { from: string; to: string; method: string };
    methods: Array<{ code: string; name: string }>;
    financial: {
        gross_payments: number;
        total_refunds: number;
        net_revenue: number;
        open_receivables_count: number;
        open_receivables_amount: number;
        by_method: Array<{ code: string; name: string; tx_count: number; total_amount: number }>;
        by_category: Array<{ item_type: string; item_count: number; total_amount: number }>;
        recent_payments: Array<{
            payment_number: string;
            invoice_number: string;
            patient_number: string;
            patient_name: string;
            method_name: string;
            method_code: string;
            amount: number;
            status: string;
            paid_at: string | null;
        }>;
    };
    operational: {
        visits_by_status: Array<{ status: string; total: number }>;
        visits_by_queue_type: Array<{ code: string; name: string; total: number }>;
        lab_validated_count: number;
        rx_dispensed_count: number;
        low_stock_medicines: Array<{
            medicine_code: string;
            name: string;
            available_stock: number;
            minimum_stock: number;
            unit_name: string;
        }>;
        expiring_batches: Array<{
            medicine_name: string;
            batch_number: string;
            expiry_date: string;
            on_hand_quantity: number;
        }>;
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

const CATEGORY_LABELS: Record<string, string> = {
    service: 'Layanan & Tindakan',
    medicine: 'Obat Farmasi',
    lab: 'Laboratorium',
    room: 'Ruangan',
    other: 'Lainnya',
};

export default function ReportsIndex({ filters, methods, financial, operational }: ReportsIndexProps) {
    const [tab, setTab] = useState<'financial' | 'operational'>('financial');
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [method, setMethod] = useState(filters.method);

    const applyFilter: FormEventHandler = (event) => {
        event.preventDefault();
        router.get(route('reports.index'), { from, to, method }, { preserveState: true });
    };

    const exportHref = route('reports.export', { from, to, method });

    return (
        <ClinicShell
            title="Laporan Keuangan & Operasional"
            subtitle="Ringkasan pendapatan bersih, metode pembayaran, piutang, volume kunjungan, dan peringatan stok berdasarkan periode."
            actions={
                <Button asChild variant="outline">
                    <a href={exportHref}>Unduh Laporan CSV</a>
                </Button>
            }
        >
            <Head title="Laporan" />

            <form
                onSubmit={applyFilter}
                className="grid gap-4 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:grid-cols-[180px_180px_200px_auto] sm:items-end sm:p-5"
            >
                <div className="space-y-1.5">
                    <Label htmlFor="rep-from">Dari Tanggal</Label>
                    <Input id="rep-from" type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="tabular-nums" />
                </div>
                <div className="space-y-1.5">
                    <Label htmlFor="rep-to">Sampai Tanggal</Label>
                    <Input id="rep-to" type="date" value={to} onChange={(e) => setTo(e.target.value)} className="tabular-nums" />
                </div>
                <div className="space-y-1.5">
                    <Label htmlFor="rep-method">Metode Pembayaran</Label>
                    <select
                        id="rep-method"
                        value={method}
                        onChange={(e) => setMethod(e.target.value)}
                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                    >
                        <option value="all">Semua Metode</option>
                        {methods.map((m) => (
                            <option key={m.code} value={m.code}>
                                {m.name}
                            </option>
                        ))}
                    </select>
                </div>
                <Button type="submit" size="lg">
                    Terapkan Filter
                </Button>
            </form>

            <div className="flex flex-wrap gap-2">
                <Button type="button" variant={tab === 'financial' ? 'default' : 'outline'} onClick={() => setTab('financial')}>
                    Ringkasan Keuangan
                </Button>
                <Button type="button" variant={tab === 'operational' ? 'default' : 'outline'} onClick={() => setTab('operational')}>
                    Operasional &amp; Peringatan Stok
                </Button>
            </div>

            {tab === 'financial' && (
                <div className="space-y-6">
                    <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <p className="text-[14px] text-[#465753]">Penerimaan Kotor</p>
                            <p className="mt-1 tabular-nums text-2xl font-bold text-[#162220]">{formatRupiah(financial.gross_payments)}</p>
                        </div>
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <p className="text-[14px] text-[#465753]">Total Refund</p>
                            <p className="mt-1 tabular-nums text-2xl font-bold text-[#912018]">{formatRupiah(financial.total_refunds)}</p>
                        </div>
                        <div className="rounded-[12px] border border-[#B8DEC9] bg-[#ECFDF3] p-5">
                            <p className="text-[14px] text-[#145336]">Pendapatan Bersih</p>
                            <p className="mt-1 tabular-nums text-2xl font-bold text-[#145336]">{formatRupiah(financial.net_revenue)}</p>
                        </div>
                        <div className="rounded-[12px] border border-[#EAC4AA] bg-[#FDF3EC] p-5">
                            <p className="text-[14px] text-[#7A3511]">Piutang Terbuka ({financial.open_receivables_count})</p>
                            <p className="mt-1 tabular-nums text-2xl font-bold text-[#7A3511]">{formatRupiah(financial.open_receivables_amount)}</p>
                        </div>
                    </section>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h2 className="text-lg font-bold text-[#162220]">Rincian per Metode Pembayaran</h2>
                            {financial.by_method.length === 0 ? (
                                <p className="text-[14px] text-[#465753]">Belum ada pembayaran pada periode ini.</p>
                            ) : (
                                <ul className="space-y-2">
                                    {financial.by_method.map((row) => (
                                        <li
                                            key={row.code}
                                            className="flex items-center justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-3 text-[15px]"
                                        >
                                            <span>
                                                <strong className="text-[#162220]">{row.name}</strong>{' '}
                                                <span className="tabular-nums text-[13px] text-[#465753]">({row.tx_count} transaksi)</span>
                                            </span>
                                            <span className="tabular-nums font-bold text-[#162220]">{formatRupiah(row.total_amount)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h2 className="text-lg font-bold text-[#162220]">Rincian per Kategori Item Tagihan</h2>
                            {financial.by_category.length === 0 ? (
                                <p className="text-[14px] text-[#465753]">Belum ada item invoice pada periode ini.</p>
                            ) : (
                                <ul className="space-y-2">
                                    {financial.by_category.map((row) => (
                                        <li
                                            key={row.item_type}
                                            className="flex items-center justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-3 text-[15px]"
                                        >
                                            <span>
                                                <strong className="text-[#162220]">{CATEGORY_LABELS[row.item_type] ?? row.item_type}</strong>{' '}
                                                <span className="tabular-nums text-[13px] text-[#465753]">({row.item_count} item)</span>
                                            </span>
                                            <span className="tabular-nums font-bold text-[#162220]">{formatRupiah(row.total_amount)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>

                    <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                        <h2 className="text-lg font-bold text-[#162220]">Riwayat Pembayaran ({financial.recent_payments.length})</h2>
                        {financial.recent_payments.length === 0 ? (
                            <DataState
                                variant="empty"
                                title="Tidak ada transaksi pada periode terpilih"
                                description="Ubah rentang tanggal atau filter metode pembayaran untuk melihat transaksi lain."
                            />
                        ) : (
                            <div className="space-y-2.5 lg:hidden">
                                {financial.recent_payments.map((row) => (
                                    <article key={row.payment_number} className="space-y-1.5 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3.5 text-[14px]">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="tabular-nums font-bold text-[#0F5C58]">{row.payment_number}</span>
                                            <StatusTag tone="teal">{row.method_name}</StatusTag>
                                        </div>
                                        <p className="font-semibold text-[#162220]">
                                            {row.patient_name} ({row.patient_number})
                                        </p>
                                        <p className="tabular-nums font-bold text-[#162220]">{formatRupiah(row.amount)}</p>
                                        <p className="tabular-nums text-[12px] text-[#465753]">
                                            {row.invoice_number} | {row.paid_at ? new Date(row.paid_at).toLocaleString('id-ID') : '-'}
                                        </p>
                                    </article>
                                ))}
                            </div>
                        )}
                        {financial.recent_payments.length > 0 && (
                            <div className="hidden overflow-x-auto lg:block">
                                <table className="w-full border-collapse text-left text-[14px]">
                                    <thead className="border-b border-[#D5DFDC] bg-[#F8F9F7] text-[13px] text-[#465753]">
                                        <tr>
                                            <th className="px-3 py-2.5">No. Pembayaran</th>
                                            <th className="px-3 py-2.5">No. Invoice</th>
                                            <th className="px-3 py-2.5">Pasien</th>
                                            <th className="px-3 py-2.5">Metode</th>
                                            <th className="px-3 py-2.5 text-right">Nominal</th>
                                            <th className="px-3 py-2.5">Waktu</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-[#D5DFDC]">
                                        {financial.recent_payments.map((row) => (
                                            <tr key={row.payment_number}>
                                                <td className="px-3 py-2.5 tabular-nums font-semibold text-[#0F5C58]">{row.payment_number}</td>
                                                <td className="px-3 py-2.5 tabular-nums">{row.invoice_number}</td>
                                                <td className="px-3 py-2.5">
                                                    {row.patient_name}{' '}
                                                    <span className="tabular-nums text-[#465753]">({row.patient_number})</span>
                                                </td>
                                                <td className="px-3 py-2.5">{row.method_name}</td>
                                                <td className="px-3 py-2.5 text-right tabular-nums font-bold">{formatRupiah(row.amount)}</td>
                                                <td className="px-3 py-2.5 tabular-nums text-[#465753]">
                                                    {row.paid_at ? new Date(row.paid_at).toLocaleString('id-ID') : '-'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                </div>
            )}

            {tab === 'operational' && (
                <div className="space-y-6">
                    <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <p className="text-[14px] text-[#465753]">Order Lab Tervalidasi</p>
                            <p className="mt-1 tabular-nums text-2xl font-bold text-[#162220]">{operational.lab_validated_count}</p>
                        </div>
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <p className="text-[14px] text-[#465753]">Penyerahan Resep Farmasi</p>
                            <p className="mt-1 tabular-nums text-2xl font-bold text-[#162220]">{operational.rx_dispensed_count}</p>
                        </div>
                        <div className="rounded-[12px] border border-[#EAC4AA] bg-[#FDF3EC] p-5">
                            <p className="text-[14px] text-[#7A3511]">Obat Stok Rendah</p>
                            <p className="mt-1 tabular-nums text-2xl font-bold text-[#7A3511]">{operational.low_stock_medicines.length}</p>
                        </div>
                        <div className="rounded-[12px] border border-[#EAC4AA] bg-[#FDF3EC] p-5">
                            <p className="text-[14px] text-[#7A3511]">Batch ED &lt;= 90 Hari</p>
                            <p className="mt-1 tabular-nums text-2xl font-bold text-[#7A3511]">{operational.expiring_batches.length}</p>
                        </div>
                    </section>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h2 className="text-lg font-bold text-[#162220]">Kunjungan per Area Layanan</h2>
                            {operational.visits_by_queue_type.length === 0 ? (
                                <p className="text-[14px] text-[#465753]">Belum ada kunjungan pada periode ini.</p>
                            ) : (
                                <ul className="space-y-2">
                                    {operational.visits_by_queue_type.map((row) => (
                                        <li
                                            key={row.code}
                                            className="flex items-center justify-between rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-2.5 text-[15px]"
                                        >
                                            <span>
                                                {row.name} ({row.code})
                                            </span>
                                            <span className="tabular-nums font-bold">{row.total}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h2 className="text-lg font-bold text-[#162220]">Kunjungan per Status</h2>
                            {operational.visits_by_status.length === 0 ? (
                                <p className="text-[14px] text-[#465753]">Belum ada kunjungan pada periode ini.</p>
                            ) : (
                                <ul className="space-y-2">
                                    {operational.visits_by_status.map((row) => (
                                        <li
                                            key={row.status}
                                            className="flex items-center justify-between rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-2.5 text-[15px]"
                                        >
                                            <span>{row.status}</span>
                                            <span className="tabular-nums font-bold">{row.total}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h2 className="text-lg font-bold text-[#162220]">Obat di Bawah Stok Minimum</h2>
                            {operational.low_stock_medicines.length === 0 ? (
                                <p className="text-[14px] text-[#465753]">Seluruh stok obat berada di atas batas minimum.</p>
                            ) : (
                                <ul className="space-y-2 text-[14px]">
                                    {operational.low_stock_medicines.map((med) => (
                                        <li key={med.medicine_code} className="flex items-center justify-between rounded-[8px] border border-[#EAC4AA] bg-[#FDF3EC] px-3.5 py-2.5">
                                            <div>
                                                <p className="font-semibold text-[#162220]">{med.name}</p>
                                                <p className="tabular-nums text-[12px] text-[#7A3511]">Min: {med.minimum_stock} {med.unit_name}</p>
                                            </div>
                                            <StatusTag tone="warning">
                                                <span className="tabular-nums">Sisa: {med.available_stock}</span>
                                            </StatusTag>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h2 className="text-lg font-bold text-[#162220]">Batch Mendekati Kedaluwarsa (&lt;= 90 Hari)</h2>
                            {operational.expiring_batches.length === 0 ? (
                                <p className="text-[14px] text-[#465753]">Tidak ada batch aktif yang mendekati kedaluwarsa dalam 90 hari.</p>
                            ) : (
                                <ul className="space-y-2 text-[14px]">
                                    {operational.expiring_batches.map((b) => (
                                        <li key={`${b.medicine_name}-${b.batch_number}`} className="flex items-center justify-between rounded-[8px] border border-[#EAC4AA] bg-[#FDF3EC] px-3.5 py-2.5">
                                            <div>
                                                <p className="font-semibold text-[#162220]">{b.medicine_name}</p>
                                                <p className="tabular-nums text-[12px] text-[#7A3511]">
                                                    Batch {b.batch_number} | ED: {b.expiry_date}
                                                </p>
                                            </div>
                                            <span className="tabular-nums font-bold text-[#7A3511]">{b.on_hand_quantity}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>
                </div>
            )}
        </ClinicShell>
    );
}
