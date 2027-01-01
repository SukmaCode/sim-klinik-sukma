import { AlertBanner } from '@/components/clinic/AlertBanner';
import { DataState } from '@/components/clinic/DataState';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface ScheduleItem {
    id: string;
    practitioner_id: string;
    practitioner_name: string;
    specialty: string | null;
    day_of_week: number;
    start_time: string;
    end_time: string;
    slot_duration_min: number | null;
    quota: number | null;
    effective_from: string | null;
    effective_until: string | null;
    is_active: boolean;
}

interface ExceptionItem {
    id: string;
    practitioner_id: string;
    practitioner_name: string;
    exception_date: string;
    exception_type: string;
    start_time: string | null;
    end_time: string | null;
    reason: string | null;
}

interface DoctorOption {
    id: string;
    name: string;
    specialty: string | null;
}

interface SchedulesIndexProps {
    schedules: ScheduleItem[];
    exceptions: ExceptionItem[];
    practitioners: DoctorOption[];
    canManage: boolean;
}

const DAY_NAMES = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

export default function SchedulesIndex({ schedules, exceptions, practitioners, canManage }: SchedulesIndexProps) {
    const scheduleForm = useForm({
        practitioner_id: practitioners[0]?.id ?? '',
        day_of_week: '1',
        start_time: '08:00',
        end_time: '12:00',
        slot_duration_min: '15',
        quota: '20',
        is_active: true as boolean,
    });

    const exceptionForm = useForm({
        practitioner_id: practitioners[0]?.id ?? '',
        exception_date: '',
        exception_type: 'unavailable',
        start_time: '',
        end_time: '',
        reason: '',
    });

    const submitSchedule: FormEventHandler = (event) => {
        event.preventDefault();
        scheduleForm.post(route('clinic.schedules.store'), { preserveScroll: true });
    };

    const submitException: FormEventHandler = (event) => {
        event.preventDefault();
        exceptionForm.post(route('clinic.schedule-exceptions.store'), {
            preserveScroll: true,
            onSuccess: () => exceptionForm.reset('exception_date', 'start_time', 'end_time', 'reason'),
        });
    };

    return (
        <ClinicShell
            title="Jadwal Dokter"
            subtitle="Daftar jam praktik mingguan dan pengecualian jadwal (cuti atau perubahan jam layanan)."
        >
            <Head title="Jadwal Dokter" />

            <div className={canManage ? 'grid gap-6 lg:grid-cols-[62fr_38fr]' : 'space-y-6'}>
                <section className="min-w-0 space-y-6">
                    <div className="space-y-3">
                        <h2 className="text-lg font-bold text-[#162220]">Jadwal Praktik Mingguan</h2>
                        {schedules.length === 0 ? (
                            <DataState
                                variant="empty"
                                title="Belum ada jadwal praktik dokter"
                                description="Owner atau Admin perlu menautkan akun dokter pada menu Pengaturan Klinik lalu menambahkan jam praktik."
                            />
                        ) : (
                            <div className="space-y-3">
                                {schedules.map((item) => (
                                    <article
                                        key={item.id}
                                        className="flex flex-col gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <StatusTag tone="teal">{DAY_NAMES[item.day_of_week] ?? 'Hari'}</StatusTag>
                                                <span className="tabular-nums text-base font-bold text-[#162220]">
                                                    {item.start_time} - {item.end_time}
                                                </span>
                                                {!item.is_active && <StatusTag tone="neutral">Nonaktif</StatusTag>}
                                            </div>
                                            <p className="text-[15px] font-semibold text-[#162220]">{item.practitioner_name}</p>
                                            <p className="tabular-nums text-[14px] text-[#465753]">
                                                {item.specialty ?? 'Dokter Umum'}
                                                {item.quota ? ` | Kuota ${item.quota} pasien` : ''}
                                                {item.slot_duration_min ? ` | ${item.slot_duration_min} menit/pasien` : ''}
                                            </p>
                                        </div>

                                        {canManage && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => router.delete(route('clinic.schedules.destroy', item.id), { preserveScroll: true })}
                                            >
                                                Hapus
                                            </Button>
                                        )}
                                    </article>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="space-y-3">
                        <h2 className="text-lg font-bold text-[#162220]">Pengecualian Jadwal / Cuti</h2>
                        {exceptions.length === 0 ? (
                            <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-5 text-[15px] text-[#465753]">
                                Tidak ada pengecualian jadwal dokter yang tercatat.
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {exceptions.map((item) => (
                                    <article
                                        key={item.id}
                                        className="flex flex-col gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="tabular-nums font-bold text-[#162220]">{item.exception_date}</span>
                                                <StatusTag tone={item.exception_type === 'unavailable' ? 'warning' : 'teal'}>
                                                    {item.exception_type === 'unavailable'
                                                        ? 'Tidak Praktik'
                                                        : `Jam Khusus ${item.start_time ?? ''} - ${item.end_time ?? ''}`}
                                                </StatusTag>
                                            </div>
                                            <p className="text-[15px] font-semibold text-[#162220]">{item.practitioner_name}</p>
                                            {item.reason && <p className="text-[14px] text-[#465753]">{item.reason}</p>}
                                        </div>

                                        {canManage && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.delete(route('clinic.schedule-exceptions.destroy', item.id), { preserveScroll: true })
                                                }
                                            >
                                                Hapus
                                            </Button>
                                        )}
                                    </article>
                                ))}
                            </div>
                        )}
                    </div>
                </section>

                {canManage && (
                    <aside className="space-y-5">
                        {practitioners.length === 0 ? (
                            <AlertBanner tone="warning" title="Belum Ada Dokter Aktif">
                                Daftarkan akun dokter terlebih dahulu pada menu Pengaturan Klinik (tab Tenaga Kesehatan).
                            </AlertBanner>
                        ) : (
                            <>
                                <form onSubmit={submitSchedule} className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                                    <h2 className="text-lg font-bold text-[#162220]">Tambah Jadwal Rutin</h2>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="sch-doctor">Dokter</Label>
                                        <select
                                            id="sch-doctor"
                                            value={scheduleForm.data.practitioner_id}
                                            onChange={(event) => scheduleForm.setData('practitioner_id', event.target.value)}
                                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                        >
                                            {practitioners.map((doc) => (
                                                <option key={doc.id} value={doc.id}>
                                                    {doc.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="sch-day">Hari Praktik</Label>
                                        <select
                                            id="sch-day"
                                            value={scheduleForm.data.day_of_week}
                                            onChange={(event) => scheduleForm.setData('day_of_week', event.target.value)}
                                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                        >
                                            {DAY_NAMES.map((name, idx) => (
                                                <option key={name} value={String(idx)}>
                                                    {name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>

                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="sch-start">Jam Mulai</Label>
                                            <Input
                                                id="sch-start"
                                                type="time"
                                                value={scheduleForm.data.start_time}
                                                onChange={(event) => scheduleForm.setData('start_time', event.target.value)}
                                                className="tabular-nums"
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="sch-end">Jam Selesai</Label>
                                            <Input
                                                id="sch-end"
                                                type="time"
                                                value={scheduleForm.data.end_time}
                                                onChange={(event) => scheduleForm.setData('end_time', event.target.value)}
                                                className="tabular-nums"
                                            />
                                        </div>
                                    </div>
                                    {scheduleForm.errors.end_time && (
                                        <p className="text-[14px] font-medium text-[#912018]">{scheduleForm.errors.end_time}</p>
                                    )}

                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="sch-slot">Durasi (menit)</Label>
                                            <Input
                                                id="sch-slot"
                                                type="number"
                                                min="5"
                                                value={scheduleForm.data.slot_duration_min}
                                                onChange={(event) => scheduleForm.setData('slot_duration_min', event.target.value)}
                                                className="tabular-nums"
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="sch-quota">Kuota Pasien</Label>
                                            <Input
                                                id="sch-quota"
                                                type="number"
                                                min="1"
                                                value={scheduleForm.data.quota}
                                                onChange={(event) => scheduleForm.setData('quota', event.target.value)}
                                                className="tabular-nums"
                                            />
                                        </div>
                                    </div>

                                    <Button type="submit" size="lg" className="w-full" disabled={scheduleForm.processing}>
                                        Simpan Jadwal
                                    </Button>
                                </form>

                                <form onSubmit={submitException} className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                                    <h2 className="text-lg font-bold text-[#162220]">Catat Pengecualian / Cuti</h2>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="exc-doctor">Dokter</Label>
                                        <select
                                            id="exc-doctor"
                                            value={exceptionForm.data.practitioner_id}
                                            onChange={(event) => exceptionForm.setData('practitioner_id', event.target.value)}
                                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                        >
                                            {practitioners.map((doc) => (
                                                <option key={doc.id} value={doc.id}>
                                                    {doc.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="exc-date">Tanggal</Label>
                                            <Input
                                                id="exc-date"
                                                type="date"
                                                value={exceptionForm.data.exception_date}
                                                onChange={(event) => exceptionForm.setData('exception_date', event.target.value)}
                                                className="tabular-nums"
                                                required
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="exc-type">Jenis</Label>
                                            <select
                                                id="exc-type"
                                                value={exceptionForm.data.exception_type}
                                                onChange={(event) => exceptionForm.setData('exception_type', event.target.value)}
                                                className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                            >
                                                <option value="unavailable">Tidak Praktik</option>
                                                <option value="custom_hours">Jam Khusus</option>
                                            </select>
                                        </div>
                                    </div>

                                    {exceptionForm.data.exception_type === 'custom_hours' && (
                                        <div className="grid grid-cols-2 gap-3">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="exc-start">Jam Mulai</Label>
                                                <Input
                                                    id="exc-start"
                                                    type="time"
                                                    value={exceptionForm.data.start_time}
                                                    onChange={(event) => exceptionForm.setData('start_time', event.target.value)}
                                                    className="tabular-nums"
                                                />
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="exc-end">Jam Selesai</Label>
                                                <Input
                                                    id="exc-end"
                                                    type="time"
                                                    value={exceptionForm.data.end_time}
                                                    onChange={(event) => exceptionForm.setData('end_time', event.target.value)}
                                                    className="tabular-nums"
                                                />
                                            </div>
                                        </div>
                                    )}

                                    <div className="space-y-1.5">
                                        <Label htmlFor="exc-reason">Alasan</Label>
                                        <Input
                                            id="exc-reason"
                                            value={exceptionForm.data.reason}
                                            onChange={(event) => exceptionForm.setData('reason', event.target.value)}
                                            placeholder="Contoh: Cuti atau tugas luar"
                                        />
                                    </div>

                                    <Button type="submit" variant="secondary" size="lg" className="w-full" disabled={exceptionForm.processing}>
                                        Simpan Pengecualian
                                    </Button>
                                </form>
                            </>
                        )}
                    </aside>
                )}
            </div>
        </ClinicShell>
    );
}
