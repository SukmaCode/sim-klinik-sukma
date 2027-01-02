import { DataState } from '@/components/clinic/DataState';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface PaginationPayload<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

interface ActivityLogRow {
    id: string;
    module: string;
    action: string;
    record_type: string | null;
    record_id: string | null;
    reason: string | null;
    ip_address: string | null;
    created_at: string;
    actor_name: string | null;
}

interface AccessLogRow {
    id: string;
    accessed_module: string;
    action: string;
    access_granted: number | boolean;
    denial_reason: string | null;
    ip_address: string | null;
    created_at: string;
    actor_name: string | null;
}

interface RmeAccessLogRow {
    id: string;
    action: string;
    purpose: string | null;
    access_granted: number | boolean;
    ip_address: string | null;
    accessed_at: string;
    patient_number: string;
    actor_name: string | null;
}

interface AuditIndexProps {
    filters: {
        tab: 'activity' | 'access' | 'rme_access';
        from: string;
        to: string;
        module: string;
        search: string;
    };
    modules: string[];
    activityLogs: PaginationPayload<ActivityLogRow> | [];
    accessLogs: PaginationPayload<AccessLogRow> | [];
    rmeAccessLogs: PaginationPayload<RmeAccessLogRow> | [];
}

function asPaginator<T>(value: PaginationPayload<T> | []): PaginationPayload<T> | null {
    if (Array.isArray(value)) return null;
    return value;
}

export default function AuditIndex({ filters, modules, activityLogs, accessLogs, rmeAccessLogs }: AuditIndexProps) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [moduleFilter, setModuleFilter] = useState(filters.module);
    const [search, setSearch] = useState(filters.search);

    const navigate = (tab: string) => {
        router.get(
            route('audit.index'),
            {
                tab,
                from,
                to,
                module: moduleFilter || undefined,
                search: search || undefined,
            },
            { preserveState: false },
        );
    };

    const applyFilter: FormEventHandler = (event) => {
        event.preventDefault();
        navigate(filters.tab);
    };

    const actPage = asPaginator(activityLogs);
    const accPage = asPaginator(accessLogs);
    const rmePage = asPaginator(rmeAccessLogs);
    const activePage = filters.tab === 'activity' ? actPage : filters.tab === 'access' ? accPage : rmePage;

    return (
        <ClinicShell
            title="Log Audit Sistem"
            subtitle="Catatan read-only append-only untuk aktivitas operasional, penolakan akses, dan metadata pembukaan rekam medis."
        >
            <Head title="Log Audit" />

            <div className="flex flex-wrap gap-2">
                <Button type="button" variant={filters.tab === 'activity' ? 'default' : 'outline'} onClick={() => navigate('activity')}>
                    Aktivitas Sistem
                </Button>
                <Button type="button" variant={filters.tab === 'access' ? 'default' : 'outline'} onClick={() => navigate('access')}>
                    Log Akses &amp; Penolakan
                </Button>
                <Button type="button" variant={filters.tab === 'rme_access' ? 'default' : 'outline'} onClick={() => navigate('rme_access')}>
                    Log Akses RME
                </Button>
            </div>

            <form
                onSubmit={applyFilter}
                className="grid gap-4 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:grid-cols-[170px_170px_180px_1fr_auto] sm:items-end sm:p-5"
            >
                <div className="space-y-1">
                    <Label htmlFor="aud-from">Dari</Label>
                    <Input id="aud-from" type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="tabular-nums" />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="aud-to">Sampai</Label>
                    <Input id="aud-to" type="date" value={to} onChange={(e) => setTo(e.target.value)} className="tabular-nums" />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="aud-mod">Modul</Label>
                    <select
                        id="aud-mod"
                        value={moduleFilter}
                        onChange={(e) => setModuleFilter(e.target.value)}
                        disabled={filters.tab === 'rme_access'}
                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                    >
                        <option value="">Semua Modul</option>
                        {modules.map((m) => (
                            <option key={m} value={m}>
                                {m}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="space-y-1">
                    <Label htmlFor="aud-search">Cari Aksi / Pelaku / No. RM</Label>
                    <Input
                        id="aud-search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Kata kunci pencarian"
                    />
                </div>
                <Button type="submit" size="lg">
                    Filter
                </Button>
            </form>

            {!activePage || activePage.data.length === 0 ? (
                <DataState
                    variant="empty"
                    title="Belum ada log pada filter ini"
                    description="Perluas rentang tanggal atau kosongkan filter untuk melihat catatan audit lainnya."
                />
            ) : (
                <section className="space-y-4">
                    {filters.tab === 'activity' && actPage && (
                        <div className="space-y-2.5">
                            {actPage.data.map((row) => (
                                <article key={row.id} className="space-y-1 rounded-[10px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <StatusTag tone="teal">{row.module}</StatusTag>
                                            <span className="font-bold text-[#162220]">{row.action}</span>
                                        </div>
                                        <span className="tabular-nums text-[12px] text-[#465753]">
                                            {new Date(row.created_at).toLocaleString('id-ID')}
                                        </span>
                                    </div>
                                    <p className="text-[#465753]">
                                        Pelaku: <strong className="text-[#162220]">{row.actor_name ?? 'Sistem'}</strong>
                                        {row.record_type ? ` | Tabel: ${row.record_type}` : ''}
                                        {row.ip_address ? ` | IP: ${row.ip_address}` : ''}
                                    </p>
                                    {row.reason && <p className="text-[#162220]">Alasan: {row.reason}</p>}
                                </article>
                            ))}
                        </div>
                    )}

                    {filters.tab === 'access' && accPage && (
                        <div className="space-y-2.5">
                            {accPage.data.map((row) => (
                                <article key={row.id} className="space-y-1 rounded-[10px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <StatusTag tone={row.access_granted ? 'success' : 'danger'}>
                                                {row.access_granted ? 'Diizinkan' : 'Ditolak (403)'}
                                            </StatusTag>
                                            <span className="font-bold text-[#162220]">{row.action}</span>
                                        </div>
                                        <span className="tabular-nums text-[12px] text-[#465753]">
                                            {new Date(row.created_at).toLocaleString('id-ID')}
                                        </span>
                                    </div>
                                    <p className="text-[#465753]">
                                        Pengguna: <strong className="text-[#162220]">{row.actor_name ?? 'Anonim'}</strong> | Modul:{' '}
                                        {row.accessed_module}
                                        {row.ip_address ? ` | IP: ${row.ip_address}` : ''}
                                    </p>
                                    {row.denial_reason && <p className="text-[#912018]">Alasan: {row.denial_reason}</p>}
                                </article>
                            ))}
                        </div>
                    )}

                    {filters.tab === 'rme_access' && rmePage && (
                        <div className="space-y-2.5">
                            {rmePage.data.map((row) => (
                                <article key={row.id} className="space-y-1 rounded-[10px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <StatusTag tone="teal">{row.action}</StatusTag>
                                            <span className="tabular-nums font-bold text-[#162220]">No. RM: {row.patient_number}</span>
                                        </div>
                                        <span className="tabular-nums text-[12px] text-[#465753]">
                                            {new Date(row.accessed_at).toLocaleString('id-ID')}
                                        </span>
                                    </div>
                                    <p className="text-[#465753]">
                                        Pengguna: <strong className="text-[#162220]">{row.actor_name ?? 'Sistem'}</strong>
                                        {row.purpose ? ` | Tujuan: ${row.purpose}` : ''}
                                        {row.ip_address ? ` | IP: ${row.ip_address}` : ''}
                                    </p>
                                </article>
                            ))}
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-[10px] border border-[#D5DFDC] bg-white px-4 py-3 text-[14px]">
                        <p className="tabular-nums text-[#465753]">
                            Halaman {activePage.current_page} dari {activePage.last_page} (Total {activePage.total} baris)
                        </p>
                        <div className="flex gap-2">
                            {activePage.prev_page_url && (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={activePage.prev_page_url}>Sebelumnya</Link>
                                </Button>
                            )}
                            {activePage.next_page_url && (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={activePage.next_page_url}>Berikutnya</Link>
                                </Button>
                            )}
                        </div>
                    </div>
                </section>
            )}
        </ClinicShell>
    );
}
