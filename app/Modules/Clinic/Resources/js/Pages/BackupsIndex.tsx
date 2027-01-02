import { AlertBanner } from '@/components/clinic/AlertBanner';
import { DataState } from '@/components/clinic/DataState';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, router, useForm } from '@inertiajs/react';
import { Download, Loader2, ShieldCheck } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface BackupPolicy {
    schedule_enabled: boolean;
    retention_days: number;
    rpo_target_minutes: number;
    rto_target_minutes: number;
    offsite_copy_path: string;
}

interface BackupLogRow {
    id: string;
    backup_type: string;
    storage_location: string;
    status: string;
    size_bytes: number | null;
    checksum: string | null;
    started_at: string | null;
    finished_at: string | null;
    verified_at: string | null;
    error_message: string | null;
    triggered_by_name: string;
}

interface BackupsIndexProps {
    policy: BackupPolicy;
    backupLogs: BackupLogRow[];
    summary: {
        latest_at: string | null;
        latest_status: string | null;
        verified_count: number;
        rpo_target_minutes: number;
        rto_target_minutes: number;
    };
}

function formatBytes(bytes: number | null): string {
    if (!bytes || bytes <= 0) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function backupStatusTone(status: string): StatusTone {
    if (status === 'verified') return 'success';
    if (status === 'succeeded') return 'teal';
    if (status === 'failed') return 'danger';
    return 'warning';
}

const BACKUP_TYPE_LABELS: Record<string, string> = {
    full: 'Database + Berkas',
    database: 'Database Saja',
    files: 'Berkas Pasien',
};

export default function BackupsIndex({ policy, backupLogs, summary }: BackupsIndexProps) {
    const [verifyingId, setVerifyingId] = useState<string | null>(null);

    const runForm = useForm({
        backup_type: 'full' as 'full' | 'database' | 'files',
        auto_verify: true,
    });

    const policyForm = useForm({
        schedule_enabled: policy.schedule_enabled,
        retention_days: String(policy.retention_days),
        rpo_target_minutes: String(policy.rpo_target_minutes),
        rto_target_minutes: String(policy.rto_target_minutes),
        offsite_copy_path: policy.offsite_copy_path,
    });

    const submitBackup: FormEventHandler = (event) => {
        event.preventDefault();
        runForm.post(route('clinic.backups.store'), { preserveScroll: true });
    };

    const submitPolicy: FormEventHandler = (event) => {
        event.preventDefault();
        policyForm.put(route('clinic.backups.policy.update'), { preserveScroll: true });
    };

    const verifyWithRestore = (id: string) => {
        setVerifyingId(id);
        router.post(
            route('clinic.backups.verify', id),
            { restore_test: true },
            {
                preserveScroll: true,
                onFinish: () => setVerifyingId(null),
            },
        );
    };

    return (
        <ClinicShell
            title="Backup & Pemulihan"
            subtitle="Cadangan lokal terenkripsi AES-256-CBC + HMAC-SHA256 dengan verifikasi checksum dan uji restore skema terisolasi."
        >
            <Head title="Backup & Pemulihan" />

            <div className="grid gap-4 sm:grid-cols-3">
                <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                    <p className="text-[13px] font-medium text-[#465753]">Target RPO / RTO</p>
                    <p className="mt-1 text-xl font-bold text-[#162220] tabular-nums">
                        &le; {summary.rpo_target_minutes} mnt / &le; {summary.rto_target_minutes} mnt
                    </p>
                </div>
                <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                    <p className="text-[13px] font-medium text-[#465753]">Backup Berhasil Terakhir</p>
                    <p className="mt-1 text-base font-bold text-[#162220] tabular-nums">
                        {summary.latest_at ? new Date(summary.latest_at).toLocaleString('id-ID') : 'Belum ada backup'}
                    </p>
                    {summary.latest_status && (
                        <div className="mt-1.5">
                            <StatusTag tone={backupStatusTone(summary.latest_status)}>{summary.latest_status}</StatusTag>
                        </div>
                    )}
                </div>
                <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                    <p className="text-[13px] font-medium text-[#465753]">Backup Terverifikasi</p>
                    <p className="mt-1 text-2xl font-bold text-[#145336] tabular-nums">{summary.verified_count}</p>
                </div>
            </div>

            <div className="grid gap-6 lg:grid-cols-2">
                <form onSubmit={submitBackup} className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                    <h2 className="text-lg font-bold text-[#162220]">Jalankan Backup Manual</h2>

                    <div className="space-y-1.5">
                        <Label htmlFor="backup-type">Cakupan Backup</Label>
                        <select
                            id="backup-type"
                            value={runForm.data.backup_type}
                            onChange={(e) => runForm.setData('backup_type', e.target.value as 'full' | 'database' | 'files')}
                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                        >
                            <option value="full">Full (Database + Berkas Pasien)</option>
                            <option value="database">Database MySQL Saja</option>
                            <option value="files">Berkas Dokumen Pasien Saja</option>
                        </select>
                    </div>

                    <label className="flex min-h-[44px] cursor-pointer items-center gap-3">
                        <input
                            type="checkbox"
                            checked={runForm.data.auto_verify}
                            onChange={(e) => runForm.setData('auto_verify', e.target.checked)}
                            className="size-5 accent-[#0F5C58]"
                        />
                        <span className="text-[15px] text-[#162220]">Langsung verifikasi checksum &amp; dekripsi setelah selesai</span>
                    </label>

                    <Button type="submit" size="lg" className="w-full" disabled={runForm.processing}>
                        {runForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                        <span>Buat Backup Terenkripsi Sekarang</span>
                    </Button>
                </form>

                <form onSubmit={submitPolicy} className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                    <h2 className="text-lg font-bold text-[#162220]">Kebijakan &amp; Salinan Offsite</h2>

                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <Label htmlFor="retention-days">Retensi (Hari)</Label>
                            <Input
                                id="retention-days"
                                type="number"
                                min="3"
                                max="365"
                                value={policyForm.data.retention_days}
                                onChange={(e) => policyForm.setData('retention_days', e.target.value)}
                                className="tabular-nums"
                                required
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="rpo-min">Target RPO (mnt)</Label>
                            <Input
                                id="rpo-min"
                                type="number"
                                min="15"
                                max="1440"
                                value={policyForm.data.rpo_target_minutes}
                                onChange={(e) => policyForm.setData('rpo_target_minutes', e.target.value)}
                                className="tabular-nums"
                                required
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="rto-min">Target RTO (mnt)</Label>
                            <Input
                                id="rto-min"
                                type="number"
                                min="15"
                                max="1440"
                                value={policyForm.data.rto_target_minutes}
                                onChange={(e) => policyForm.setData('rto_target_minutes', e.target.value)}
                                className="tabular-nums"
                                required
                            />
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="offsite-path">Path Salinan Offsite / NAS / Drive Eksternal (Opsional)</Label>
                        <Input
                            id="offsite-path"
                            value={policyForm.data.offsite_copy_path}
                            onChange={(e) => policyForm.setData('offsite_copy_path', e.target.value)}
                            placeholder="Contoh: E:\BackupKlinik atau \\NAS\sim-klinik"
                        />
                    </div>

                    <label className="flex min-h-[44px] cursor-pointer items-center gap-3">
                        <input
                            type="checkbox"
                            checked={policyForm.data.schedule_enabled}
                            onChange={(e) => policyForm.setData('schedule_enabled', e.target.checked)}
                            className="size-5 accent-[#0F5C58]"
                        />
                        <span className="text-[15px] text-[#162220]">Jadwal otomatis aktif (per jam DB, harian 02:00 Full)</span>
                    </label>

                    <Button type="submit" variant="secondary" size="lg" className="w-full" disabled={policyForm.processing}>
                        {policyForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                        <span>Simpan Kebijakan Backup</span>
                    </Button>
                </form>
            </div>

            <section className="space-y-3">
                <h2 className="text-lg font-bold text-[#162220]">Riwayat Arsip Backup ({backupLogs.length})</h2>

                {backupLogs.length === 0 ? (
                    <DataState
                        variant="empty"
                        title="Belum ada arsip backup"
                        description="Jalankan backup manual di atas atau pastikan penjadwal Laravel (`php artisan schedule:run`) berjalan."
                    />
                ) : (
                    <>
                        <div className="hidden overflow-x-auto rounded-[12px] border border-[#D5DFDC] bg-white sm:block">
                            <table className="w-full border-collapse text-left text-[14px]">
                                <thead>
                                    <tr className="border-b border-[#D5DFDC] bg-[#F8F9F7] font-semibold text-[#465753]">
                                        <th className="px-4 py-3">Waktu &amp; Pemicu</th>
                                        <th className="px-4 py-3">Cakupan</th>
                                        <th className="px-4 py-3">Ukuran</th>
                                        <th className="px-4 py-3">Checksum SHA-256</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-[#D5DFDC]">
                                    {backupLogs.map((log) => (
                                        <tr key={log.id}>
                                            <td className="px-4 py-3">
                                                <p className="font-semibold text-[#162220] tabular-nums">
                                                    {log.started_at ? new Date(log.started_at).toLocaleString('id-ID') : '-'}
                                                </p>
                                                <p className="text-[12px] text-[#465753]">{log.triggered_by_name}</p>
                                            </td>
                                            <td className="px-4 py-3">{BACKUP_TYPE_LABELS[log.backup_type] ?? log.backup_type}</td>
                                            <td className="px-4 py-3 tabular-nums">{formatBytes(log.size_bytes)}</td>
                                            <td className="px-4 py-3 font-mono text-[12px] text-[#465753]">
                                                {log.checksum ? `${log.checksum.slice(0, 12)}...` : '-'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <StatusTag tone={backupStatusTone(log.status)}>{log.status}</StatusTag>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {['succeeded', 'verified'].includes(log.status) && (
                                                    <div className="flex flex-wrap justify-end gap-2">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={verifyingId === log.id}
                                                            onClick={() => verifyWithRestore(log.id)}
                                                        >
                                                            {verifyingId === log.id ? (
                                                                <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />
                                                            ) : (
                                                                <ShieldCheck className="size-4 stroke-[2]" aria-hidden="true" />
                                                            )}
                                                            <span>Verifikasi &amp; Uji Restore</span>
                                                        </Button>
                                                        <Button asChild size="sm" variant="outline">
                                                            <a href={route('clinic.backups.download', log.id)}>
                                                                <Download className="size-4 stroke-[2]" aria-hidden="true" />
                                                                <span>Unduh</span>
                                                            </a>
                                                        </Button>
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="space-y-3 sm:hidden">
                            {backupLogs.map((log) => (
                                <article key={log.id} className="space-y-2.5 rounded-[12px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <p className="font-bold text-[#162220] tabular-nums">
                                                {log.started_at ? new Date(log.started_at).toLocaleString('id-ID') : '-'}
                                            </p>
                                            <p className="text-[13px] text-[#465753]">
                                                {BACKUP_TYPE_LABELS[log.backup_type] ?? log.backup_type} | {formatBytes(log.size_bytes)}
                                            </p>
                                        </div>
                                        <StatusTag tone={backupStatusTone(log.status)}>{log.status}</StatusTag>
                                    </div>
                                    {log.checksum && <p className="font-mono text-[12px] break-all text-[#465753]">{log.checksum.slice(0, 24)}...</p>}
                                    {['succeeded', 'verified'].includes(log.status) && (
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                className="flex-1"
                                                disabled={verifyingId === log.id}
                                                onClick={() => verifyWithRestore(log.id)}
                                            >
                                                Verifikasi &amp; Uji Restore
                                            </Button>
                                            <Button asChild size="sm" variant="outline">
                                                <a href={route('clinic.backups.download', log.id)}>Unduh</a>
                                            </Button>
                                        </div>
                                    )}
                                </article>
                            ))}
                        </div>
                    </>
                )}
            </section>

            <AlertBanner tone="warning" title="SOP Pemulihan Darurat (CLI)">
                Untuk memverifikasi arsip terbaru melalui terminal server lokal, jalankan{' '}
                <code className="font-mono font-semibold">php artisan backup:verify --restore-test</code>. Simpan salinan arsip{' '}
                <code className="font-mono font-semibold">.simkbk</code> dan kunci <code className="font-mono font-semibold">APP_KEY</code> /{' '}
                <code className="font-mono font-semibold">BACKUP_ENCRYPTION_KEY</code> di lokasi terpisah yang aman.
            </AlertBanner>
        </ClinicShell>
    );
}
