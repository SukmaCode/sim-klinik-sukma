import { AlertBanner } from '@/components/clinic/AlertBanner';
import { DataState } from '@/components/clinic/DataState';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface ActiveShift {
    id: string;
    shift_number: string;
    status: string;
    opened_at: string | null;
    opening_cash: number;
    cash_payments: number;
    cash_refunds: number;
    cash_in: number;
    cash_out: number;
    expected_cash: number;
    transactions: Array<{
        id: string;
        transaction_type: string;
        amount: number;
        reason: string;
        recorder_name: string;
        created_at: string | null;
    }>;
}

interface ShiftHistoryRow {
    id: string;
    shift_number: string;
    cashier_name: string;
    reviewer_name: string | null;
    status: string;
    opened_at: string | null;
    closed_at: string | null;
    opening_cash: number;
    expected_cash: number | null;
    actual_cash: number | null;
    cash_difference: number | null;
    closing_notes: string | null;
}

interface CashierShiftsIndexProps {
    activeShift: ActiveShift | null;
    shifts: ShiftHistoryRow[];
    permissions: {
        canOperate: boolean;
        canReview: boolean;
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

function shiftTone(status: string): StatusTone {
    if (status === 'reviewed') return 'success';
    if (status === 'open') return 'teal';
    return 'warning';
}

export default function CashierShiftsIndex({ activeShift, shifts, permissions }: CashierShiftsIndexProps) {
    const openForm = useForm({ opening_cash: '0' });
    const txForm = useForm({ transaction_type: 'cash_in', amount: '', reason: '' });
    const closeForm = useForm({
        actual_cash: activeShift ? String(activeShift.expected_cash) : '0',
        closing_notes: '',
    });

    const submitOpen: FormEventHandler = (event) => {
        event.preventDefault();
        openForm.post(route('billing.shifts.open'), { preserveScroll: true });
    };

    const submitTx: FormEventHandler = (event) => {
        event.preventDefault();
        if (!activeShift) return;
        txForm.post(route('billing.shifts.transactions.store', activeShift.id), {
            preserveScroll: true,
            onSuccess: () => txForm.reset('amount', 'reason'),
        });
    };

    const submitClose: FormEventHandler = (event) => {
        event.preventDefault();
        if (!activeShift) return;
        closeForm.post(route('billing.shifts.close', activeShift.id), { preserveScroll: true });
    };

    return (
        <ClinicShell
            title="Sesi Kasir & Rekonsiliasi"
            subtitle="Kasir wajib membuka sesi kasir sebelum menerima pembayaran tunai atau transfer."
            actions={
                <Button asChild variant="outline">
                    <Link href={route('billing.index')}>Kembali ke Kasir</Link>
                </Button>
            }
        >
            <Head title="Sesi Kasir" />

            {permissions.canOperate && !activeShift && (
                <form onSubmit={submitOpen} className="max-w-[460px] space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                    <h2 className="text-lg font-bold text-[#162220]">Buka Sesi Kasir Baru</h2>
                    <AlertBanner tone="info">
                        Masukkan modal kas awal (uang kembalian di laci) untuk memulai sesi penerimaan pembayaran hari ini.
                    </AlertBanner>
                    <div className="space-y-1.5">
                        <Label htmlFor="shf-opening">Modal Kas Awal (Rp)</Label>
                        <Input
                            id="shf-opening"
                            type="number"
                            min="0"
                            value={openForm.data.opening_cash}
                            onChange={(e) => openForm.setData('opening_cash', e.target.value)}
                            className="tabular-nums"
                            required
                        />
                        {openForm.errors.opening_cash && <p className="text-[13px] text-[#912018]">{openForm.errors.opening_cash}</p>}
                    </div>
                    <Button type="submit" size="lg" className="w-full" disabled={openForm.processing}>
                        Buka Sesi Kasir
                    </Button>
                </form>
            )}

            {activeShift && (
                <div className="grid gap-6 lg:grid-cols-[55fr_45fr]">
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p className="tabular-nums text-[13px] font-bold text-[#0F5C58]">{activeShift.shift_number}</p>
                                <h2 className="text-lg font-bold text-[#162220]">Sesi Kasir Aktif</h2>
                            </div>
                            <StatusTag tone="teal">Terbuka</StatusTag>
                        </div>

                        <dl className="grid grid-cols-2 gap-3 text-[14px] sm:grid-cols-3">
                            <div className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3">
                                <dt className="text-[12px] text-[#465753]">Modal Awal</dt>
                                <dd className="tabular-nums font-bold">{formatRupiah(activeShift.opening_cash)}</dd>
                            </div>
                            <div className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3">
                                <dt className="text-[12px] text-[#465753]">Bayar Tunai (+)</dt>
                                <dd className="tabular-nums font-bold text-[#145336]">{formatRupiah(activeShift.cash_payments)}</dd>
                            </div>
                            <div className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3">
                                <dt className="text-[12px] text-[#465753]">Refund Tunai (-)</dt>
                                <dd className="tabular-nums font-bold text-[#912018]">{formatRupiah(activeShift.cash_refunds)}</dd>
                            </div>
                            <div className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3">
                                <dt className="text-[12px] text-[#465753]">Kas Masuk (+)</dt>
                                <dd className="tabular-nums font-bold">{formatRupiah(activeShift.cash_in)}</dd>
                            </div>
                            <div className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3">
                                <dt className="text-[12px] text-[#465753]">Kas Keluar (-)</dt>
                                <dd className="tabular-nums font-bold">{formatRupiah(activeShift.cash_out)}</dd>
                            </div>
                            <div className="rounded-[8px] border border-[#B6D3CE] bg-[#E7F1EF] p-3">
                                <dt className="text-[12px] text-[#0B4946]">Kas Diharapkan</dt>
                                <dd className="tabular-nums font-bold text-[#0B4946]">{formatRupiah(activeShift.expected_cash)}</dd>
                            </div>
                        </dl>

                        <div className="space-y-2 border-t border-[#D5DFDC] pt-4">
                            <h3 className="text-[15px] font-bold text-[#162220]">Mutasi Kas Sesi ({activeShift.transactions.length})</h3>
                            {activeShift.transactions.length === 0 ? (
                                <p className="text-[14px] text-[#465753]">Belum ada catatan kas masuk atau kas keluar tambahan.</p>
                            ) : (
                                <ul className="space-y-2 text-[14px]">
                                    {activeShift.transactions.map((tx) => (
                                        <li key={tx.id} className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-3 py-2">
                                            <div>
                                                <p className="font-semibold text-[#162220]">{tx.reason}</p>
                                                <p className="text-[12px] text-[#465753]">
                                                    {tx.transaction_type === 'cash_in' ? 'Kas Masuk' : 'Kas Keluar'} | {tx.recorder_name}
                                                </p>
                                            </div>
                                            <span className="tabular-nums font-bold">
                                                {tx.transaction_type === 'cash_in' ? '+' : '-'}
                                                {formatRupiah(tx.amount)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </section>

                    <div className="space-y-6">
                        <form onSubmit={submitTx} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h3 className="text-base font-bold text-[#162220]">Catat Kas Masuk / Keluar</h3>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="tx-type">Jenis</Label>
                                    <select
                                        id="tx-type"
                                        value={txForm.data.transaction_type}
                                        onChange={(e) => txForm.setData('transaction_type', e.target.value)}
                                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    >
                                        <option value="cash_in">Kas Masuk</option>
                                        <option value="cash_out">Kas Keluar</option>
                                    </select>
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="tx-amount">Nominal (Rp)</Label>
                                    <Input
                                        id="tx-amount"
                                        type="number"
                                        min="1"
                                        value={txForm.data.amount}
                                        onChange={(e) => txForm.setData('amount', e.target.value)}
                                        className="tabular-nums"
                                        required
                                    />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="tx-reason">Alasan (Wajib)</Label>
                                <Input
                                    id="tx-reason"
                                    value={txForm.data.reason}
                                    onChange={(e) => txForm.setData('reason', e.target.value)}
                                    required
                                />
                            </div>
                            <Button type="submit" variant="secondary" className="w-full" disabled={txForm.processing}>
                                Simpan Mutasi Kas
                            </Button>
                        </form>

                        <form onSubmit={submitClose} className="space-y-3 rounded-[12px] border border-[#EAC4AA] bg-[#FDF3EC] p-5">
                            <h3 className="text-base font-bold text-[#7A3511]">Tutup Sesi Kasir</h3>
                            <div className="space-y-1">
                                <Label htmlFor="cl-cash">Uang Fisik Aktual di Laci (Rp)</Label>
                                <Input
                                    id="cl-cash"
                                    type="number"
                                    min="0"
                                    value={closeForm.data.actual_cash}
                                    onChange={(e) => closeForm.setData('actual_cash', e.target.value)}
                                    className="tabular-nums"
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="cl-notes">Catatan Tutup Shift (Opsional)</Label>
                                <Input
                                    id="cl-notes"
                                    value={closeForm.data.closing_notes}
                                    onChange={(e) => closeForm.setData('closing_notes', e.target.value)}
                                />
                            </div>
                            <Button type="submit" className="w-full" disabled={closeForm.processing}>
                                Tutup &amp; Rekonsiliasi Sesi
                            </Button>
                        </form>
                    </div>
                </div>
            )}

            <section className="space-y-3">
                <h2 className="text-lg font-bold text-[#162220]">Riwayat Sesi Kasir ({shifts.length})</h2>
                {shifts.length === 0 ? (
                    <DataState variant="empty" title="Belum ada riwayat sesi kasir" description="Buka sesi kasir pertama untuk mulai mencatat rekonsiliasi kas." />
                ) : (
                    <div className="space-y-2.5">
                        {shifts.map((shift) => (
                            <article key={shift.id} className="flex flex-wrap items-center justify-between gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="tabular-nums font-bold text-[#0F5C58]">{shift.shift_number}</span>
                                        <StatusTag tone={shiftTone(shift.status)}>{shift.status}</StatusTag>
                                    </div>
                                    <p className="font-semibold text-[#162220]">{shift.cashier_name}</p>
                                    <p className="tabular-nums text-[13px] text-[#465753]">
                                        Modal: {formatRupiah(shift.opening_cash)}
                                        {shift.expected_cash !== null ? ` | Diharapkan: ${formatRupiah(shift.expected_cash)}` : ''}
                                        {shift.actual_cash !== null ? ` | Aktual: ${formatRupiah(shift.actual_cash)}` : ''}
                                        {shift.cash_difference !== null ? ` | Selisih: ${formatRupiah(shift.cash_difference)}` : ''}
                                    </p>
                                    {shift.closing_notes && <p className="text-[13px] text-[#465753]">{shift.closing_notes}</p>}
                                </div>
                                {permissions.canReview && shift.status === 'closed' && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        onClick={() => router.post(route('billing.shifts.review', shift.id), {}, { preserveScroll: true })}
                                    >
                                        Tandai Ditinjau
                                    </Button>
                                )}
                            </article>
                        ))}
                    </div>
                )}
            </section>
        </ClinicShell>
    );
}
