import { AlertBanner } from '@/components/clinic/AlertBanner';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface VisitDetailProps {
    visit: {
        id: string;
        visit_number: string;
        status: string;
        billing_status: string;
        visit_type: string;
        registration_type: string;
        payment_guarantee: string | null;
        chief_complaint: string | null;
        registered_at: string | null;
        started_at: string | null;
        completed_at: string | null;
        cancelled_at: string | null;
    };
    patient: {
        id: string;
        patient_number: string;
        full_name: string;
        has_nik: boolean;
        masked_nik: string | null;
        active_allergies: Array<{ id: string; allergen: string; severity: string | null; reaction: string | null }>;
    } | null;
    queueEntry: {
        id: string;
        display_number: string;
        status: string;
        priority_level: number;
        queue_type_name: string;
    } | null;
    services: Array<{
        id: string;
        service_name: string;
        quantity: number;
        unit_price: number;
        line_total: number;
        status: string;
    }>;
    callLogs: Array<{
        id: string;
        call_type: string;
        previous_status: string | null;
        new_status: string | null;
        notes: string | null;
        created_at: string | null;
    }>;
    canManage: boolean;
    canOpenRme?: boolean;
    canOpenBilling?: boolean;
}

function statusTone(status: string): StatusTone {
    if (status === 'completed' || status === 'paid') return 'success';
    if (status === 'cancelled' || status === 'void') return 'danger';
    if (status === 'in_service' || status === 'ready_to_close') return 'teal';
    if (status === 'partially_paid' || status === 'open' || status === 'follow_up_required') return 'warning';
    return 'neutral';
}

function formatRupiah(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value);
}

export default function VisitDetail({
    visit,
    patient,
    queueEntry,
    services,
    callLogs,
    canManage,
    canOpenRme = false,
    canOpenBilling = false,
}: VisitDetailProps) {
    const cancelForm = useForm({ reason: '' });

    const submitCancel: FormEventHandler = (event) => {
        event.preventDefault();
        cancelForm.post(route('visits.cancel', visit.id), { preserveScroll: true });
    };

    const canCancel = canManage && !['completed', 'cancelled'].includes(visit.status);

    return (
        <ClinicShell
            title={`Kunjungan ${visit.visit_number}`}
            subtitle={patient ? `${patient.full_name} (${patient.patient_number})` : 'Detail kunjungan rawat jalan'}
            actions={
                <div className="flex flex-wrap gap-2">
                    {canOpenRme && (
                        <Button asChild>
                            <Link href={route('rme.visits.show', visit.id)}>Buka RME</Link>
                        </Button>
                    )}
                    {canOpenBilling && (
                        <Button asChild variant="secondary">
                            <Link href={route('billing.index')}>Buka Kasir &amp; Tagihan</Link>
                        </Button>
                    )}
                    <Button asChild variant="outline">
                        <Link href={route('visits.index')}>Kembali ke Antrean</Link>
                    </Button>
                </div>
            }
        >
            <Head title={`Kunjungan ${visit.visit_number}`} />

            {patient && patient.active_allergies.length > 0 && (
                <AlertBanner tone="warning" title="Peringatan Alergi Aktif Pasien">
                    {patient.active_allergies.map((a) => a.allergen).join(', ')}
                </AlertBanner>
            )}

            <div className="grid gap-6 lg:grid-cols-[60fr_40fr]">
                <div className="space-y-6">
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <div className="flex flex-wrap items-center gap-2">
                            <StatusTag tone={statusTone(visit.status)}>Status Kunjungan: {visit.status}</StatusTag>
                            <StatusTag tone={statusTone(visit.billing_status)}>Status Tagihan: {visit.billing_status}</StatusTag>
                            {queueEntry && <StatusTag tone="teal">Antrean: {queueEntry.display_number}</StatusTag>}
                        </div>

                        <dl className="grid gap-3 text-[15px] sm:grid-cols-2">
                            <div>
                                <dt className="text-[13px] text-[#465753]">Penjamin</dt>
                                <dd className="font-semibold text-[#162220]">{visit.payment_guarantee ?? 'Umum'}</dd>
                            </div>
                            <div>
                                <dt className="text-[13px] text-[#465753]">Jenis Pendaftaran</dt>
                                <dd className="font-semibold text-[#162220]">{visit.registration_type === 'walk_in' ? 'Walk-in' : 'Appointment'}</dd>
                            </div>
                            <div>
                                <dt className="text-[13px] text-[#465753]">Waktu Daftar</dt>
                                <dd className="tabular-nums font-medium text-[#162220]">
                                    {visit.registered_at ? new Date(visit.registered_at).toLocaleString('id-ID') : '-'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-[13px] text-[#465753]">Poli / Area</dt>
                                <dd className="font-medium text-[#162220]">{queueEntry?.queue_type_name ?? '-'}</dd>
                            </div>
                        </dl>

                        {visit.chief_complaint && (
                            <div className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3.5 text-[15px]">
                                <p className="text-[13px] font-semibold text-[#465753]">Keluhan Awal</p>
                                <p className="mt-0.5 text-[#162220]">{visit.chief_complaint}</p>
                            </div>
                        )}
                    </section>

                    <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Layanan Kunjungan</h2>
                        {services.length === 0 ? (
                            <p className="text-[15px] text-[#465753]">Belum ada layanan yang tercatat pada kunjungan ini.</p>
                        ) : (
                            <div className="space-y-2.5">
                                {services.map((srv) => (
                                    <div
                                        key={srv.id}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-3 text-[15px]"
                                    >
                                        <div>
                                            <p className="font-semibold text-[#162220]">{srv.service_name}</p>
                                            <p className="tabular-nums text-[13px] text-[#465753]">
                                                {srv.quantity} x {formatRupiah(srv.unit_price)}
                                            </p>
                                        </div>
                                        <p className="tabular-nums font-bold text-[#162220]">{formatRupiah(srv.line_total)}</p>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>

                <aside className="space-y-6">
                    <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Riwayat Panggilan Antrean</h2>
                        {callLogs.length === 0 ? (
                            <p className="text-[15px] text-[#465753]">Belum ada aktivitas pemanggilan antrean.</p>
                        ) : (
                            <ul className="space-y-2.5 text-[14px]">
                                {callLogs.map((log) => (
                                    <li key={log.id} className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-3.5 py-2.5">
                                        <p className="font-semibold text-[#162220]">
                                            {log.call_type} ({log.previous_status ?? '-'} ke {log.new_status ?? '-'})
                                        </p>
                                        {log.notes && <p className="text-[#465753]">{log.notes}</p>}
                                        <p className="tabular-nums text-[12px] text-[#465753]">
                                            {log.created_at ? new Date(log.created_at).toLocaleString('id-ID') : '-'}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    {canCancel && (
                        <form onSubmit={submitCancel} className="space-y-3 rounded-[12px] border border-[#F3C2BE] bg-[#FEF3F2] p-5">
                            <h2 className="text-base font-bold text-[#912018]">Batalkan Kunjungan</h2>
                            <div className="space-y-1.5">
                                <Label htmlFor="cancel-reason">Alasan Pembatalan</Label>
                                <Input
                                    id="cancel-reason"
                                    value={cancelForm.data.reason}
                                    onChange={(event) => cancelForm.setData('reason', event.target.value)}
                                    placeholder="Contoh: Pasien membatalkan kunjungan"
                                    required
                                />
                                {cancelForm.errors.reason && <p className="text-[14px] font-medium text-[#912018]">{cancelForm.errors.reason}</p>}
                            </div>
                            <Button type="submit" variant="destructive" className="w-full" disabled={cancelForm.processing}>
                                Konfirmasi Batalkan Kunjungan
                            </Button>
                        </form>
                    )}
                </aside>
            </div>
        </ClinicShell>
    );
}
