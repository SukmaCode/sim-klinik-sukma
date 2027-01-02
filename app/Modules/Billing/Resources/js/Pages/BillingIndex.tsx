import { DataState } from '@/components/clinic/DataState';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface VisitRow {
    visit_id: string;
    visit_number: string;
    visit_status: string;
    payment_guarantee: string | null;
    registered_at: string;
    patient_number: string;
    patient_name: string;
    has_signed_doctor_note: boolean;
    has_pending_prescription: boolean;
    has_pending_lab?: boolean;
    billable_count: number;
    latest_invoice: {
        id: string;
        invoice_number: string;
        status: string;
        total_amount: number;
        balance_due: number;
    } | null;
}

interface InvoiceRow {
    id: string;
    invoice_number: string;
    visit_id: string | null;
    patient_name: string;
    patient_number: string;
    status: string;
    total_amount: number;
    amount_paid: number;
    balance_due: number;
    issued_at: string | null;
}

interface BillingIndexProps {
    visitRows: VisitRow[];
    invoices: InvoiceRow[];
    permissions: {
        canCreateInvoice: boolean;
        canManageVisit: boolean;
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

export default function BillingIndex({ visitRows, invoices, permissions }: BillingIndexProps) {
    const [tab, setTab] = useState<'visits' | 'invoices'>('visits');
    const [discountByVisit, setDiscountByVisit] = useState<Record<string, string>>({});

    const createInvoice = (visitId: string) => {
        const discount = Number(discountByVisit[visitId] || '0');
        router.post(
            route('billing.visits.invoice', visitId),
            { discount_amount: Number.isNaN(discount) ? 0 : Math.max(0, discount) },
            { preserveScroll: true },
        );
    };

    return (
        <ClinicShell
            title="Kasir & Tagihan"
            subtitle="Penerbitan invoice layanan serta obat yang sudah diserahkan, pembayaran Tunai/Transfer, dan penyelesaian kunjungan."
        >
            <Head title="Kasir & Tagihan" />

            <div className="flex flex-wrap gap-2">
                <Button type="button" variant={tab === 'visits' ? 'default' : 'outline'} onClick={() => setTab('visits')}>
                    Antrean Tagihan Kunjungan ({visitRows.length})
                </Button>
                <Button type="button" variant={tab === 'invoices' ? 'default' : 'outline'} onClick={() => setTab('invoices')}>
                    Daftar Invoice ({invoices.length})
                </Button>
            </div>

            {tab === 'visits' && (
                <section className="space-y-3">
                    {visitRows.length === 0 ? (
                        <DataState
                            variant="empty"
                            title="Belum ada kunjungan aktif untuk ditagihkan"
                            description="Kunjungan rawat jalan yang terdaftar akan tampil di sini setelah pemeriksaan dan farmasi."
                        />
                    ) : (
                        <div className="space-y-3">
                            {visitRows.map((row) => (
                                <article
                                    key={row.visit_id}
                                    className="flex flex-col gap-4 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5"
                                >
                                    <div className="space-y-1.5">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="tabular-nums text-[13px] font-bold text-[#0F5C58]">{row.visit_number}</p>
                                            <StatusTag tone="teal">{row.visit_status}</StatusTag>
                                            {row.has_signed_doctor_note ? (
                                                <StatusTag tone="success">RME Dokter Sah</StatusTag>
                                            ) : (
                                                <StatusTag tone="neutral">RME Belum Sah</StatusTag>
                                            )}
                                            {row.has_pending_prescription && <StatusTag tone="warning">Resep Belum Selesai</StatusTag>}
                                            {row.has_pending_lab && <StatusTag tone="warning">Lab Belum Selesai</StatusTag>}
                                        </div>
                                        <h2 className="text-base font-bold text-[#162220]">{row.patient_name}</h2>
                                        <p className="tabular-nums text-[14px] text-[#465753]">
                                            {row.patient_number} | Penjamin: {row.payment_guarantee ?? 'Umum'} | Item tagihan: {row.billable_count}
                                        </p>
                                    </div>

                                    <div className="flex flex-col gap-2 sm:items-end">
                                        {row.latest_invoice ? (
                                            <div className="flex flex-wrap items-center gap-2">
                                                <StatusTag tone={invoiceTone(row.latest_invoice.status)}>
                                                    {INVOICE_LABELS[row.latest_invoice.status] ?? row.latest_invoice.status}
                                                </StatusTag>
                                                <span className="tabular-nums text-[14px] font-semibold text-[#162220]">
                                                    Sisa: {formatRupiah(row.latest_invoice.balance_due)}
                                                </span>
                                                <Button asChild size="sm">
                                                    <Link href={route('billing.invoices.show', row.latest_invoice.id)}>Buka Invoice</Link>
                                                </Button>
                                            </div>
                                        ) : permissions.canCreateInvoice ? (
                                            <div className="flex flex-col gap-2 sm:flex-row sm:items-end">
                                                <div className="space-y-1">
                                                    <Label htmlFor={`disc-${row.visit_id}`} className="text-[13px]">
                                                        Diskon (Rp)
                                                    </Label>
                                                    <Input
                                                        id={`disc-${row.visit_id}`}
                                                        type="number"
                                                        min="0"
                                                        value={discountByVisit[row.visit_id] ?? '0'}
                                                        onChange={(e) =>
                                                            setDiscountByVisit((prev) => ({
                                                                ...prev,
                                                                [row.visit_id]: e.target.value,
                                                            }))
                                                        }
                                                        className="h-11 w-[130px] tabular-nums"
                                                    />
                                                </div>
                                                <Button
                                                    type="button"
                                                    onClick={() => createInvoice(row.visit_id)}
                                                    disabled={row.billable_count === 0}
                                                >
                                                    Buat Invoice
                                                </Button>
                                            </div>
                                        ) : (
                                            <span className="text-[14px] text-[#465753]">Belum ada invoice</span>
                                        )}
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            )}

            {tab === 'invoices' && (
                <section className="space-y-3">
                    {invoices.length === 0 ? (
                        <DataState
                            variant="empty"
                            title="Belum ada invoice yang diterbitkan"
                            description="Buat invoice pertama dari tab Antrean Tagihan Kunjungan."
                        />
                    ) : (
                        <div className="space-y-2.5">
                            {invoices.map((inv) => (
                                <article
                                    key={inv.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4"
                                >
                                    <div>
                                        <p className="tabular-nums text-[13px] font-bold text-[#0F5C58]">{inv.invoice_number}</p>
                                        <h2 className="text-base font-bold text-[#162220]">{inv.patient_name}</h2>
                                        <p className="tabular-nums text-[13px] text-[#465753]">
                                            {inv.patient_number} | Total: {formatRupiah(inv.total_amount)} | Sisa: {formatRupiah(inv.balance_due)}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <StatusTag tone={invoiceTone(inv.status)}>{INVOICE_LABELS[inv.status] ?? inv.status}</StatusTag>
                                        <Button asChild size="sm">
                                            <Link href={route('billing.invoices.show', inv.id)}>Detail</Link>
                                        </Button>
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
