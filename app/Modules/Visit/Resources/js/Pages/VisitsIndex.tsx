import { AlertBanner } from '@/components/clinic/AlertBanner';
import { DataState } from '@/components/clinic/DataState';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Loader2, Search, X } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface QueueTypeOption {
    id: string;
    code: string;
    name: string;
    service_area: string;
}

interface QueueRow {
    id: string;
    visit_id: string;
    visit_number: string;
    display_number: string;
    priority_level: number;
    queue_status: string;
    visit_status: string;
    billing_status: string;
    queue_type_id: string;
    queue_type_name: string;
    patient_id: string | null;
    patient_name: string;
    patient_number: string;
    practitioner_name: string;
    payment_guarantee: string;
}

interface PatientMatch {
    id: string;
    patient_number: string;
    full_name: string;
    date_of_birth: string | null;
    has_nik: boolean;
    allergy_count: number;
}

interface ServiceOption {
    id: string;
    service_code: string;
    name: string;
    default_price: number;
}

interface DoctorOption {
    id: string;
    name: string;
    specialty: string | null;
}

interface VisitsIndexProps {
    date: string;
    queueTypeFilter: string;
    patientSearch: string;
    queueTypes: QueueTypeOption[];
    queueRows: QueueRow[];
    activeCall: QueueRow | null;
    patientMatches: PatientMatch[];
    services: ServiceOption[];
    doctors: DoctorOption[];
    canCreate: boolean;
    canCall: boolean;
}

function visitStatusMeta(status: string): { label: string; tone: StatusTone } {
    switch (status) {
        case 'waiting':
        case 'registered':
            return { label: 'Menunggu', tone: 'neutral' };
        case 'in_service':
            return { label: 'Dilayani', tone: 'teal' };
        case 'follow_up_required':
            return { label: 'Tindak Lanjut', tone: 'warning' };
        case 'ready_to_close':
            return { label: 'Siap Ditutup', tone: 'teal' };
        case 'completed':
            return { label: 'Selesai', tone: 'success' };
        case 'cancelled':
            return { label: 'Dibatalkan', tone: 'danger' };
        default:
            return { label: status, tone: 'neutral' };
    }
}

function queueStatusMeta(status: string): { label: string; tone: StatusTone } {
    switch (status) {
        case 'called':
            return { label: 'Dipanggil', tone: 'teal' };
        case 'serving':
            return { label: 'Dilayani', tone: 'teal' };
        case 'skipped':
            return { label: 'Dilewati', tone: 'warning' };
        case 'completed':
            return { label: 'Selesai', tone: 'success' };
        case 'cancelled':
            return { label: 'Dibatalkan', tone: 'danger' };
        default:
            return { label: 'Menunggu', tone: 'neutral' };
    }
}

function billingStatusMeta(status: string): { label: string; tone: StatusTone } {
    switch (status) {
        case 'paid':
            return { label: 'Lunas', tone: 'success' };
        case 'partially_paid':
            return { label: 'Sebagian', tone: 'warning' };
        case 'open':
            return { label: 'Terbuka', tone: 'warning' };
        case 'draft':
            return { label: 'Draft', tone: 'neutral' };
        case 'void':
        case 'cancelled':
            return { label: 'Void', tone: 'danger' };
        default:
            return { label: 'Belum Ditagih', tone: 'neutral' };
    }
}

export default function VisitsIndex({
    date,
    queueTypeFilter,
    patientSearch,
    queueTypes,
    queueRows,
    activeCall,
    patientMatches,
    services,
    doctors,
    canCreate,
    canCall,
}: VisitsIndexProps) {
    const { systemStatus } = usePage<SharedData>().props;
    const [searchText, setSearchText] = useState(patientSearch);
    const [selectedDate, setSelectedDate] = useState(date);
    const [modalOpen, setModalOpen] = useState(false);
    const [isLoading, setIsLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [actingId, setActingId] = useState<string | null>(null);

    const visitForm = useForm({
        patient_id: '',
        queue_type_id: queueTypes[0]?.id ?? '',
        service_id: services[0]?.id ?? '',
        primary_practitioner_id: '',
        registration_type: 'walk_in',
        payment_guarantee: 'Umum',
        priority_level: '0',
        chief_complaint: '',
    });

    useEffect(() => {
        if (!modalOpen) return;

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setModalOpen(false);
        };

        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [modalOpen]);

    const reloadList = (nextDate: string, nextQueueType: string, nextPatientSearch: string) => {
        setIsLoading(true);
        setLoadError(null);

        router.get(
            route('visits.index'),
            {
                date: nextDate,
                queue_type_id: nextQueueType !== 'all' ? nextQueueType : undefined,
                patient_search: nextPatientSearch.trim() || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onError: () => setLoadError('Gagal memuat antrean dari server lokal. Periksa jaringan LAN.'),
                onFinish: () => setIsLoading(false),
            },
        );
    };

    const handlePatientSearch: FormEventHandler = (event) => {
        event.preventDefault();
        reloadList(selectedDate, queueTypeFilter, searchText);
    };

    const openRegisterForPatient = (patientId: string) => {
        visitForm.clearErrors();
        visitForm.setData('patient_id', patientId);
        setModalOpen(true);
    };

    const submitVisit: FormEventHandler = (event) => {
        event.preventDefault();
        visitForm.post(route('visits.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setModalOpen(false);
                visitForm.reset('chief_complaint', 'priority_level');
            },
        });
    };

    const runQueueAction = (entryId: string, action: string) => {
        setActingId(entryId);
        router.post(
            route('queues.action', entryId),
            { action },
            {
                preserveScroll: true,
                onFinish: () => setActingId(null),
            },
        );
    };

    return (
        <ClinicShell
            title="Pendaftaran & Antrean"
            subtitle="Pendaftaran kunjungan rawat jalan dengan pemisahan tegas antara Status Kunjungan dan Status Tagihan."
            actions={
                <div className="flex items-center justify-center gap-2">
                    <Button asChild variant="outline">
                        <Link href={route('visits.display')}>Layar Antrean</Link>
                    </Button>
                    {canCreate && (
                        <Button type="button" onClick={() => setModalOpen(true)}>
                            Daftarkan Kunjungan Baru
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Pendaftaran & Antrean" />

            {/* Top focus zone: Quick patient search with anti-duplicate note */}
            <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:p-5">
                <form onSubmit={handlePatientSearch} className="space-y-3">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div className="min-w-0 flex-1 space-y-1.5">
                            <Label className="text-sm" htmlFor="quick-patient-search">
                                Pencarian Pasien Terdaftar
                            </Label>
                            <div className="relative">
                                <Search
                                    className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 stroke-[2] text-[#465753]"
                                    aria-hidden="true"
                                />
                                <Input
                                    id="quick-patient-search"
                                    type="search"
                                    value={searchText}
                                    onChange={(event) => setSearchText(event.target.value)}
                                    placeholder="Cari pasien berdasarkan No. RM, NIK 16 digit, atau nama lengkap"
                                    className="pl-10"
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5 sm:w-44">
                            <Label htmlFor="queue-date">Tanggal Antrean</Label>
                            <Input
                                id="queue-date"
                                type="date"
                                value={selectedDate}
                                onChange={(event) => {
                                    setSelectedDate(event.target.value);
                                    reloadList(event.target.value, queueTypeFilter, searchText);
                                }}
                                className="tabular-nums"
                            />
                        </div>

                        <Button type="submit" size="sm" disabled={isLoading}>
                            Cari Pasien
                        </Button>
                    </div>

                    <AlertBanner tone="info">
                        Periksa data pasien lama terlebih dahulu sebelum membuat profil baru untuk mencegah duplikasi rekam medis.
                    </AlertBanner>
                </form>

                {patientSearch !== '' && (
                    <div className="space-y-2 border-t border-[#D5DFDC] pt-3">
                        <p className="text-[14px] font-semibold text-[#162220]">Hasil Pencarian Pasien ({patientMatches.length})</p>
                        {patientMatches.length === 0 ? (
                            <div className="flex flex-col gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-4 sm:flex-row sm:items-center sm:justify-between">
                                <p className="text-[14px] text-[#465753]">Tidak ditemukan pasien cocok untuk "{patientSearch}".</p>
                                <Button asChild variant="outline" size="sm">
                                    <Link href={route('patients.index')}>Buka Data Pasien</Link>
                                </Button>
                            </div>
                        ) : (
                            <div className="grid gap-2 sm:grid-cols-2">
                                {patientMatches.map((patient) => (
                                    <div
                                        key={patient.id}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-3.5 py-2.5"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-[#162220]">{patient.full_name}</p>
                                            <p className="text-[13px] text-[#465753] tabular-nums">
                                                {patient.patient_number} {!patient.has_nik ? '| NIK Belum Ada' : ''}
                                            </p>
                                        </div>
                                        {canCreate && (
                                            <Button type="button" size="sm" variant="secondary" onClick={() => openRegisterForPatient(patient.id)}>
                                                Daftarkan
                                            </Button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}
            </section>

            {/* Bottom workspace: Desktop 70/30, Tablet active call stacked above table, Mobile 1-col cards */}
            <div className="grid gap-6 lg:grid-cols-[70fr_30fr]">
                {/* Left: Queue list */}
                <section className="min-w-0 space-y-4">
                    <div className="flex flex-wrap items-center gap-2" role="tablist" aria-label="Filter layanan antrean">
                        <Button
                            type="button"
                            // size="sm"
                            variant={queueTypeFilter === 'all' ? 'default' : 'outline'}
                            onClick={() => reloadList(selectedDate, 'all', searchText)}
                            className="min-h-9"
                        >
                            Semua Layanan
                        </Button>
                        {queueTypes.map((type) => (
                            <Button
                                key={type.id}
                                type="button"
                                size="sm"
                                variant={queueTypeFilter === type.id ? 'default' : 'outline'}
                                onClick={() => reloadList(selectedDate, type.id, searchText)}
                                className="min-h-9 text-xs"
                            >
                                {type.name}
                            </Button>
                        ))}
                    </div>

                    {loadError && (
                        <DataState
                            variant="error"
                            title="Gagal Memuat Antrean"
                            description={loadError}
                            actionLabel="Muat Ulang Antrean"
                            onAction={() => reloadList(selectedDate, queueTypeFilter, searchText)}
                        />
                    )}

                    {isLoading && (
                        <DataState
                            variant="loading"
                            title="Memuat data antrean..."
                            description="Mengambil daftar kunjungan dan nomor antrean harian dari server lokal."
                        />
                    )}

                    {!isLoading && !loadError && queueRows.length === 0 && (
                        <DataState
                            variant="empty"
                            title="Belum ada antrean pada tanggal ini"
                            description="Belum ada kunjungan rawat jalan yang terdaftar untuk layanan dan tanggal terpilih."
                            actionLabel={canCreate ? 'Daftarkan Kunjungan Baru' : undefined}
                            onAction={canCreate ? () => setModalOpen(true) : undefined}
                        />
                    )}

                    {!isLoading && !loadError && queueRows.length > 0 && (
                        <>
                            <div className="hidden overflow-x-auto rounded-sm border border-[#D5DFDC] bg-white sm:block">
                                <table className="w-full border-collapse text-left text-[15px]">
                                    <thead>
                                        <tr className="relative border-b border-[#D5DFDC] bg-[#F8F9F7] text-xs font-semibold text-[#465753]">
                                            <th className="sticky left-0 z-10 min-w-[200px] bg-[#F8F9F7] px-4 py-3">Aksi</th>
                                            <th className="min-w-[120px] px-4 py-3">No. Antrean</th>
                                            <th className="min-w-[200px] px-4 py-3">Pasien &amp; No. RM</th>
                                            <th className="min-w-[200px] px-4 py-3">Layanan &amp; Dokter</th>
                                            <th className="min-w-[200px] px-4 py-3">Status Kunjungan</th>
                                            <th className="min-w-[200px] px-4 py-3">Status Tagihan</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-[#D5DFDC]">
                                        {queueRows.map((row) => {
                                            const vMeta = visitStatusMeta(row.visit_status);
                                            const qMeta = queueStatusMeta(row.queue_status);
                                            const bMeta = billingStatusMeta(row.billing_status);
                                            const isActiveRow = activeCall?.id === row.id;

                                            return (
                                                <tr
                                                    key={row.id}
                                                    className={`group relative text-xs ${isActiveRow ? 'bg-[#E7F1EF]/70' : 'hover:bg-[#F8F9F7]'}`}
                                                >
                                                    <td
                                                        className={`sticky left-0 z-10 px-4 py-3 align-top transition-colors ${
                                                            isActiveRow ? 'bg-[#E7F1EF]' : 'bg-white group-hover:bg-[#F8F9F7]'
                                                        }`}
                                                    >
                                                        <div className="flex justify-start gap-2">
                                                            <Button asChild variant="outline" size="default" className="px-3 py-0">
                                                                <Link href={route('visits.show', row.visit_id)}>Detail</Link>
                                                            </Button>
                                                            {canCall && (row.queue_status === 'waiting' || row.queue_status === 'skipped') && (
                                                                <Button
                                                                    type="button"
                                                                    size="default"
                                                                    disabled={actingId === row.id}
                                                                    onClick={() => runQueueAction(row.id, 'call')}
                                                                >
                                                                    Panggil
                                                                </Button>
                                                            )}
                                                            {canCall && row.queue_status === 'completed' && (
                                                                <StatusTag tone="warning" className="cursor-not-allowed px-4 py-2.5">
                                                                    Selesai
                                                                </StatusTag>
                                                            )}
                                                            {canCall && row.queue_status === 'in_service' && (
                                                                <StatusTag tone="warning" className="cursor-not-allowed px-4 py-2.5">
                                                                    Sedang Di Layani
                                                                </StatusTag>
                                                            )}
                                                            {canCall && row.queue_status === 'cancelled' && (
                                                                <StatusTag tone="warning" className="cursor-not-allowed px-4 py-2.5">
                                                                    Dibatalkan
                                                                </StatusTag>
                                                            )}
                                                            {canCall && row.queue_status === 'ready_to_close' && (
                                                                <StatusTag tone="warning" className="cursor-not-allowed px-4 py-2.5">
                                                                    Siap Ditutup
                                                                </StatusTag>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 align-top">
                                                        <p className="font-bold text-[#162220] tabular-nums">{row.display_number}</p>
                                                        {row.priority_level > 0 && <StatusTag tone="warning">Prioritas</StatusTag>}
                                                    </td>
                                                    <td className="px-4 py-3 align-top">
                                                        <p className="font-semibold text-[#162220]">{row.patient_name}</p>
                                                        <p className="text-[13px] text-[#465753] tabular-nums">{row.patient_number}</p>
                                                    </td>
                                                    <td className="px-4 py-3 align-top">
                                                        <p className="font-medium text-[#162220]">{row.queue_type_name}</p>
                                                        <p className="text-[13px] text-[#465753]">{row.practitioner_name}</p>
                                                    </td>
                                                    <td className="px-4 py-3 align-top">
                                                        <div className="flex flex-col items-start gap-1">
                                                            <StatusTag tone={qMeta.tone}>{qMeta.label}</StatusTag>
                                                            <span className="text-[12px] text-[#465753]">Kunjungan: {vMeta.label}</span>
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 align-top">
                                                        <StatusTag tone={bMeta.tone}>{bMeta.label}</StatusTag>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            <div className="space-y-3 sm:hidden">
                                {queueRows.map((row) => {
                                    const qMeta = queueStatusMeta(row.queue_status);
                                    const bMeta = billingStatusMeta(row.billing_status);

                                    return (
                                        <article key={row.id} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <p className="text-xl font-bold text-[#0F5C58] tabular-nums">{row.display_number}</p>
                                                    <h3 className="text-base font-bold text-[#162220]">{row.patient_name}</h3>
                                                    <p className="text-[13px] text-[#465753] tabular-nums">
                                                        {row.patient_number} | {row.queue_type_name}
                                                    </p>
                                                </div>
                                                {row.priority_level > 0 && <StatusTag tone="warning">Prioritas</StatusTag>}
                                            </div>

                                            <div className="flex flex-wrap gap-2">
                                                <StatusTag tone={qMeta.tone}>Kunjungan: {qMeta.label}</StatusTag>
                                                <StatusTag tone={bMeta.tone}>Tagihan: {bMeta.label}</StatusTag>
                                            </div>

                                            <div className="flex flex-wrap gap-2">
                                                {canCall && (row.queue_status === 'waiting' || row.queue_status === 'skipped') && (
                                                    <Button
                                                        type="button"
                                                        className="flex-1"
                                                        disabled={actingId === row.id}
                                                        onClick={() => runQueueAction(row.id, 'call')}
                                                    >
                                                        Panggil
                                                    </Button>
                                                )}
                                                <Button asChild variant="outline" className="flex-1">
                                                    <Link href={route('visits.show', row.visit_id)}>Detail</Link>
                                                </Button>
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>
                        </>
                    )}
                </section>

                {/* Right: Active call panel (Desktop 30%, Tablet/Mobile above table) */}
                <aside className="order-first space-y-4 lg:order-last">
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="text-sm font-bold text-[#162220]">Panel Panggilan Aktif</h2>
                            {activeCall && <StatusTag tone="teal">{queueStatusMeta(activeCall.queue_status).label}</StatusTag>}
                        </div>

                        {activeCall ? (
                            <>
                                <div className="rounded-[10px] border border-[#B6D3CE] bg-[#E7F1EF] p-4">
                                    <p className="text-xs font-medium text-[#465753]">Nomor Antrean Saat Ini</p>
                                    <p className="mt-1 text-2xl font-bold text-[#0F5C58] tabular-nums">{activeCall.display_number}</p>
                                    <p className="mt-1 text-sm font-semibold text-[#162220]">{activeCall.patient_name}</p>
                                    <p className="text-xs text-[#465753] tabular-nums">
                                        {activeCall.patient_number} | {activeCall.queue_type_name}
                                    </p>
                                </div>

                                {canCall && (
                                    <div className="space-y-2">
                                        {activeCall.queue_status === 'called' && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                className="w-full"
                                                disabled={actingId === activeCall.id}
                                                onClick={() => runQueueAction(activeCall.id, 'start')}
                                            >
                                                Mulai Layanan
                                            </Button>
                                        )}

                                        {activeCall.queue_status === 'serving' && (
                                            <Button
                                                type="button"
                                                size="lg"
                                                className="w-full"
                                                disabled={actingId === activeCall.id}
                                                onClick={() => runQueueAction(activeCall.id, 'complete')}
                                            >
                                                Selesaikan Antrean Poli
                                            </Button>
                                        )}

                                        <div className="grid grid-cols-2 gap-2">
                                            {activeCall.queue_status === 'called' && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    disabled={actingId === activeCall.id}
                                                    onClick={() => runQueueAction(activeCall.id, 'recall')}
                                                >
                                                    Panggil Ulang
                                                </Button>
                                            )}
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={actingId === activeCall.id}
                                                onClick={() => runQueueAction(activeCall.id, 'skip')}
                                            >
                                                Lewati
                                            </Button>
                                        </div>
                                    </div>
                                )}
                            </>
                        ) : (
                            <p className="text-[15px] text-[#465753]">
                                Belum ada pasien yang sedang dipanggil atau dilayani. Tekan tombol Panggil pada baris antrean.
                            </p>
                        )}
                    </section>

                    <AlertBanner tone="warning" title="Mode Pembayaran Lokal">
                        Server lokal: <strong>{systemStatus.localServer.label}</strong>. Pendaftaran rawat jalan tetap berjalan di LAN klinik.
                        Pembayaran QRIS Cloud aktif pada Tahap 3; MVP saat ini menggunakan Tunai dan Transfer Bank.
                    </AlertBanner>
                </aside>
            </div>

            {/* Registration modal */}
            {modalOpen && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="visit-modal-title"
                >
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setModalOpen(false)} />
                    <form
                        onSubmit={submitVisit}
                        className="relative z-10 max-h-[90dvh] w-full max-w-[520px] space-y-4 overflow-y-auto rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg"
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <h2 id="visit-modal-title" className="text-lg font-bold text-[#162220]">
                                    Daftarkan Kunjungan Rawat Jalan
                                </h2>
                                <p className="text-[14px] text-[#465753]">Nomor antrean harian diterbitkan otomatis sesuai poli tujuan.</p>
                            </div>
                            <Button type="button" variant="outline" size="sm" onClick={() => setModalOpen(false)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="vs-patient">ID Pasien (Dari Pencarian Pasien)</Label>
                            <Input
                                id="vs-patient"
                                value={visitForm.data.patient_id}
                                onChange={(event) => visitForm.setData('patient_id', event.target.value)}
                                placeholder="Pilih lewat tombol Daftarkan pada hasil pencarian"
                                className="tabular-nums"
                                required
                            />
                            {visitForm.errors.patient_id && <p className="text-[14px] font-medium text-[#912018]">{visitForm.errors.patient_id}</p>}
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="vs-queue-type">Poli / Jenis Antrean</Label>
                                <select
                                    id="vs-queue-type"
                                    value={visitForm.data.queue_type_id}
                                    onChange={(event) => visitForm.setData('queue_type_id', event.target.value)}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    required
                                >
                                    {queueTypes.map((type) => (
                                        <option key={type.id} value={type.id}>
                                            {type.name} ({type.code})
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="vs-guarantee">Penjamin / Pembayaran</Label>
                                <select
                                    id="vs-guarantee"
                                    value={visitForm.data.payment_guarantee}
                                    onChange={(event) => visitForm.setData('payment_guarantee', event.target.value)}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                >
                                    <option value="Umum">Umum</option>
                                    <option value="BPJS">BPJS (FKTP)</option>
                                    <option value="Asuransi">Asuransi Lain</option>
                                </select>
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="vs-service">Layanan Awal</Label>
                                <select
                                    id="vs-service"
                                    value={visitForm.data.service_id}
                                    onChange={(event) => visitForm.setData('service_id', event.target.value)}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                >
                                    <option value="">Pilih nanti di poli</option>
                                    {services.map((srv) => (
                                        <option key={srv.id} value={srv.id}>
                                            {srv.name}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="vs-doctor">Dokter Tujuan (Opsional)</Label>
                                <select
                                    id="vs-doctor"
                                    value={visitForm.data.primary_practitioner_id}
                                    onChange={(event) => visitForm.setData('primary_practitioner_id', event.target.value)}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                >
                                    <option value="">Belum dipilih</option>
                                    {doctors.map((doc) => (
                                        <option key={doc.id} value={doc.id}>
                                            {doc.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="vs-priority">Prioritas Antrean</Label>
                            <select
                                id="vs-priority"
                                value={visitForm.data.priority_level}
                                onChange={(event) => visitForm.setData('priority_level', event.target.value)}
                                className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                            >
                                <option value="0">Reguler</option>
                                <option value="1">Prioritas (Lansia / Ibu Hamil / Anak)</option>
                                <option value="2">Darurat</option>
                            </select>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="vs-complaint">Keluhan Awal (Opsional)</Label>
                            <Input
                                id="vs-complaint"
                                value={visitForm.data.chief_complaint}
                                onChange={(event) => visitForm.setData('chief_complaint', event.target.value)}
                                placeholder="Ringkasan keluhan saat pendaftaran"
                            />
                        </div>

                        <div className="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                            <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" size="lg" disabled={visitForm.processing}>
                                {visitForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>Terbitkan Nomor Antrean</span>
                            </Button>
                        </div>
                    </form>
                </div>
            )}
        </ClinicShell>
    );
}
