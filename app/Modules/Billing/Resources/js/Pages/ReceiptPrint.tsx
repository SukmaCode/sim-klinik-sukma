import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Head, Link, router } from '@inertiajs/react';

interface ReceiptPrintProps {
    clinic: { name: string; address: string | null; phone: string | null };
    receipt: {
        id: string;
        receipt_number: string;
        generated_at: string | null;
        reprint_count: number;
        is_reprint: boolean;
    };
    payment: {
        payment_number: string;
        method_name: string;
        amount: number;
        paid_at: string | null;
        cashier_name: string;
    };
    invoice: {
        id: string;
        invoice_number: string;
        subtotal: number;
        discount_amount: number;
        total_amount: number;
        amount_paid: number;
        balance_due: number;
        status: string;
        items: Array<{
            description: string;
            quantity: number;
            unit_name: string | null;
            unit_price: number;
            line_total: number;
        }>;
    };
    patient: { patient_number: string; full_name: string };
    printLogs: Array<{
        id: string;
        print_type: string;
        printer_name: string;
        printed_at: string | null;
    }>;
}

function formatRupiah(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value);
}

export default function ReceiptPrint({ clinic, receipt, payment, invoice, patient, printLogs }: ReceiptPrintProps) {
    return (
        <div className="min-h-dvh bg-[#F8F9F7] px-4 py-6 text-[#162220] print:bg-white print:p-0">
            <Head title={`Struk ${receipt.receipt_number}`} />

            <div className="mx-auto max-w-[440px] space-y-4">
                <div className="flex flex-wrap gap-2 print:hidden">
                    <Button asChild variant="outline">
                        <Link href={route('billing.invoices.show', invoice.id)}>Kembali ke Invoice</Link>
                    </Button>
                    <Button type="button" onClick={() => window.print()}>
                        Cetak Struk
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => router.post(route('billing.receipts.reprint', receipt.id), {}, { preserveScroll: true })}
                    >
                        Cetak Ulang Struk (Tanpa Transaksi Baru)
                    </Button>
                </div>

                <article className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-6 print:rounded-none print:border-0 print:p-2">
                    <header className="space-y-1 border-b border-[#D5DFDC] pb-4 text-center">
                        <p className="text-lg font-bold text-[#162220]">{clinic.name}</p>
                        {clinic.address && <p className="text-[13px] text-[#465753]">{clinic.address}</p>}
                        {clinic.phone && <p className="tabular-nums text-[13px] text-[#465753]">{clinic.phone}</p>}
                        {receipt.is_reprint && (
                            <div className="pt-2">
                                <StatusTag tone="warning">Salinan Cetak Ulang ({receipt.reprint_count})</StatusTag>
                            </div>
                        )}
                    </header>

                    <dl className="space-y-1 text-[13px]">
                        <div className="flex justify-between gap-2">
                            <dt className="text-[#465753]">No. Struk</dt>
                            <dd className="tabular-nums font-semibold">{receipt.receipt_number}</dd>
                        </div>
                        <div className="flex justify-between gap-2">
                            <dt className="text-[#465753]">No. Pembayaran</dt>
                            <dd className="tabular-nums font-medium">{payment.payment_number}</dd>
                        </div>
                        <div className="flex justify-between gap-2">
                            <dt className="text-[#465753]">No. Invoice</dt>
                            <dd className="tabular-nums font-medium">{invoice.invoice_number}</dd>
                        </div>
                        <div className="flex justify-between gap-2">
                            <dt className="text-[#465753]">Pasien</dt>
                            <dd className="font-medium">
                                {patient.full_name} ({patient.patient_number})
                            </dd>
                        </div>
                        <div className="flex justify-between gap-2">
                            <dt className="text-[#465753]">Kasir</dt>
                            <dd className="font-medium">{payment.cashier_name}</dd>
                        </div>
                        <div className="flex justify-between gap-2">
                            <dt className="text-[#465753]">Waktu Bayar</dt>
                            <dd className="tabular-nums font-medium">
                                {payment.paid_at ? new Date(payment.paid_at).toLocaleString('id-ID') : '-'}
                            </dd>
                        </div>
                    </dl>

                    <div className="space-y-1.5 border-y border-[#D5DFDC] py-3 text-[13px]">
                        {invoice.items.map((item, idx) => (
                            <div key={idx} className="flex justify-between gap-2">
                                <div>
                                    <p className="font-medium text-[#162220]">{item.description}</p>
                                    <p className="tabular-nums text-[12px] text-[#465753]">
                                        {item.quantity} {item.unit_name ?? 'unit'} x {formatRupiah(item.unit_price)}
                                    </p>
                                </div>
                                <p className="tabular-nums font-semibold">{formatRupiah(item.line_total)}</p>
                            </div>
                        ))}
                    </div>

                    <dl className="space-y-1 text-[14px]">
                        <div className="flex justify-between">
                            <dt className="text-[#465753]">Total Invoice</dt>
                            <dd className="tabular-nums font-semibold">{formatRupiah(invoice.total_amount)}</dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="font-bold text-[#162220]">Pembayaran ({payment.method_name})</dt>
                            <dd className="tabular-nums font-bold text-[#0F5C58]">{formatRupiah(payment.amount)}</dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-[#465753]">Sisa Tagihan</dt>
                            <dd className="tabular-nums font-medium">{formatRupiah(invoice.balance_due)}</dd>
                        </div>
                    </dl>

                    <p className="border-t border-[#D5DFDC] pt-3 text-center text-[12px] text-[#465753]">
                        Terima kasih atas kunjungan Anda. Simpan struk ini sebagai bukti pembayaran sah.
                    </p>
                </article>

                <section className="space-y-2 rounded-[12px] border border-[#D5DFDC] bg-white p-4 text-[13px] print:hidden">
                    <h2 className="font-bold text-[#162220]">Log Cetak Struk ({printLogs.length})</h2>
                    <ul className="space-y-1 text-[#465753]">
                        {printLogs.map((log) => (
                            <li key={log.id} className="tabular-nums">
                                {log.print_type === 'original' ? 'Asli' : 'Cetak Ulang'} | {log.printer_name} |{' '}
                                {log.printed_at ? new Date(log.printed_at).toLocaleString('id-ID') : '-'}
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </div>
    );
}
