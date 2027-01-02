import { AlertBanner } from '@/components/clinic/AlertBanner';
import { DataState } from '@/components/clinic/DataState';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, router, useForm } from '@inertiajs/react';
import { Loader2, RefreshCw } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface ProviderRow {
    id: string | null;
    provider: 'bpjs_pcare' | 'bpjs_antrol' | 'satusehat';
    label: string;
    description: string;
    environment: 'sandbox' | 'production';
    is_enabled: boolean;
    has_credentials: boolean;
    credential_hint: string | null;
    last_verified_at: string | null;
    settings: {
        base_url: string;
        auth_url: string;
        ppk_code: string;
        kd_aplikasi: string;
        organization_id: string;
        location_id: string;
        sandbox_simulator: boolean;
    };
}

interface OutboxRow {
    id: string;
    event_key: string;
    event_type: string;
    aggregate_type: string;
    status: string;
    attempts: number;
    last_error: string | null;
    published_at: string | null;
    created_at: string | null;
}

interface IntegrationLogRow {
    id: string;
    provider: string;
    direction: string;
    operation: string;
    external_reference: string | null;
    status: string;
    response_code: string | null;
    error_message: string | null;
    started_at: string | null;
    finished_at: string | null;
}

interface IntegrationsIndexProps {
    providers: ProviderRow[];
    outboxSummary: {
        pending: number;
        published: number;
        failed: number;
        needs_review: number;
    };
    outboxEvents: OutboxRow[];
    integrationLogs: IntegrationLogRow[];
}

type TabKey = 'providers' | 'outbox' | 'logs';

function statusTone(status: string): StatusTone {
    if (status === 'published' || status === 'succeeded') return 'success';
    if (status === 'failed' || status === 'needs_review') return 'danger';
    if (status === 'processing' || status === 'retrying') return 'teal';
    return 'warning';
}

function ProviderCard({ provider }: { provider: ProviderRow }) {
    const isSatusehat = provider.provider === 'satusehat';
    const isPcare = provider.provider === 'bpjs_pcare';
    const [testing, setTesting] = useState(false);

    const form = useForm({
        environment: provider.environment,
        is_enabled: provider.is_enabled,
        sandbox_simulator: provider.settings.sandbox_simulator,
        base_url: provider.settings.base_url,
        auth_url: provider.settings.auth_url,
        ppk_code: provider.settings.ppk_code,
        kd_aplikasi: provider.settings.kd_aplikasi,
        organization_id: provider.settings.organization_id,
        location_id: provider.settings.location_id,
        cons_id: '',
        secret_key: '',
        user_key: '',
        username: '',
        password: '',
        client_id: '',
        client_secret: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        form.put(route('integrations.save', provider.provider), {
            preserveScroll: true,
            onSuccess: () => {
                form.setData((prev) => ({
                    ...prev,
                    cons_id: '',
                    secret_key: '',
                    user_key: '',
                    username: '',
                    password: '',
                    client_id: '',
                    client_secret: '',
                }));
            },
        });
    };

    const runTest = () => {
        if (!provider.id) return;
        setTesting(true);
        router.post(
            route('integrations.test', provider.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setTesting(false),
            },
        );
    };

    return (
        <form onSubmit={submit} className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <h2 className="text-lg font-bold text-[#162220]">{provider.label}</h2>
                    <p className="text-[14px] text-[#465753]">{provider.description}</p>
                </div>
                <div className="flex flex-wrap gap-1.5">
                    <StatusTag tone={provider.is_enabled ? 'success' : 'neutral'}>{provider.is_enabled ? 'Aktif' : 'Nonaktif'}</StatusTag>
                    <StatusTag tone={provider.settings.sandbox_simulator ? 'teal' : 'warning'}>
                        {provider.settings.sandbox_simulator ? 'Sandbox Simulator' : provider.environment}
                    </StatusTag>
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-3 text-[13px] text-[#465753]">
                <span>
                    Kredensial tersimpan:{' '}
                    <strong className="text-[#162220]">
                        {provider.has_credentials ? `Terenkripsi (${provider.credential_hint ?? 'tersedia'})` : 'Belum diisi'}
                    </strong>
                </span>
                <span>
                    Verifikasi terakhir:{' '}
                    <strong className="text-[#162220] tabular-nums">
                        {provider.last_verified_at ? new Date(provider.last_verified_at).toLocaleString('id-ID') : 'Belum pernah diuji'}
                    </strong>
                </span>
            </div>

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div className="space-y-1.5">
                    <Label htmlFor={`${provider.provider}-env`}>Environment</Label>
                    <select
                        id={`${provider.provider}-env`}
                        value={form.data.environment}
                        onChange={(e) => form.setData('environment', e.target.value as 'sandbox' | 'production')}
                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                    >
                        <option value="sandbox">Sandbox</option>
                        <option value="production">Production</option>
                    </select>
                </div>

                <label className="flex min-h-[48px] cursor-pointer items-center gap-3 self-end rounded-[8px] border border-[#D5DFDC] px-3.5 py-2">
                    <input
                        type="checkbox"
                        checked={form.data.is_enabled}
                        onChange={(e) => form.setData('is_enabled', e.target.checked)}
                        className="size-5 accent-[#0F5C58]"
                    />
                    <span className="text-[15px] font-medium text-[#162220]">Aktifkan Integrasi</span>
                </label>

                <label className="flex min-h-[48px] cursor-pointer items-center gap-3 self-end rounded-[8px] border border-[#D5DFDC] px-3.5 py-2">
                    <input
                        type="checkbox"
                        checked={form.data.sandbox_simulator}
                        onChange={(e) => form.setData('sandbox_simulator', e.target.checked)}
                        className="size-5 accent-[#0F5C58]"
                    />
                    <span className="text-[15px] font-medium text-[#162220]">Mode Simulator Offline</span>
                </label>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                    <Label htmlFor={`${provider.provider}-base-url`}>Base URL Endpoint</Label>
                    <Input
                        id={`${provider.provider}-base-url`}
                        value={form.data.base_url}
                        onChange={(e) => form.setData('base_url', e.target.value)}
                    />
                </div>

                {isSatusehat ? (
                    <div className="space-y-1.5">
                        <Label htmlFor={`${provider.provider}-auth-url`}>OAuth2 Auth URL</Label>
                        <Input
                            id={`${provider.provider}-auth-url`}
                            value={form.data.auth_url}
                            onChange={(e) => form.setData('auth_url', e.target.value)}
                        />
                    </div>
                ) : (
                    <div className="space-y-1.5">
                        <Label htmlFor={`${provider.provider}-ppk`}>Kode PPK FKTP</Label>
                        <Input
                            id={`${provider.provider}-ppk`}
                            value={form.data.ppk_code}
                            onChange={(e) => form.setData('ppk_code', e.target.value)}
                            placeholder="Contoh: 0123B001"
                            className="tabular-nums"
                        />
                    </div>
                )}
            </div>

            {isSatusehat ? (
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-1.5">
                        <Label htmlFor={`${provider.provider}-org`}>Organization ID</Label>
                        <Input
                            id={`${provider.provider}-org`}
                            value={form.data.organization_id}
                            onChange={(e) => form.setData('organization_id', e.target.value)}
                            placeholder="Masukkan Organization ID Kemenkes"
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={`${provider.provider}-loc`}>Location ID</Label>
                        <Input
                            id={`${provider.provider}-loc`}
                            value={form.data.location_id}
                            onChange={(e) => form.setData('location_id', e.target.value)}
                            placeholder="Masukkan Location ID Poli"
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={`${provider.provider}-cid`}>Client ID (Kosongkan untuk mempertahankan)</Label>
                        <Input
                            id={`${provider.provider}-cid`}
                            type="password"
                            autoComplete="new-password"
                            value={form.data.client_id}
                            onChange={(e) => form.setData('client_id', e.target.value)}
                            placeholder={provider.has_credentials ? 'Tersimpan terenkripsi' : 'Masukkan Client ID'}
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={`${provider.provider}-csec`}>Client Secret (Kosongkan untuk mempertahankan)</Label>
                        <Input
                            id={`${provider.provider}-csec`}
                            type="password"
                            autoComplete="new-password"
                            value={form.data.client_secret}
                            onChange={(e) => form.setData('client_secret', e.target.value)}
                            placeholder={provider.has_credentials ? 'Tersimpan terenkripsi' : 'Masukkan Client Secret'}
                        />
                    </div>
                </div>
            ) : (
                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="space-y-1.5">
                        <Label htmlFor={`${provider.provider}-cons`}>Cons ID</Label>
                        <Input
                            id={`${provider.provider}-cons`}
                            type="password"
                            autoComplete="new-password"
                            value={form.data.cons_id}
                            onChange={(e) => form.setData('cons_id', e.target.value)}
                            placeholder={provider.has_credentials ? 'Tersimpan terenkripsi' : 'Opsional saat simulator'}
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={`${provider.provider}-secret`}>Secret Key</Label>
                        <Input
                            id={`${provider.provider}-secret`}
                            type="password"
                            autoComplete="new-password"
                            value={form.data.secret_key}
                            onChange={(e) => form.setData('secret_key', e.target.value)}
                            placeholder={provider.has_credentials ? 'Tersimpan terenkripsi' : 'Opsional saat simulator'}
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={`${provider.provider}-userkey`}>User Key</Label>
                        <Input
                            id={`${provider.provider}-userkey`}
                            type="password"
                            autoComplete="new-password"
                            value={form.data.user_key}
                            onChange={(e) => form.setData('user_key', e.target.value)}
                            placeholder={provider.has_credentials ? 'Tersimpan terenkripsi' : 'Opsional saat simulator'}
                        />
                    </div>

                    {isPcare && (
                        <>
                            <div className="space-y-1.5">
                                <Label htmlFor={`${provider.provider}-user`}>Username PCare</Label>
                                <Input
                                    id={`${provider.provider}-user`}
                                    value={form.data.username}
                                    onChange={(e) => form.setData('username', e.target.value)}
                                    placeholder={provider.has_credentials ? 'Tersimpan terenkripsi' : 'Opsional saat simulator'}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor={`${provider.provider}-pass`}>Password PCare</Label>
                                <Input
                                    id={`${provider.provider}-pass`}
                                    type="password"
                                    autoComplete="new-password"
                                    value={form.data.password}
                                    onChange={(e) => form.setData('password', e.target.value)}
                                    placeholder={provider.has_credentials ? 'Tersimpan terenkripsi' : 'Opsional saat simulator'}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor={`${provider.provider}-kdapp`}>Kode Aplikasi</Label>
                                <Input
                                    id={`${provider.provider}-kdapp`}
                                    value={form.data.kd_aplikasi}
                                    onChange={(e) => form.setData('kd_aplikasi', e.target.value)}
                                    className="tabular-nums"
                                />
                            </div>
                        </>
                    )}
                </div>
            )}

            <div className="flex flex-wrap gap-2 pt-1">
                <Button type="submit" size="lg" disabled={form.processing}>
                    {form.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                    <span>Simpan Konfigurasi</span>
                </Button>
                <Button type="button" variant="outline" size="lg" disabled={!provider.id || testing} onClick={runTest}>
                    {testing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                    <span>Uji Koneksi</span>
                </Button>
            </div>
        </form>
    );
}

export default function IntegrationsIndex({ providers, outboxSummary, outboxEvents, integrationLogs }: IntegrationsIndexProps) {
    const initialTab: TabKey = (() => {
        if (typeof window === 'undefined') return 'providers';
        const param = new URLSearchParams(window.location.search).get('tab');
        if (param === 'outbox' || param === 'logs') return param;
        return 'providers';
    })();

    const [activeTab, setActiveTab] = useState<TabKey>(initialTab);
    const [dispatching, setDispatching] = useState(false);

    const dispatchNow = () => {
        setDispatching(true);
        router.post(
            route('integrations.outbox.dispatch'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setDispatching(false),
            },
        );
    };

    const retryEvent = (id: string) => {
        router.post(route('integrations.outbox.retry', id), {}, { preserveScroll: true });
    };

    return (
        <ClinicShell
            title="Integrasi Eksternal"
            subtitle="Konfigurasi terenkripsi BPJS FKTP (PCare & Antrol), SATUSEHAT FHIR R4, dan antrean pengiriman outbox."
        >
            <Head title="Integrasi Eksternal" />

            <AlertBanner tone="info">
                Seluruh kredensial disimpan terenkripsi dan tidak pernah ditampilkan kembali ke browser atau log audit. Pengiriman keluar diproses
                melalui pola outbox sehingga operasional lokal tetap lancar saat internet terputus.
            </AlertBanner>

            <div className="flex flex-wrap gap-2" role="tablist" aria-label="Bagian integrasi eksternal">
                <Button type="button" role="tab" aria-selected={activeTab === 'providers'} variant={activeTab === 'providers' ? 'default' : 'outline'} onClick={() => setActiveTab('providers')}>
                    Konfigurasi Provider
                </Button>
                <Button type="button" role="tab" aria-selected={activeTab === 'outbox'} variant={activeTab === 'outbox' ? 'default' : 'outline'} onClick={() => setActiveTab('outbox')}>
                    Antrean Outbox ({outboxSummary.pending + outboxSummary.failed + outboxSummary.needs_review})
                </Button>
                <Button type="button" role="tab" aria-selected={activeTab === 'logs'} variant={activeTab === 'logs' ? 'default' : 'outline'} onClick={() => setActiveTab('logs')}>
                    Log Integrasi ({integrationLogs.length})
                </Button>
            </div>

            {activeTab === 'providers' && (
                <div className="space-y-6">
                    {providers.map((provider) => (
                        <ProviderCard key={`${provider.provider}-${provider.id ?? 'new'}`} provider={provider} />
                    ))}
                </div>
            )}

            {activeTab === 'outbox' && (
                <section className="space-y-4">
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                            <p className="text-[13px] font-medium text-[#465753]">Pending</p>
                            <p className="mt-1 text-2xl font-bold text-[#8C3F16] tabular-nums">{outboxSummary.pending}</p>
                        </div>
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                            <p className="text-[13px] font-medium text-[#465753]">Terkirim (Published)</p>
                            <p className="mt-1 text-2xl font-bold text-[#145336] tabular-nums">{outboxSummary.published}</p>
                        </div>
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                            <p className="text-[13px] font-medium text-[#465753]">Gagal Sementara</p>
                            <p className="mt-1 text-2xl font-bold text-[#912018] tabular-nums">{outboxSummary.failed}</p>
                        </div>
                        <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                            <p className="text-[13px] font-medium text-[#465753]">Perlu Tinjauan</p>
                            <p className="mt-1 text-2xl font-bold text-[#912018] tabular-nums">{outboxSummary.needs_review}</p>
                        </div>
                    </div>

                    <div className="flex justify-end">
                        <Button type="button" size="lg" disabled={dispatching} onClick={dispatchNow}>
                            <RefreshCw className={`size-4 stroke-[2] ${dispatching ? 'animate-spin' : ''}`} aria-hidden="true" />
                            <span>Jalankan Pengiriman Outbox</span>
                        </Button>
                    </div>

                    {outboxEvents.length === 0 ? (
                        <DataState
                            variant="empty"
                            title="Antrean outbox masih kosong"
                            description="Event akan otomatis masuk saat kunjungan BPJS didaftarkan atau catatan dokter (RME) disahkan ketika provider aktif."
                        />
                    ) : (
                        <>
                            <div className="hidden overflow-x-auto rounded-[12px] border border-[#D5DFDC] bg-white sm:block">
                                <table className="w-full border-collapse text-left text-[14px]">
                                    <thead>
                                        <tr className="border-b border-[#D5DFDC] bg-[#F8F9F7] font-semibold text-[#465753]">
                                            <th className="px-4 py-3">Jenis Event &amp; Kunci</th>
                                            <th className="px-4 py-3">Status</th>
                                            <th className="px-4 py-3">Percobaan</th>
                                            <th className="px-4 py-3">Keterangan</th>
                                            <th className="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-[#D5DFDC]">
                                        {outboxEvents.map((ev) => (
                                            <tr key={ev.id}>
                                                <td className="px-4 py-3">
                                                    <p className="font-semibold text-[#162220]">{ev.event_type}</p>
                                                    <p className="text-[12px] text-[#465753] tabular-nums">{ev.event_key}</p>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <StatusTag tone={statusTone(ev.status)}>{ev.status}</StatusTag>
                                                </td>
                                                <td className="px-4 py-3 tabular-nums">{ev.attempts}</td>
                                                <td className="px-4 py-3 text-[13px] text-[#465753]">{ev.last_error ?? (ev.published_at ? new Date(ev.published_at).toLocaleString('id-ID') : 'Menunggu jadwal')}</td>
                                                <td className="px-4 py-3 text-right">
                                                    {['failed', 'needs_review'].includes(ev.status) && (
                                                        <Button type="button" size="sm" variant="outline" onClick={() => retryEvent(ev.id)}>
                                                            Coba Ulang
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div className="space-y-3 sm:hidden">
                                {outboxEvents.map((ev) => (
                                    <article key={ev.id} className="space-y-2 rounded-[12px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                        <div className="flex items-start justify-between gap-2">
                                            <p className="font-bold text-[#162220]">{ev.event_type}</p>
                                            <StatusTag tone={statusTone(ev.status)}>{ev.status}</StatusTag>
                                        </div>
                                        <p className="text-[12px] break-all text-[#465753]">{ev.event_key}</p>
                                        <p className="text-[13px] text-[#465753]">Percobaan: {ev.attempts}</p>
                                        {ev.last_error && <p className="text-[13px] text-[#912018]">{ev.last_error}</p>}
                                        {['failed', 'needs_review'].includes(ev.status) && (
                                            <Button type="button" size="sm" variant="outline" className="w-full" onClick={() => retryEvent(ev.id)}>
                                                Coba Ulang
                                            </Button>
                                        )}
                                    </article>
                                ))}
                            </div>
                        </>
                    )}
                </section>
            )}

            {activeTab === 'logs' && (
                <section className="space-y-4">
                    {integrationLogs.length === 0 ? (
                        <DataState
                            variant="empty"
                            title="Belum ada log komunikasi"
                            description="Log akan terisi saat uji koneksi atau pengiriman outbox dijalankan."
                        />
                    ) : (
                        <>
                            <div className="hidden overflow-x-auto rounded-[12px] border border-[#D5DFDC] bg-white sm:block">
                                <table className="w-full border-collapse text-left text-[14px]">
                                    <thead>
                                        <tr className="border-b border-[#D5DFDC] bg-[#F8F9F7] font-semibold text-[#465753]">
                                            <th className="px-4 py-3">Waktu</th>
                                            <th className="px-4 py-3">Provider &amp; Operasi</th>
                                            <th className="px-4 py-3">Status</th>
                                            <th className="px-4 py-3">Kode</th>
                                            <th className="px-4 py-3">Referensi / Pesan</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-[#D5DFDC]">
                                        {integrationLogs.map((log) => (
                                            <tr key={log.id}>
                                                <td className="px-4 py-3 text-[13px] whitespace-nowrap tabular-nums">
                                                    {log.started_at ? new Date(log.started_at).toLocaleString('id-ID') : '-'}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <p className="font-semibold text-[#162220]">{log.provider}</p>
                                                    <p className="text-[12px] text-[#465753]">{log.operation}</p>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <StatusTag tone={statusTone(log.status)}>{log.status}</StatusTag>
                                                </td>
                                                <td className="px-4 py-3 tabular-nums">{log.response_code ?? '-'}</td>
                                                <td className="px-4 py-3 text-[13px] text-[#465753]">
                                                    {log.external_reference ?? log.error_message ?? '-'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div className="space-y-3 sm:hidden">
                                {integrationLogs.map((log) => (
                                    <article key={log.id} className="space-y-1.5 rounded-[12px] border border-[#D5DFDC] bg-white p-4 text-[14px]">
                                        <div className="flex items-start justify-between gap-2">
                                            <p className="font-bold text-[#162220]">
                                                {log.provider} | {log.operation}
                                            </p>
                                            <StatusTag tone={statusTone(log.status)}>{log.status}</StatusTag>
                                        </div>
                                        <p className="text-[12px] text-[#465753] tabular-nums">
                                            {log.started_at ? new Date(log.started_at).toLocaleString('id-ID') : '-'} | Kode: {log.response_code ?? '-'}
                                        </p>
                                        <p className="text-[13px] break-all text-[#465753]">
                                            {log.external_reference ?? log.error_message ?? '-'}
                                        </p>
                                    </article>
                                ))}
                            </div>
                        </>
                    )}
                </section>
            )}
        </ClinicShell>
    );
}
