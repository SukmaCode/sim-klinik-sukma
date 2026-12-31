import { AlertBanner } from '@/components/clinic/AlertBanner';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import ClinicShell from '@/layouts/clinic-shell';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

interface WorkspaceHomeProps {
    activeModuleCount: number;
    plannedModuleCount: number;
}

export default function WorkspaceHome({ activeModuleCount, plannedModuleCount }: WorkspaceHomeProps) {
    const { props } = usePage<SharedData>();
    const { auth, clinic, systemStatus } = props;
    const availableModules = auth.menus.filter((item) => item.key !== 'dashboard');

    return (
        <ClinicShell
            title="Beranda Operasional"
            subtitle={`Peran aktif: ${auth.user?.role?.name ?? 'Belum ditetapkan'} | ${clinic.name}`}
        >
            <Head title="Beranda" />

            <div className="grid gap-6 lg:grid-cols-[62fr_38fr]">
                {/* Primary work focus area */}
                <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                    <div className="space-y-1">
                        <h2 className="text-lg font-bold text-[#162220]">Modul Tersedia untuk Akun Anda</h2>
                        <p className="text-[15px] text-[#465753]">
                            Daftar di bawah hanya menampilkan modul yang sudah aktif pada Tahap 0 dan diizinkan untuk peran Anda.
                        </p>
                    </div>

                    {availableModules.length === 0 ? (
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-[#F8F9F7] p-5 text-[15px] text-[#465753]">
                            Belum ada modul manajemen lain yang ditugaskan untuk peran{' '}
                            <span className="font-semibold text-[#162220]">{auth.user?.role?.name ?? 'Anda'}</span> pada fondasi Tahap 0. Modul
                            pelayanan rawat jalan (Pasien, Antrean, RME, Farmasi, Kasir) akan diaktifkan pada Tahap 1.
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {availableModules.map((item) => (
                                <div
                                    key={item.key}
                                    className="flex flex-col gap-3 rounded-[10px] border border-[#D5DFDC] bg-[#F8F9F7] p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0">
                                        <p className="text-base font-semibold text-[#162220]">{item.label}</p>
                                        <p className="text-[14px] text-[#465753]">Kelola akun staf, status aktif, dan penetapan satu peran per pengguna.</p>
                                    </div>
                                    <Button asChild className="shrink-0">
                                        <Link href={item.href}>Buka {item.label}</Link>
                                    </Button>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                {/* Operational status & architecture readiness panel */}
                <aside className="space-y-4">
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Status Infrastruktur Lokal</h2>

                        <dl className="space-y-3 text-[15px]">
                            <div className="flex items-center justify-between gap-3 border-b border-[#D5DFDC] pb-3">
                                <dt className="text-[#465753]">Database Lokal</dt>
                                <dd>
                                    <StatusTag tone={systemStatus.localServer.status === 'active' ? 'success' : 'warning'}>
                                        {systemStatus.localServer.label}
                                    </StatusTag>
                                </dd>
                            </div>
                            <div className="flex items-center justify-between gap-3 border-b border-[#D5DFDC] pb-3">
                                <dt className="text-[#465753]">Sinkronisasi QRIS Cloud</dt>
                                <dd>
                                    <StatusTag tone="neutral">{systemStatus.cloudSync.label}</StatusTag>
                                </dd>
                            </div>
                            <div className="flex items-center justify-between gap-3 border-b border-[#D5DFDC] pb-3">
                                <dt className="text-[#465753]">Modul Aktif (Tahap 0)</dt>
                                <dd className="tabular-nums font-semibold text-[#162220]">{activeModuleCount} modul</dd>
                            </div>
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-[#465753]">Modul Terencana (Tahap 1-2)</dt>
                                <dd className="tabular-nums font-semibold text-[#162220]">{plannedModuleCount} modul</dd>
                            </div>
                        </dl>
                    </section>

                    <AlertBanner tone="info" title="Aturan Pembayaran MVP">
                        Untuk Tahap 1, kasir mendukung pembayaran Tunai dan Transfer Bank (termasuk pembayaran sebagian atau split payment). Bila server
                        lokal mengalami gangguan, penerimaan dibatasi hanya Tunai sesuai kebijakan klinik.
                    </AlertBanner>
                </aside>
            </div>
        </ClinicShell>
    );
}
