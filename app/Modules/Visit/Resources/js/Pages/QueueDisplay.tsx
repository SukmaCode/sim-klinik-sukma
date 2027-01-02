import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { getEcho } from '@/lib/echo';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface SafeQueueRow {
    id: string;
    display_number: string;
    status: string;
    called_at: string | null;
    queue_type_name: string;
    queue_type_code: string;
    patient_initials: string;
}

interface QueueDisplayProps {
    clinicId: string;
    activeCalls: SafeQueueRow[];
    waitingByPoli: Array<{
        queue_type_name: string;
        queue_type_code: string;
        entries: SafeQueueRow[];
    }>;
    updatedAt: string;
}

export default function QueueDisplay({ clinicId, activeCalls, waitingByPoli, updatedAt }: QueueDisplayProps) {
    const { props } = usePage<SharedData>();
    const [realtimeConnected, setRealtimeConnected] = useState(false);

    useEffect(() => {
        const echo = getEcho();
        const reload = () => {
            router.reload({ only: ['activeCalls', 'waitingByPoli', 'updatedAt'] });
        };

        if (echo) {
            const channel = echo.private(`clinic.${clinicId}.queue`);
            channel.listen('.queue.updated', reload);
            setRealtimeConnected(true);
        }

        // Fallback sinkronisasi berkala 30 detik bila daemon Reverb belum aktif.
        const interval = window.setInterval(reload, 30000);

        return () => {
            window.clearInterval(interval);
            if (echo) {
                echo.leave(`clinic.${clinicId}.queue`);
            }
        };
    }, [clinicId]);

    return (
        <div className="min-h-dvh bg-[#F8F9F7] px-4 py-5 text-[#162220] sm:px-8 sm:py-6">
            <Head title="Display Antrean" />

            <div className="mx-auto max-w-[1280px] space-y-6">
                <header className="flex flex-wrap items-center justify-between gap-4 rounded-[12px] border border-[#D5DFDC] bg-white px-5 py-4">
                    <div>
                        <p className="text-[13px] font-semibold text-[#0F5C58]">{props.clinic.name}</p>
                        <h1 className="text-2xl font-bold text-[#162220] sm:text-3xl">Display Antrean Layanan</h1>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <StatusTag tone={realtimeConnected ? 'success' : 'warning'}>
                            {realtimeConnected ? 'Terhubung Real-Time' : 'Sinkronisasi Berkala'}
                        </StatusTag>
                        <span className="tabular-nums text-[14px] text-[#465753]">
                            Diperbarui: {new Date(updatedAt).toLocaleTimeString('id-ID')}
                        </span>
                        <Button asChild variant="outline" size="sm">
                            <Link href={route('visits.index')}>Kembali</Link>
                        </Button>
                    </div>
                </header>

                <div className="grid gap-6 lg:grid-cols-[58fr_42fr]">
                    <section className="space-y-4">
                        <h2 className="text-xl font-bold text-[#162220]">Panggilan Aktif</h2>
                        {activeCalls.length === 0 ? (
                            <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-10 text-center text-lg text-[#465753]">
                                Belum ada nomor antrean yang sedang dipanggil.
                            </div>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-2">
                                {activeCalls.map((call) => (
                                    <article
                                        key={call.id}
                                        className="space-y-2 rounded-[12px] border-2 border-[#0F5C58] bg-[#E7F1EF] p-6 text-center"
                                    >
                                        <p className="text-base font-semibold text-[#0B4946]">{call.queue_type_name}</p>
                                        <p className="tabular-nums text-5xl font-bold text-[#0F5C58]">{call.display_number}</p>
                                        <p className="text-xl font-semibold text-[#162220]">{call.patient_initials}</p>
                                        <StatusTag tone={call.status === 'called' ? 'warning' : 'success'}>
                                            {call.status === 'called' ? 'Silakan Masuk' : 'Sedang Dilayani'}
                                        </StatusTag>
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="space-y-4">
                        <h2 className="text-xl font-bold text-[#162220]">Antrean Menunggu</h2>
                        {waitingByPoli.length === 0 ? (
                            <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-6 text-[16px] text-[#465753]">
                                Tidak ada pasien dalam daftar tunggu.
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {waitingByPoli.map((group) => (
                                    <div key={group.queue_type_code} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                                        <h3 className="text-lg font-bold text-[#162220]">{group.queue_type_name}</h3>
                                        <div className="flex flex-wrap gap-2">
                                            {group.entries.map((entry) => (
                                                <div
                                                    key={entry.id}
                                                    className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-2 text-center"
                                                >
                                                    <p className="tabular-nums text-xl font-bold text-[#162220]">{entry.display_number}</p>
                                                    <p className="text-[13px] text-[#465753]">{entry.patient_initials}</p>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </div>
    );
}
