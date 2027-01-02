import { AlertBanner } from '@/components/clinic/AlertBanner';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Loader2, RefreshCw, X } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface InvoiceItemRow {
    id: string;
    item_type: string;
    item_code: string | null;
    description: string;
    quantity: number;
    unit_name: string | null;
    unit_price: number;
    line_total: number;
}

interface PaymentRow {
    id: string;
    payment_number: string;
    method_name: string;
    method_code: string;
    amount: number;
    status: string;
    paid_at: string | null;
    cashier_name: string;
    notes: string | null;
    receipt: {
        id: string;
        receipt_number: string;
        print_count: number;
    } | null;
    refunded_total: number;
    refunds: Array<{
        id: string;
        refund_number: string;
        amount: number;
        reason: string;
        status: string;
        processed_at: string | null;
    }>;
}

interface QrisIntentRow {
    id: string;
    order_id: string;
    amount: number;
    payment_status: string;
    sync_status: string;
    qr_payload: string | null;
    provider_transaction_id: string | null;
    expires_at: string | null;
    paid_at: string | null;
    last_synced_at: string | null;
}

interface InvoiceDetailProps {
    invoice: {
        id: string;
        invoice_number: string;
        visit_id: string | null;
        status: string;
        subtotal: number;
        discount_amount: number;
        tax_amount: number;
        total_amount: number;
        amount_paid: number;
        balance_due: number;
        issued_at: string | null;
        void_reason: string | null;
        notes: string | null;
        items: InvoiceItemRow[];
        payments: PaymentRow[];
    };
    visit: {
        id: string;
        visit_number: string;
        status: string;
        has_signed_doctor_note: boolean;
        has_pending_prescription: boolean;
        has_pending_lab?: boolean;
        unbilled_count: number;
    } | null;
    patient: {
        id: string;
        patient_number: string;
        full_name: string;
    } | null;
    paymentMethods: Array<{
        id: string;
        code: string;
        name: string;
        method_type: string;
    }>;
    qrisConfig?: {
        enabled: boolean;
        method_id: string | null;
        sandbox_mode: boolean;
    };
    qrisIntents?: QrisIntentRow[];
    hasOpenShift?: boolean;
    permissions: {
        canPay: boolean;
        canVoid: boolean;
        canRefund: boolean;
        canManageVisit: boolean;
        canCreateInvoice: boolean;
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

function invoiceTone(status: string): StatusTone {
    if (status === 'paid') return 'success';
    if (status === 'void' || status === 'cancelled') return 'danger';
    if (status === 'partially_paid' || status === 'open' || status === 'overdue') return 'warning';
    return 'neutral';
}

const INVOICE_LABELS: Record<string, string> = {
    draft: 'Draft',
    open: 'Belum Lunas',
    partially_paid: 'Dibayar Sebagian',
    paid: 'Lunas',
    void: 'Void',
    cancelled: 'Dibatalkan',
    overdue: 'Jatuh Tempo',
};

function qrisStatusTone(status: string): StatusTone {
    if (status === 'paid' || status === 'synced') return 'success';
    if (status === 'failed' || status === 'expired' || status === 'cancelled' || status === 'needs_review') return 'danger';
    return 'warning';
}

export default function InvoiceDetail({
    invoice,
    visit,
    patient,
    paymentMethods,
    qrisConfig = { enabled: false, method_id: null, sandbox_mode: false },
    qrisIntents = [],
    hasOpenShift = false,
    permissions,
}: InvoiceDetailProps) {
    const [voidOpen, setVoidOpen] = useState(false);
    const [refundTarget, setRefundTarget] = useState<PaymentRow | null>(null);
    const [syncingQris, setSyncingQris] = useState(false);
    const [simulatingIntentId, setSimulatingIntentId] = useState<string | null>(null);

    const paymentForm = useForm<{ payment_method_id: string; amount: string; notes: string; shift?: string }>({
        payment_method_id: paymentMethods[0]?.id ?? '',
        amount: String(invoice.balance_due),
        notes: '',
    });

    const qrisForm = useForm<{ amount: string; shift?: string; qris?: string }>({
        amount: String(invoice.balance_due),
    });

    const voidForm = useForm({ reason: '' });
    const refundForm = useForm({ amount: '', reason: '' });

    useEffect(() => {
        paymentForm.setData('amount', String(invoice.balance_due));
        qrisForm.setData('amount', String(invoice.balance_due));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [invoice.balance_due]);

    useEffect(() => {
        if (!voidOpen && !refundTarget) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setVoidOpen(false);
                setRefundTarget(null);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [voidOpen, refundTarget]);

    const submitPayment: FormEventHandler = (event) => {
        event.preventDefault();
        paymentForm.post(route('billing.invoices.payments.store', invoice.id), {
            preserveScroll: true,
            onSuccess: () => paymentForm.setData('notes', ''),
        });
    };

    const submitQrisIntent: FormEventHandler = (event) => {
        event.preventDefault();
        qrisForm.post(route('billing.invoices.qris.store', invoice.id), {
            preserveScroll: true,
        });
    };

    const triggerQrisSync = () => {
        setSyncingQris(true);
        router.post(
            route('billing.qris.sync'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setSyncingQris(false),
            },
        );
    };

    const simulateSandboxPaid = (intentId: string) => {
        setSimulatingIntentId(intentId);
        router.post(
            route('billing.qris.simulate-paid', intentId),
            {},
            {
                preserveScroll: true,
                onFinish: () => setSimulatingIntentId(null),
            },
        );
    };

    const submitVoid: FormEventHandler = (event) => {
        event.preventDefault();
        voidForm.post(route('billing.invoices.void', invoice.id), {
            preserveScroll: true,
            onSuccess: () => setVoidOpen(false),
        });
    };

    const submitRefund: FormEventHandler = (event) => {
        event.preventDefault();
        if (!refundTarget) return;
        refundForm.post(route('billing.payments.refunds.store', refundTarget.id), {
            preserveScroll: true,
            onSuccess: () => setRefundTarget(null),
        });
    };

    const openRefundModal = (payment: PaymentRow) => {
        const remaining = Math.max(0, payment.amount - payment.refunded_total);
        refundForm.setData({ amount: String(remaining), reason: '' });
        setRefundTarget(payment);
    };

    const canAcceptPayment =
        permissions.canPay &&
        !['paid', 'void', 'cancelled'].includes(invoice.status) &&
        invoice.balance_due > 0 &&
        paymentMethods.length > 0;

    const canCompleteVisit =
        visit &&
        permissions.canManageVisit &&
        visit.status !== 'completed' &&
        visit.status !== 'cancelled' &&
        visit.has_signed_doctor_note &&
        !visit.has_pending_prescription &&
        !visit.has_pending_lab &&
        invoice.status === 'paid';

    return (
        <ClinicShell
            title={`Invoice ${invoice.invoice_number}`}
            subtitle={patient ? `${patient.full_name} (${patient.patient_number})` : 'Detail tagihan dan pembayaran'}
            actions={
                <Button asChild variant="outline">
                    <Link href={route('billing.index')}>Kembali ke Kasir</Link>
                </Button>
            }
        >
            <Head title={`Invoice ${invoice.invoice_number}`} />

            {invoice.status === 'void' && (
                <AlertBanner tone="danger" title="Invoice Dibatalkan (Void)">
                    Alasan: {invoice.void_reason ?? '-'}
                </AlertBanner>
            )}

            {/* Desktop 55% / 45% split */}
            <div className="grid gap-6 lg:grid-cols-[55fr_45fr]">
                {/* Left: Snapshot Items & Payment History */}
                <div className="space-y-6">
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-lg font-bold text-[#162220]">Rincian Item Tagihan</h2>
                            <StatusTag tone={invoiceTone(invoice.status)}>{INVOICE_LABELS[invoice.status] ?? invoice.status}</StatusTag>
                        </div>

                        <div className="space-y-2.5">
                            {invoice.items.map((item) => (
                                <div
                                    key={item.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-3 text-[15px]"
                                >
                                    <div>
                                        <p className="font-semibold text-[#162220]">{item.description}</p>
                                        <p className="tabular-nums text-[13px] text-[#465753]">
                                            {item.item_type === 'medicine' ? 'Obat' : item.item_type === 'lab' ? 'Laboratorium' : 'Layanan'} | {item.quantity}{' '}
                                            {item.unit_name ?? 'unit'} x {formatRupiah(item.unit_price)}
                                        </p>
                                    </div>
                                    <p className="tabular-nums font-bold text-[#162220]">{formatRupiah(item.line_total)}</p>
                                </div>
                            ))}
                        </div>

                        <dl className="space-y-2 border-t border-[#D5DFDC] pt-4 text-[15px]">
                            <div className="flex justify-between">
                                <dt className="text-[#465753]">Subtotal</dt>
                                <dd className="tabular-nums font-medium text-[#162220]">{formatRupiah(invoice.subtotal)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-[#465753]">Diskon Nominal</dt>
                                <dd className="tabular-nums font-medium text-[#162220]">{formatRupiah(invoice.discount_amount)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-[#465753]">Pajak</dt>
                                <dd className="tabular-nums font-medium text-[#162220]">{formatRupiah(invoice.tax_amount)}</dd>
                            </div>
                            <div className="flex justify-between border-t border-[#D5DFDC] pt-2 text-lg font-bold">
                                <dt className="text-[#162220]">Total Tagihan</dt>
                                <dd className="tabular-nums text-[#162220]">{formatRupiah(invoice.total_amount)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-[#145336]">Sudah Dibayar</dt>
                                <dd className="tabular-nums font-semibold text-[#145336]">{formatRupiah(invoice.amount_paid)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="font-semibold text-[#162220]">Sisa Tagihan</dt>
                                <dd className="tabular-nums text-lg font-bold text-[#0F5C58]">{formatRupiah(invoice.balance_due)}</dd>
                            </div>
                        </dl>
                    </section>

                    <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Riwayat Pembayaran &amp; Struk ({invoice.payments.length})</h2>
                        {invoice.payments.length === 0 ? (
                            <p className="text-[15px] text-[#465753]">Belum ada pembayaran tercatat untuk invoice ini.</p>
                        ) : (
                            <div className="space-y-3">
                                {invoice.payments.map((payment) => (
                                    <div key={payment.id} className="space-y-2 rounded-[10px] border border-[#D5DFDC] bg-[#F8F9F7] p-4 text-[14px]">
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <p className="tabular-nums font-bold text-[#162220]">{payment.payment_number}</p>
                                                <p className="text-[#465753]">
                                                    {payment.method_name} | Kasir: {payment.cashier_name}
                                                </p>
                                                <p className="tabular-nums text-[12px] text-[#465753]">
                                                    {payment.paid_at ? new Date(payment.paid_at).toLocaleString('id-ID') : '-'}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="tabular-nums text-base font-bold text-[#162220]">{formatRupiah(payment.amount)}</p>
                                                <StatusTag tone={payment.status === 'paid' ? 'success' : 'warning'}>{payment.status}</StatusTag>
                                            </div>
                                        </div>

                                        {payment.refunds.length > 0 && (
                                            <div className="space-y-1 border-t border-[#D5DFDC] pt-2 text-[13px] text-[#912018]">
                                                {payment.refunds.map((ref) => (
                                                    <p key={ref.id} className="tabular-nums">
                                                        Refund {ref.refund_number}: {formatRupiah(ref.amount)} ({ref.reason})
                                                    </p>
                                                ))}
                                            </div>
                                        )}

                                        <div className="flex flex-wrap gap-2 pt-1">
                                            {payment.receipt && (
                                                <Button asChild size="sm" variant="outline">
                                                    <Link href={route('billing.receipts.show', payment.receipt.id)}>Lihat / Cetak Struk</Link>
                                                </Button>
                                            )}
                                            {permissions.canRefund &&
                                                ['paid', 'partially_refunded'].includes(payment.status) &&
                                                payment.amount > payment.refunded_total && (
                                                    <Button type="button" size="sm" variant="destructive" onClick={() => openRefundModal(payment)}>
                                                        Proses Refund
                                                    </Button>
                                                )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>

                {/* Right: Payment Form & Visit Completion */}
                <aside className="space-y-6">
                    {canAcceptPayment && (
                        <form onSubmit={submitPayment} className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                            <h2 className="text-lg font-bold text-[#162220]">Terima Pembayaran (Split / Penuh)</h2>

                            {!hasOpenShift && (
                                <AlertBanner tone="warning" title="Sesi Kasir Belum Dibuka">
                                    <p>Kasir wajib membuka sesi kasir sebelum menerima pembayaran.</p>
                                    <Button asChild variant="outline" size="sm" className="mt-2">
                                        <Link href={route('billing.shifts.index')}>Buka Sesi Kasir</Link>
                                    </Button>
                                </AlertBanner>
                            )}

                            {paymentForm.errors.shift && <AlertBanner tone="danger">{paymentForm.errors.shift}</AlertBanner>}

                            <div className="space-y-1.5">
                                <Label htmlFor="pay-method">Metode Pembayaran Lokal</Label>
                                <select
                                    id="pay-method"
                                    value={paymentForm.data.payment_method_id}
                                    onChange={(e) => paymentForm.setData('payment_method_id', e.target.value)}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    required
                                >
                                    {paymentMethods.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                                {paymentForm.errors.payment_method_id && (
                                    <p className="text-[14px] text-[#912018]">{paymentForm.errors.payment_method_id}</p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pay-amount">Nominal Dibayar (Rp)</Label>
                                <Input
                                    id="pay-amount"
                                    type="number"
                                    min="1"
                                    max={invoice.balance_due}
                                    value={paymentForm.data.amount}
                                    onChange={(e) => paymentForm.setData('amount', e.target.value)}
                                    className="tabular-nums"
                                    required
                                />
                                {paymentForm.errors.amount && <p className="text-[14px] font-medium text-[#912018]">{paymentForm.errors.amount}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pay-notes">Catatan Pembayaran (Opsional)</Label>
                                <Input
                                    id="pay-notes"
                                    value={paymentForm.data.notes}
                                    onChange={(e) => paymentForm.setData('notes', e.target.value)}
                                    placeholder="Misal: Bagian tunai split payment"
                                />
                            </div>

                            <AlertBanner tone="info">
                                Saat server lokal offline atau jaringan internet terputus, terima pembayaran melalui Tunai.
                            </AlertBanner>

                            <Button type="submit" size="lg" className="w-full" disabled={paymentForm.processing || !hasOpenShift}>
                                {paymentForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>Terima Pembayaran</span>
                            </Button>
                        </form>
                    )}

                    {(qrisConfig.enabled || qrisIntents.length > 0) && (
                        <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-lg font-bold text-[#162220]">Pembayaran QRIS Dinamis</h2>
                                {qrisConfig.sandbox_mode && <StatusTag tone="teal">Mode Sandbox</StatusTag>}
                            </div>

                            {canAcceptPayment && qrisConfig.enabled && (
                                <form onSubmit={submitQrisIntent} className="space-y-3 border-b border-[#D5DFDC] pb-4" noValidate>
                                    {qrisForm.errors.shift && <AlertBanner tone="danger">{qrisForm.errors.shift}</AlertBanner>}
                                    {qrisForm.errors.qris && <AlertBanner tone="danger">{qrisForm.errors.qris}</AlertBanner>}
                                    <div className="space-y-1.5">
                                        <Label htmlFor="qris-amount">Nominal QRIS (Rp)</Label>
                                        <Input
                                            id="qris-amount"
                                            type="number"
                                            min="1"
                                            max={invoice.balance_due}
                                            value={qrisForm.data.amount}
                                            onChange={(e) => qrisForm.setData('amount', e.target.value)}
                                            className="tabular-nums"
                                            required
                                        />
                                        {qrisForm.errors.amount && (
                                            <p className="text-[14px] font-medium text-[#912018]">{qrisForm.errors.amount}</p>
                                        )}
                                    </div>
                                    <Button type="submit" variant="secondary" size="lg" className="w-full" disabled={qrisForm.processing || !hasOpenShift}>
                                        {qrisForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                        <span>Buat Tagihan QRIS</span>
                                    </Button>
                                </form>
                            )}

                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-[14px] text-[#465753]">Riwayat Intent QRIS ({qrisIntents.length})</p>
                                <Button type="button" variant="outline" size="sm" disabled={syncingQris} onClick={triggerQrisSync}>
                                    <RefreshCw className={`size-4 stroke-[2] ${syncingQris ? 'animate-spin' : ''}`} aria-hidden="true" />
                                    <span>Sinkronkan Status QRIS</span>
                                </Button>
                            </div>

                            {qrisIntents.length === 0 ? (
                                <p className="text-[14px] text-[#465753]">Belum ada tagihan QRIS dibuat untuk invoice ini.</p>
                            ) : (
                                <div className="space-y-3">
                                    {qrisIntents.map((intent) => (
                                        <div key={intent.id} className="space-y-2 rounded-[10px] border border-[#D5DFDC] bg-[#F8F9F7] p-3.5 text-[14px]">
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <p className="truncate font-bold text-[#162220] tabular-nums">{intent.order_id}</p>
                                                    <p className="font-semibold text-[#0F5C58] tabular-nums">{formatRupiah(intent.amount)}</p>
                                                </div>
                                                <div className="flex flex-wrap gap-1.5">
                                                    <StatusTag tone={qrisStatusTone(intent.payment_status)}>
                                                        Bayar: {intent.payment_status}
                                                    </StatusTag>
                                                    <StatusTag tone={qrisStatusTone(intent.sync_status)}>
                                                        Sync: {intent.sync_status}
                                                    </StatusTag>
                                                </div>
                                            </div>

                                            {intent.qr_payload && intent.payment_status === 'pending' && (
                                                <div className="space-y-1">
                                                    <p className="text-[12px] font-semibold text-[#465753]">Payload QRIS:</p>
                                                    <code className="block max-h-20 overflow-auto rounded-[6px] border border-[#D5DFDC] bg-white p-2 text-[12px] break-all text-[#162220]">
                                                        {intent.qr_payload}
                                                    </code>
                                                </div>
                                            )}

                                            {intent.expires_at && (
                                                <p className="text-[12px] text-[#465753] tabular-nums">
                                                    Kedaluwarsa: {new Date(intent.expires_at).toLocaleString('id-ID')}
                                                </p>
                                            )}

                                            {qrisConfig.sandbox_mode && intent.payment_status === 'pending' && permissions.canPay && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="w-full"
                                                    disabled={simulatingIntentId === intent.id}
                                                    onClick={() => simulateSandboxPaid(intent.id)}
                                                >
                                                    {simulatingIntentId === intent.id && (
                                                        <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />
                                                    )}
                                                    <span>Simulasikan Webhook Lunas (Sandbox)</span>
                                                </Button>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            )}
                        </section>
                    )}

                    {visit && (
                        <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <h2 className="text-base font-bold text-[#162220]">Status Penyelesaian Kunjungan</h2>
                            <p className="text-[14px] text-[#465753]">
                                Kunjungan <span className="tabular-nums font-semibold text-[#162220]">{visit.visit_number}</span> saat ini berstatus{' '}
                                <strong>{visit.status}</strong>.
                            </p>
                            <ul className="space-y-1 text-[14px] text-[#162220]">
                                <li>RME Dokter Sah: {visit.has_signed_doctor_note ? 'Sudah' : 'Belum'}</li>
                                <li>Resep Farmasi: {visit.has_pending_prescription ? 'Masih menunggu penyerahan' : 'Tuntas / Tidak ada'}</li>
                                <li>Laboratorium: {visit.has_pending_lab ? 'Masih menunggu validasi' : 'Tuntas / Tidak ada'}</li>
                                <li>Tagihan Lunas: {invoice.status === 'paid' ? 'Sudah Lunas' : 'Belum Lunas'}</li>
                            </ul>

                            {visit.unbilled_count > 0 && permissions.canCreateInvoice && (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    className="w-full"
                                    onClick={() => router.post(route('billing.visits.invoice', visit.id))}
                                >
                                    Buat Invoice Tambahan ({visit.unbilled_count} item baru)
                                </Button>
                            )}

                            {canCompleteVisit && (
                                <Button
                                    type="button"
                                    className="w-full"
                                    onClick={() => router.post(route('billing.visits.complete', visit.id), {}, { preserveScroll: true })}
                                >
                                    Selesaikan Kunjungan
                                </Button>
                            )}
                        </section>
                    )}

                    {permissions.canVoid && !['void', 'cancelled', 'paid'].includes(invoice.status) && invoice.amount_paid === 0 && (
                        <Button type="button" variant="destructive" className="w-full" onClick={() => setVoidOpen(true)}>
                            Batalkan (Void) Invoice
                        </Button>
                    )}
                </aside>
            </div>

            {/* Void Modal */}
            {voidOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="void-title">
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setVoidOpen(false)} />
                    <form
                        onSubmit={submitVoid}
                        className="relative z-10 w-full max-w-[460px] space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg"
                    >
                        <div className="flex items-start justify-between gap-2">
                            <h2 id="void-title" className="text-lg font-bold text-[#162220]">
                                Void Invoice {invoice.invoice_number}
                            </h2>
                            <Button type="button" variant="outline" size="sm" onClick={() => setVoidOpen(false)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="void-reason">Alasan Void (Wajib Audit)</Label>
                            <Input
                                id="void-reason"
                                value={voidForm.data.reason}
                                onChange={(e) => voidForm.setData('reason', e.target.value)}
                                required
                            />
                            {voidForm.errors.reason && <p className="text-[14px] text-[#912018]">{voidForm.errors.reason}</p>}
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => setVoidOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" variant="destructive" disabled={voidForm.processing}>
                                Konfirmasi Void
                            </Button>
                        </div>
                    </form>
                </div>
            )}

            {/* Refund Modal */}
            {refundTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="refund-title">
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setRefundTarget(null)} />
                    <form
                        onSubmit={submitRefund}
                        className="relative z-10 w-full max-w-[460px] space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg"
                    >
                        <div className="flex items-start justify-between gap-2">
                            <h2 id="refund-title" className="text-lg font-bold text-[#162220]">
                                Refund {refundTarget.payment_number}
                            </h2>
                            <Button type="button" variant="outline" size="sm" onClick={() => setRefundTarget(null)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="rf-amount">Nominal Refund (Rp)</Label>
                            <Input
                                id="rf-amount"
                                type="number"
                                min="1"
                                max={Math.max(0, refundTarget.amount - refundTarget.refunded_total)}
                                value={refundForm.data.amount}
                                onChange={(e) => refundForm.setData('amount', e.target.value)}
                                className="tabular-nums"
                                required
                            />
                            {refundForm.errors.amount && <p className="text-[14px] text-[#912018]">{refundForm.errors.amount}</p>}
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="rf-reason">Alasan Refund (Wajib Audit)</Label>
                            <Input
                                id="rf-reason"
                                value={refundForm.data.reason}
                                onChange={(e) => refundForm.setData('reason', e.target.value)}
                                required
                            />
                            {refundForm.errors.reason && <p className="text-[14px] text-[#912018]">{refundForm.errors.reason}</p>}
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => setRefundTarget(null)}>
                                Batal
                            </Button>
                            <Button type="submit" variant="destructive" disabled={refundForm.processing}>
                                Konfirmasi Refund
                            </Button>
                        </div>
                    </form>
                </div>
            )}
        </ClinicShell>
    );
}
