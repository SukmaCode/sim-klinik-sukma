import { AlertBanner } from '@/components/clinic/AlertBanner';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import ClinicShell from '@/layouts/clinic-shell';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

interface DashboardBlocks {
    visits?: { waiting: number; in_service: number; completed: number; total: number };
    clinical?: {
        awaiting_doctor_note: number;
        signed_today: number;
        schedules_today: Array<{
            practitioner_id: string;
            practitioner_name: string;
            specialty: string | null;
            start_time: string;
            end_time: string;
            status: string;
        }>;
    };
    pharmacy?: { active_prescriptions: number; low_stock_count: number; expiring_soon_count: number };
    laboratory?: { pending_orders: number; awaiting_validation: number };
    billing?: { unpaid_count: number; balance_due: number; has_open_shift?: boolean | null };
    financial?: { today_net: number; month_net: number };
}

interface WorkspaceHomeProps {
    activeModuleCount: number;
    dashboard: DashboardBlocks;
}

const MODULE_DESCRIPTIONS: Record<string, string> = {
    'visits.index': 'Pendaftaran kunjungan rawat jalan dan pemanggilan antrean per layanan.',
    'patients.index': 'Master identitas pasien, No. RM, NIK terenkripsi, alergi, dan kontak darurat.',
    'medical-records.index': 'Daftar kerja pemeriksaan, tanda vital, SOAP, diagnosis, resep, dan order lab.',
    'laboratory.index': 'Antrean order pemeriksaan, sampel, input hasil, validasi final, dan cetak hasil.',
    'pharmacy.index': 'Antrean resep masuk dengan pemilihan batch FEFO dan pemotongan stok saat serah.',
    'pharmacy.inventory': 'Master obat, harga jual dasar, saldo batch, dan ledger mutasi stok.',
    'billing.index': 'Penerbitan invoice, pembayaran Tunai atau Transfer (split payment), dan cetak struk.',
    'billing.shifts': 'Buka atau tutup sesi kasir, mutasi kas masuk/keluar, dan rekonsiliasi shift.',
    'clinic.schedules': 'Jadwal praktik dokter mingguan serta pengecualian libur atau jam khusus.',
    'reporting.index': 'Ringkasan pendapatan bersih, metode bayar, kunjungan, dan ekspor CSV.',
    'audit.index': 'Log aktivitas sistem, penolakan akses, dan riwayat akses rekam medis.',
    'clinic.settings': 'Profil klinik, katalog tarif layanan, dan pemantauan kesehatan sistem.',
    'auth.users': 'Kelola akun staf, status aktif, dan penetapan satu peran per pengguna.',
};

function formatRupiah(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value);
}

export default function WorkspaceHome({ activeModuleCount, dashboard }: WorkspaceHomeProps) {
    const { props } = usePage<SharedData>();
    const { auth, clinic, systemStatus } = props;
    const availableModules = auth.menus.filter((item) => item.key !== 'dashboard');

    const hasSummaryBlocks = Object.keys(dashboard).length > 0;

    return (
        <ClinicShell
            title="Beranda Operasional"
            subtitle={`Peran aktif: ${auth.user?.role?.name ?? 'Belum ditetapkan'} | ${clinic.name}`}
        >
            <Head title="Beranda" />

            {hasSummaryBlocks && (
                <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {dashboard.visits && (
                        <div className="space-y-2 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <p className="text-[14px] font-semibold text-[#0F5C58]">Antrean &amp; Kunjungan Hari Ini</p>
                            <p className="tabular-nums text-2xl font-bold text-[#162220]">{dashboard.visits.total} kunjungan</p>
                            <p className="tabular-nums text-[14px] text-[#465753]">
                                Menunggu: {dashboard.visits.waiting} | Dilayani: {dashboard.visits.in_service} | Selesai: {dashboard.visits.completed}
                            </p>
                        </div>
                    )}

                    {dashboard.clinical && (
                        <div className="space-y-2 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <p className="text-[14px] font-semibold text-[#0F5C58]">Pemeriksaan &amp; RME Hari Ini</p>
                            <p className="tabular-nums text-2xl font-bold text-[#162220]">{dashboard.clinical.awaiting_doctor_note} menunggu RME</p>
                            <p className="tabular-nums text-[14px] text-[#465753]">
                                RME dokter sah hari ini: {dashboard.clinical.signed_today} | Dokter terjadwal: {dashboard.clinical.schedules_today.length}
                            </p>
                        </div>
                    )}

                    {dashboard.laboratory && (
                        <div className="space-y-2 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <p className="text-[14px] font-semibold text-[#0F5C58]">Laboratorium</p>
                            <p className="tabular-nums text-2xl font-bold text-[#162220]">{dashboard.laboratory.pending_orders} order tertunda</p>
                            <p className="tabular-nums text-[14px] text-[#465753]">
                                Hasil draft menunggu validasi: {dashboard.laboratory.awaiting_validation}
                            </p>
                        </div>
                    )}

                    {dashboard.pharmacy && (
                        <div className="space-y-2 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <p className="text-[14px] font-semibold text-[#0F5C58]">Farmasi &amp; Stok Obat</p>
                            <p className="tabular-nums text-2xl font-bold text-[#162220]">{dashboard.pharmacy.active_prescriptions} resep aktif</p>
                            <p className="tabular-nums text-[14px] text-[#7A3511]">
                                Stok rendah: {dashboard.pharmacy.low_stock_count} | Batch ED &lt;= 90 hari: {dashboard.pharmacy.expiring_soon_count}
                            </p>
                        </div>
                    )}

                    {dashboard.billing && (
                        <div className="space-y-2 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                            <p className="text-[14px] font-semibold text-[#0F5C58]">Kasir &amp; Piutang</p>
                            <p className="tabular-nums text-2xl font-bold text-[#162220]">{formatRupiah(dashboard.billing.balance_due)}</p>
                            <p className="tabular-nums text-[14px] text-[#465753]">
                                Tagihan belum lunas: {dashboard.billing.unpaid_count} invoice
                            </p>
                            {dashboard.billing.has_open_shift === false && (
                                <p className="text-[13px] font-semibold text-[#8C3F16]">
                                    Sesi kasir belum dibuka. Buka shift sebelum menerima pembayaran.
                                </p>
                            )}
                        </div>
                    )}

                    {dashboard.financial && (
                        <div className="space-y-2 rounded-[12px] border border-[#B8DEC9] bg-[#ECFDF3] p-5">
                            <p className="text-[14px] font-semibold text-[#145336]">Pendapatan Bersih</p>
                            <p className="tabular-nums text-2xl font-bold text-[#145336]">{formatRupiah(dashboard.financial.today_net)}</p>
                            <p className="tabular-nums text-[14px] text-[#145336]">
                                Bulan ini: {formatRupiah(dashboard.financial.month_net)}
                            </p>
                        </div>
                    )}
                </section>
            )}

            <div className="grid gap-6 lg:grid-cols-[62fr_38fr]">
                {/* Primary work focus area */}
                <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                    <div className="space-y-1">
                        <h2 className="text-lg font-bold text-[#162220]">Modul Tersedia untuk Akun Anda</h2>
                        <p className="text-[15px] text-[#465753]">
                            Pintasan berikut disesuaikan secara otomatis dengan hak akses peran aktif Anda.
                        </p>
                    </div>

                    {availableModules.length === 0 ? (
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-[#F8F9F7] p-5 text-[15px] text-[#465753]">
                            Belum ada modul tambahan yang ditugaskan untuk peran{' '}
                            <span className="font-semibold text-[#162220]">{auth.user?.role?.name ?? 'Anda'}</span>.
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
                                        <p className="text-[14px] text-[#465753]">
                                            {MODULE_DESCRIPTIONS[item.key] ?? 'Buka modul operasional klinik ini.'}
                                        </p>
                                    </div>
                                    <Button asChild className="shrink-0">
                                        <Link href={item.href}>Buka {item.label}</Link>
                                    </Button>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                {/* Operational status panel */}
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
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-[#465753]">Modul Aktif</dt>
                                <dd className="tabular-nums font-semibold text-[#162220]">{activeModuleCount} modul</dd>
                            </div>
                        </dl>
                    </section>

                    <AlertBanner tone="info" title="Aturan Pembayaran Aktif">
                        Kasir mendukung pembayaran Tunai dan Transfer Bank (termasuk pembayaran sebagian atau split payment). Bila server lokal
                        mengalami gangguan, penerimaan dibatasi hanya Tunai. Integrasi QRIS dinamis disiapkan pada Fase 3.
                    </AlertBanner>
                </aside>
            </div>
        </ClinicShell>
    );
}
