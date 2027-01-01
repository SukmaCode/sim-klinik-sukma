import { DataState } from '@/components/clinic/DataState';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface WorklistItem {
    visit_id: string;
    visit_number: string;
    visit_status: string;
    chief_complaint: string | null;
    registered_at: string;
    patient_id: string;
    patient_number: string;
    patient_name: string;
    display_number: string | null;
    queue_status: string | null;
    doctor_name: string;
    allergy_count: number;
    total_records: number;
    has_signed_doctor_note: boolean;
}

interface RmeWorklistProps {
    date: string;
    search: string;
    worklist: WorklistItem[];
}

function visitStatusTone(status: string): StatusTone {
    if (status === 'completed') return 'success';
    if (status === 'in_service' || status === 'ready_to_close') return 'teal';
    if (status === 'follow_up_required') return 'warning';
    return 'neutral';
}

function visitStatusLabel(status: string): string {
    switch (status) {
        case 'registered':
            return 'Terdaftar';
        case 'waiting':
            return 'Menunggu';
        case 'in_service':
            return 'Sedang Diperiksa';
        case 'follow_up_required':
            return 'Menunggu Obat';
        case 'ready_to_close':
            return 'Siap Tutup';
        case 'completed':
            return 'Selesai';
        default:
            return status;
    }
}

export default function RmeWorklist({ date, search, worklist }: RmeWorklistProps) {
    const [filterDate, setFilterDate] = useState(date);
    const [searchTerm, setSearchTerm] = useState(search);
    const [loading, setLoading] = useState(false);

    const applyFilter: FormEventHandler = (event) => {
        event.preventDefault();
        setLoading(true);
        router.get(
            route('rme.index'),
            { date: filterDate, search: searchTerm || undefined },
            {
                preserveState: true,
                onFinish: () => setLoading(false),
            },
        );
    };

    return (
        <ClinicShell
            title="Rawat Jalan & RME"
            subtitle="Daftar kerja pemeriksaan dokter dan assessment awal perawat."
            actions={
                <Button asChild variant="outline">
                    <Link href={route('visits.index')}>Lihat Antrean</Link>
                </Button>
            }
        >
            <Head title="Rawat Jalan & RME" />

            <form
                onSubmit={applyFilter}
                className="grid gap-4 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:grid-cols-[200px_1fr_auto] sm:items-end sm:p-5"
            >
                <div className="space-y-1.5">
                    <Label htmlFor="rme-date">Tanggal Kunjungan</Label>
                    <Input
                        id="rme-date"
                        type="date"
                        value={filterDate}
                        onChange={(event) => setFilterDate(event.target.value)}
                        className="tabular-nums"
                    />
                </div>
                <div className="space-y-1.5">
                    <Label htmlFor="rme-search">Cari Pasien / No. RM / Kunjungan</Label>
                    <Input
                        id="rme-search"
                        value={searchTerm}
                        onChange={(event) => setSearchTerm(event.target.value)}
                        placeholder="Ketik nama pasien, No. RM, atau nomor kunjungan"
                    />
                </div>
                <Button type="submit" size="lg" disabled={loading}>
                    {loading ? 'Memuat...' : 'Tampilkan Daftar'}
                </Button>
            </form>

            {loading ? (
                <DataState
                    variant="loading"
                    title="Memuat daftar kunjungan"
                    description="Sedang mengambil antrean pemeriksaan dan status rekam medis pasien."
                />
            ) : worklist.length === 0 ? (
                <DataState
                    variant="empty"
                    title="Belum ada kunjungan pada tanggal ini"
                    description="Pasien yang didaftarkan melalui Pendaftaran & Antrean akan tampil di sini."
                    actionLabel="Buka Pendaftaran & Antrean"
                    onAction={() => router.visit(route('visits.index'))}
                />
            ) : (
                <section className="space-y-3">
                    {/* Mobile cards */}
                    <div className="space-y-3 lg:hidden">
                        {worklist.map((item) => (
                            <article key={item.visit_id} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="tabular-nums text-[13px] font-semibold text-[#0F5C58]">
                                            {item.display_number ? `Antrean ${item.display_number}` : item.visit_number}
                                        </p>
                                        <h2 className="text-base font-bold text-[#162220]">{item.patient_name}</h2>
                                        <p className="tabular-nums text-[14px] text-[#465753]">
                                            {item.patient_number} | {item.doctor_name}
                                        </p>
                                    </div>
                                    <StatusTag tone={visitStatusTone(item.visit_status)}>{visitStatusLabel(item.visit_status)}</StatusTag>
                                </div>

                                {item.chief_complaint && (
                                    <p className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-3 py-2 text-[14px] text-[#162220]">
                                        {item.chief_complaint}
                                    </p>
                                )}

                                <div className="flex flex-wrap items-center gap-2">
                                    <StatusTag tone={item.has_signed_doctor_note ? 'success' : item.total_records > 0 ? 'warning' : 'neutral'}>
                                        {item.has_signed_doctor_note
                                            ? 'RME Dokter Sah'
                                            : item.total_records > 0
                                              ? `${item.total_records} Catatan Draft`
                                              : 'Belum Ada RME'}
                                    </StatusTag>
                                    {item.allergy_count > 0 && (
                                        <StatusTag tone="warning">Alergi Aktif ({item.allergy_count})</StatusTag>
                                    )}
                                </div>

                                <Button asChild className="w-full">
                                    <Link href={route('rme.visits.show', item.visit_id)}>Buka Lembar RME</Link>
                                </Button>
                            </article>
                        ))}
                    </div>

                    {/* Desktop table */}
                    <div className="hidden overflow-x-auto rounded-[12px] border border-[#D5DFDC] bg-white lg:block">
                        <table className="w-full border-collapse text-left text-[15px]">
                            <thead className="border-b border-[#D5DFDC] bg-[#F8F9F7] text-[13px] font-semibold text-[#465753]">
                                <tr>
                                    <th className="px-4 py-3">Antrean</th>
                                    <th className="px-4 py-3">Pasien</th>
                                    <th className="px-4 py-3">Dokter</th>
                                    <th className="px-4 py-3">Keluhan Awal</th>
                                    <th className="px-4 py-3">Status RME</th>
                                    <th className="px-4 py-3">Status Kunjungan</th>
                                    <th className="px-4 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-[#D5DFDC]">
                                {worklist.map((item) => (
                                    <tr key={item.visit_id} className="align-top hover:bg-[#F8F9F7]">
                                        <td className="px-4 py-3.5 tabular-nums font-bold text-[#0F5C58]">
                                            {item.display_number ?? '-'}
                                            <div className="text-[12px] font-normal text-[#465753]">{item.visit_number}</div>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <div className="font-semibold text-[#162220]">{item.patient_name}</div>
                                            <div className="tabular-nums text-[13px] text-[#465753]">{item.patient_number}</div>
                                            {item.allergy_count > 0 && (
                                                <div className="mt-1">
                                                    <StatusTag tone="warning">Alergi ({item.allergy_count})</StatusTag>
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3.5 text-[#162220]">{item.doctor_name}</td>
                                        <td className="max-w-[260px] px-4 py-3.5 text-[#465753]">{item.chief_complaint ?? '-'}</td>
                                        <td className="px-4 py-3.5">
                                            <StatusTag
                                                tone={item.has_signed_doctor_note ? 'success' : item.total_records > 0 ? 'warning' : 'neutral'}
                                            >
                                                {item.has_signed_doctor_note
                                                    ? 'Dokter Sah'
                                                    : item.total_records > 0
                                                      ? `${item.total_records} Catatan`
                                                      : 'Belum Ada'}
                                            </StatusTag>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <StatusTag tone={visitStatusTone(item.visit_status)}>{visitStatusLabel(item.visit_status)}</StatusTag>
                                        </td>
                                        <td className="px-4 py-3.5 text-right">
                                            <Button asChild size="sm">
                                                <Link href={route('rme.visits.show', item.visit_id)}>Buka RME</Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </ClinicShell>
    );
}
