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

interface ClinicProfile {
    id: string;
    clinic_code: string;
    name: string;
    legal_name: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    timezone: string;
    currency: string;
}

interface ServiceItem {
    id: string;
    service_code: string;
    name: string;
    category: string | null;
    description: string | null;
    default_price: number;
    is_billable: boolean;
    is_active: boolean;
}

interface PractitionerItem {
    id: string;
    user_id: string;
    user_name: string;
    username: string | null;
    practitioner_type: string;
    license_number: string | null;
    specialty: string | null;
    is_active: boolean;
}

interface AvailableUser {
    id: string;
    name: string;
    username: string | null;
}

interface HealthLogItem {
    component: string;
    status: string;
    response_time_ms: number | null;
    details: Record<string, unknown>;
    checked_at: string;
}

interface PaymentMethodItem {
    id: string;
    code: string;
    name: string;
    method_type: string;
    requires_gateway: boolean;
    is_active: boolean;
}

interface SettingsIndexProps {
    clinicProfile: ClinicProfile;
    services: ServiceItem[];
    practitioners: PractitionerItem[];
    availableUsers: AvailableUser[];
    paymentMethods?: PaymentMethodItem[];
    healthLogs: HealthLogItem[];
}

type TabKey = 'profile' | 'services' | 'practitioners' | 'health';

const PRACTITIONER_LABELS: Record<string, string> = {
    doctor: 'Dokter',
    nurse: 'Perawat',
    pharmacist: 'Apoteker / Farmasi',
    laboratory: 'Laboratorium',
    other: 'Lainnya',
};

const COMPONENT_LABELS: Record<string, string> = {
    database: 'Database MySQL Lokal',
    storage: 'Penyimpanan Privat',
    queue: 'Antrean Pekerjaan',
    cloud_payment: 'Sinkronisasi Pembayaran Cloud',
    backup: 'Backup Terenkripsi',
};

function formatRupiah(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value);
}

function healthTone(status: string): { label: string; tone: StatusTone } {
    switch (status) {
        case 'healthy':
            return { label: 'Sehat', tone: 'success' };
        case 'degraded':
            return { label: 'Perlu Tinjauan', tone: 'warning' };
        default:
            return { label: 'Gangguan', tone: 'danger' };
    }
}

export default function SettingsIndex({
    clinicProfile,
    services,
    practitioners,
    availableUsers,
    paymentMethods = [],
    healthLogs,
}: SettingsIndexProps) {
    const initialTab = (() => {
        if (typeof window === 'undefined') return 'profile';
        const param = new URLSearchParams(window.location.search).get('tab');
        if (param === 'services' || param === 'practitioners' || param === 'health') return param;
        return 'profile';
    })();

    const [activeTab, setActiveTab] = useState<TabKey>(initialTab);
    const [editingService, setEditingService] = useState<ServiceItem | null>(null);
    const [editingPractitioner, setEditingPractitioner] = useState<PractitionerItem | null>(null);
    const [runningHealth, setRunningHealth] = useState(false);
    const [togglingMethodId, setTogglingMethodId] = useState<string | null>(null);

    const togglePaymentMethod = (methodId: string) => {
        setTogglingMethodId(methodId);
        router.patch(
            route('clinic.payment-methods.toggle', methodId),
            {},
            {
                preserveScroll: true,
                onFinish: () => setTogglingMethodId(null),
            },
        );
    };

    const profileForm = useForm({
        name: clinicProfile.name,
        legal_name: clinicProfile.legal_name ?? '',
        address: clinicProfile.address ?? '',
        phone: clinicProfile.phone ?? '',
        email: clinicProfile.email ?? '',
        timezone: clinicProfile.timezone,
    });

    const serviceForm = useForm({
        service_code: '',
        name: '',
        category: 'Konsultasi',
        description: '',
        default_price: '0',
        is_billable: true as boolean,
        is_active: true as boolean,
    });

    const practitionerForm = useForm({
        user_id: availableUsers[0]?.id ?? '',
        practitioner_type: 'doctor',
        license_number: '',
        specialty: '',
        is_active: true as boolean,
    });

    const submitProfile: FormEventHandler = (event) => {
        event.preventDefault();
        profileForm.put(route('clinic.profile.update'), { preserveScroll: true });
    };

    const resetServiceForm = () => {
        setEditingService(null);
        serviceForm.clearErrors();
        serviceForm.setData({
            service_code: '',
            name: '',
            category: 'Konsultasi',
            description: '',
            default_price: '0',
            is_billable: true,
            is_active: true,
        });
    };

    const editService = (item: ServiceItem) => {
        setEditingService(item);
        serviceForm.clearErrors();
        serviceForm.setData({
            service_code: item.service_code,
            name: item.name,
            category: item.category ?? '',
            description: item.description ?? '',
            default_price: String(Math.round(item.default_price)),
            is_billable: item.is_billable,
            is_active: item.is_active,
        });
    };

    const submitService: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: resetServiceForm };

        if (editingService) {
            serviceForm.put(route('clinic.services.update', editingService.id), options);
            return;
        }

        serviceForm.post(route('clinic.services.store'), options);
    };

    const resetPractitionerForm = () => {
        setEditingPractitioner(null);
        practitionerForm.clearErrors();
        practitionerForm.setData({
            user_id: availableUsers[0]?.id ?? '',
            practitioner_type: 'doctor',
            license_number: '',
            specialty: '',
            is_active: true,
        });
    };

    const editPractitioner = (item: PractitionerItem) => {
        setEditingPractitioner(item);
        practitionerForm.clearErrors();
        practitionerForm.setData({
            user_id: item.user_id,
            practitioner_type: item.practitioner_type,
            license_number: item.license_number ?? '',
            specialty: item.specialty ?? '',
            is_active: item.is_active,
        });
    };

    const submitPractitioner: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: resetPractitionerForm };

        if (editingPractitioner) {
            practitionerForm.put(route('clinic.practitioners.update', editingPractitioner.id), options);
            return;
        }

        practitionerForm.post(route('clinic.practitioners.store'), options);
    };

    const runHealthCheck = () => {
        setRunningHealth(true);
        router.post(
            route('clinic.health.run'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setRunningHealth(false),
            },
        );
    };

    const tabs: Array<{ key: TabKey; label: string }> = [
        { key: 'profile', label: 'Profil Klinik' },
        { key: 'services', label: 'Layanan & Tarif' },
        { key: 'practitioners', label: 'Tenaga Kesehatan' },
        { key: 'health', label: 'Kesehatan Server' },
    ];

    return (
        <ClinicShell
            title="Pengaturan Klinik"
            subtitle="Kelola identitas klinik, katalog tarif layanan rawat jalan, tenaga kesehatan, dan pemantauan server lokal."
        >
            <Head title="Pengaturan Klinik" />

            <div className="flex flex-wrap gap-2" role="tablist" aria-label="Bagian pengaturan klinik">
                {tabs.map((tab) => (
                    <Button
                        key={tab.key}
                        type="button"
                        role="tab"
                        aria-selected={activeTab === tab.key}
                        variant={activeTab === tab.key ? 'default' : 'outline'}
                        onClick={() => setActiveTab(tab.key)}
                    >
                        {tab.label}
                    </Button>
                ))}
            </div>

            {activeTab === 'profile' && (
                <div className="max-w-3xl rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                    <div className="mb-5 space-y-1">
                        <h2 className="text-lg font-bold text-[#162220]">Identitas Resmi Klinik</h2>
                        <p className="text-[14px] text-[#465753]">
                            Kode klinik: <span className="tabular-nums font-semibold text-[#162220]">{clinicProfile.clinic_code}</span>
                        </p>
                    </div>

                    <form onSubmit={submitProfile} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="clinic-name">Nama Klinik</Label>
                                <Input
                                    id="clinic-name"
                                    value={profileForm.data.name}
                                    onChange={(event) => profileForm.setData('name', event.target.value)}
                                    placeholder="Masukkan nama klinik"
                                    required
                                />
                                {profileForm.errors.name && <p className="text-[14px] font-medium text-[#912018]">{profileForm.errors.name}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="clinic-legal">Nama Badan Hukum (Opsional)</Label>
                                <Input
                                    id="clinic-legal"
                                    value={profileForm.data.legal_name}
                                    onChange={(event) => profileForm.setData('legal_name', event.target.value)}
                                    placeholder="Masukkan nama badan hukum"
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="clinic-address">Alamat Lengkap</Label>
                            <Input
                                id="clinic-address"
                                value={profileForm.data.address}
                                onChange={(event) => profileForm.setData('address', event.target.value)}
                                placeholder="Masukkan alamat klinik"
                            />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="clinic-phone">Nomor Telepon</Label>
                                <Input
                                    id="clinic-phone"
                                    value={profileForm.data.phone}
                                    onChange={(event) => profileForm.setData('phone', event.target.value)}
                                    placeholder="Masukkan telepon klinik"
                                    className="tabular-nums"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="clinic-email">Email Klinik</Label>
                                <Input
                                    id="clinic-email"
                                    type="email"
                                    value={profileForm.data.email}
                                    onChange={(event) => profileForm.setData('email', event.target.value)}
                                    placeholder="admin@domain-klinik.local"
                                />
                                {profileForm.errors.email && <p className="text-[14px] font-medium text-[#912018]">{profileForm.errors.email}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="clinic-tz">Zona Waktu</Label>
                                <select
                                    id="clinic-tz"
                                    value={profileForm.data.timezone}
                                    onChange={(event) => profileForm.setData('timezone', event.target.value)}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                >
                                    <option value="Asia/Jakarta">WIB (Asia/Jakarta)</option>
                                    <option value="Asia/Makassar">WITA (Asia/Makassar)</option>
                                    <option value="Asia/Jayapura">WIT (Asia/Jayapura)</option>
                                </select>
                            </div>
                        </div>

                        <Button type="submit" size="lg" disabled={profileForm.processing}>
                            {profileForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                            <span>Simpan Profil Klinik</span>
                        </Button>
                    </form>

                    {paymentMethods.length > 0 && (
                        <div className="mt-6 space-y-3 border-t border-[#D5DFDC] pt-6">
                            <div>
                                <h3 className="text-base font-bold text-[#162220]">Metode Pembayaran Klinik</h3>
                                <p className="text-[14px] text-[#465753]">
                                    Tunai wajib selalu aktif sebagai cadangan mode offline. Nonaktifkan QRIS bila klinik sedang beroperasi tanpa
                                    gateway cloud.
                                </p>
                            </div>
                            <div className="space-y-2.5">
                                {paymentMethods.map((method) => (
                                    <div
                                        key={method.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-3"
                                    >
                                        <div>
                                            <p className="font-semibold text-[#162220]">
                                                {method.name} <span className="text-[13px] font-normal text-[#465753]">({method.code})</span>
                                            </p>
                                            <p className="text-[13px] text-[#465753]">
                                                {method.requires_gateway ? 'Terhubung ke Cloud Payment' : 'Metode lokal langsung'}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <StatusTag tone={method.is_active ? 'success' : 'neutral'}>
                                                {method.is_active ? 'Aktif' : 'Nonaktif'}
                                            </StatusTag>
                                            {method.code !== 'CASH' && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={togglingMethodId === method.id}
                                                    onClick={() => togglePaymentMethod(method.id)}
                                                >
                                                    {method.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            )}

            {activeTab === 'services' && (
                <div className="grid gap-6 lg:grid-cols-[62fr_38fr]">
                    <section className="min-w-0 space-y-3">
                        {services.length === 0 ? (
                            <DataState
                                variant="empty"
                                title="Belum ada layanan terdaftar"
                                description="Tambahkan layanan konsultasi atau tindakan melalui formulir di samping agar dapat dipilih saat pendaftaran."
                            />
                        ) : (
                            <>
                                <div className="hidden overflow-x-auto rounded-[12px] border border-[#D5DFDC] bg-white sm:block">
                                    <table className="w-full border-collapse text-left text-[15px]">
                                        <thead>
                                            <tr className="border-b border-[#D5DFDC] bg-[#F8F9F7] text-[14px] font-semibold text-[#465753]">
                                                <th className="px-4 py-3.5">Kode &amp; Layanan</th>
                                                <th className="px-4 py-3.5">Kategori</th>
                                                <th className="px-4 py-3.5 text-right">Tarif Default</th>
                                                <th className="px-4 py-3.5">Status</th>
                                                <th className="px-4 py-3.5 text-right">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-[#D5DFDC]">
                                            {services.map((item) => (
                                                <tr key={item.id} className={editingService?.id === item.id ? 'bg-[#E7F1EF]/60' : 'hover:bg-[#F8F9F7]'}>
                                                    <td className="px-4 py-3.5">
                                                        <p className="font-semibold text-[#162220]">{item.name}</p>
                                                        <p className="tabular-nums text-[13px] text-[#465753]">{item.service_code}</p>
                                                    </td>
                                                    <td className="px-4 py-3.5 text-[#465753]">{item.category ?? 'Umum'}</td>
                                                    <td className="tabular-nums px-4 py-3.5 text-right font-semibold text-[#162220]">
                                                        {formatRupiah(item.default_price)}
                                                    </td>
                                                    <td className="px-4 py-3.5">
                                                        <StatusTag tone={item.is_active ? 'success' : 'neutral'}>
                                                            {item.is_active ? 'Aktif' : 'Nonaktif'}
                                                        </StatusTag>
                                                    </td>
                                                    <td className="px-4 py-3.5 text-right">
                                                        <Button type="button" variant="outline" size="sm" onClick={() => editService(item)}>
                                                            Ubah
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="space-y-3 sm:hidden">
                                    {services.map((item) => (
                                        <article key={item.id} className="space-y-2.5 rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <p className="text-base font-bold text-[#162220]">{item.name}</p>
                                                    <p className="tabular-nums text-[13px] text-[#465753]">
                                                        {item.service_code} | {item.category ?? 'Umum'}
                                                    </p>
                                                </div>
                                                <StatusTag tone={item.is_active ? 'success' : 'neutral'}>
                                                    {item.is_active ? 'Aktif' : 'Nonaktif'}
                                                </StatusTag>
                                            </div>
                                            <p className="tabular-nums text-base font-semibold text-[#0F5C58]">{formatRupiah(item.default_price)}</p>
                                            <Button type="button" variant="outline" className="w-full" onClick={() => editService(item)}>
                                                Ubah Layanan
                                            </Button>
                                        </article>
                                    ))}
                                </div>
                            </>
                        )}
                    </section>

                    <aside className="order-first rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6 lg:order-last">
                        <div className="mb-4 flex items-start justify-between gap-2">
                            <h2 className="text-lg font-bold text-[#162220]">{editingService ? 'Ubah Layanan' : 'Tambah Layanan Baru'}</h2>
                            {editingService && (
                                <Button type="button" variant="outline" size="sm" onClick={resetServiceForm}>
                                    Batal
                                </Button>
                            )}
                        </div>

                        <form onSubmit={submitService} className="space-y-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="srv-code">Kode Layanan</Label>
                                <Input
                                    id="srv-code"
                                    value={serviceForm.data.service_code}
                                    onChange={(event) => serviceForm.setData('service_code', event.target.value)}
                                    placeholder="Contoh: SRV-UMUM"
                                    required
                                />
                                {serviceForm.errors.service_code && (
                                    <p className="text-[14px] font-medium text-[#912018]">{serviceForm.errors.service_code}</p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="srv-name">Nama Layanan</Label>
                                <Input
                                    id="srv-name"
                                    value={serviceForm.data.name}
                                    onChange={(event) => serviceForm.setData('name', event.target.value)}
                                    placeholder="Masukkan nama layanan"
                                    required
                                />
                                {serviceForm.errors.name && <p className="text-[14px] font-medium text-[#912018]">{serviceForm.errors.name}</p>}
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="srv-category">Kategori</Label>
                                    <Input
                                        id="srv-category"
                                        value={serviceForm.data.category}
                                        onChange={(event) => serviceForm.setData('category', event.target.value)}
                                        placeholder="Konsultasi / Tindakan"
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="srv-price">Tarif Default (Rp)</Label>
                                    <Input
                                        id="srv-price"
                                        type="number"
                                        min="0"
                                        step="100"
                                        value={serviceForm.data.default_price}
                                        onChange={(event) => serviceForm.setData('default_price', event.target.value)}
                                        className="tabular-nums"
                                        required
                                    />
                                    {serviceForm.errors.default_price && (
                                        <p className="text-[14px] font-medium text-[#912018]">{serviceForm.errors.default_price}</p>
                                    )}
                                </div>
                            </div>

                            <label className="flex min-h-[44px] cursor-pointer items-center gap-3 text-[15px]">
                                <input
                                    type="checkbox"
                                    checked={serviceForm.data.is_billable}
                                    onChange={(event) => serviceForm.setData('is_billable', event.target.checked)}
                                    className="h-5 w-5 rounded accent-[#0F5C58]"
                                />
                                <span>Dapat ditagihkan pada invoice</span>
                            </label>

                            <label className="flex min-h-[44px] cursor-pointer items-center gap-3 text-[15px]">
                                <input
                                    type="checkbox"
                                    checked={serviceForm.data.is_active}
                                    onChange={(event) => serviceForm.setData('is_active', event.target.checked)}
                                    className="h-5 w-5 rounded accent-[#0F5C58]"
                                />
                                <span>Status layanan aktif</span>
                            </label>

                            <Button type="submit" size="lg" className="w-full" disabled={serviceForm.processing}>
                                {editingService ? 'Simpan Perubahan Layanan' : 'Tambahkan Layanan'}
                            </Button>
                        </form>
                    </aside>
                </div>
            )}

            {activeTab === 'practitioners' && (
                <div className="grid gap-6 lg:grid-cols-[62fr_38fr]">
                    <section className="min-w-0 space-y-3">
                        {practitioners.length === 0 ? (
                            <DataState
                                variant="empty"
                                title="Belum ada tenaga kesehatan terhubung"
                                description="Daftarkan akun dokter atau perawat ke tabel tenaga kesehatan agar dapat dipilih pada jadwal praktik dan kunjungan."
                            />
                        ) : (
                            <div className="space-y-3">
                                {practitioners.map((item) => (
                                    <article
                                        key={item.id}
                                        className="flex flex-col gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="text-base font-bold text-[#162220]">{item.user_name}</h3>
                                                <StatusTag tone={item.is_active ? 'success' : 'neutral'}>
                                                    {item.is_active ? 'Aktif' : 'Nonaktif'}
                                                </StatusTag>
                                            </div>
                                            <p className="mt-1 text-[14px] text-[#465753]">
                                                {PRACTITIONER_LABELS[item.practitioner_type] ?? item.practitioner_type}
                                                {item.specialty ? ` | ${item.specialty}` : ''}
                                                {item.license_number ? ` | STR/SIP: ${item.license_number}` : ''}
                                            </p>
                                        </div>
                                        <Button type="button" variant="outline" size="sm" onClick={() => editPractitioner(item)}>
                                            Ubah
                                        </Button>
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>

                    <aside className="order-first rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6 lg:order-last">
                        <div className="mb-4 flex items-start justify-between gap-2">
                            <h2 className="text-lg font-bold text-[#162220]">
                                {editingPractitioner ? 'Ubah Tenaga Kesehatan' : 'Daftarkan Tenaga Kesehatan'}
                            </h2>
                            {editingPractitioner && (
                                <Button type="button" variant="outline" size="sm" onClick={resetPractitionerForm}>
                                    Batal
                                </Button>
                            )}
                        </div>

                        {!editingPractitioner && availableUsers.length === 0 ? (
                            <AlertBanner tone="info">
                                Seluruh akun staf aktif sudah terhubung sebagai tenaga kesehatan. Tambahkan akun staf baru melalui menu Pengguna &amp;
                                Peran.
                            </AlertBanner>
                        ) : (
                            <form onSubmit={submitPractitioner} className="space-y-4">
                                {!editingPractitioner && (
                                    <div className="space-y-1.5">
                                        <Label htmlFor="pr-user">Akun Staf</Label>
                                        <select
                                            id="pr-user"
                                            value={practitionerForm.data.user_id}
                                            onChange={(event) => practitionerForm.setData('user_id', event.target.value)}
                                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                            required
                                        >
                                            {availableUsers.map((user) => (
                                                <option key={user.id} value={user.id}>
                                                    {user.name} {user.username ? `(@${user.username})` : ''}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}

                                <div className="space-y-1.5">
                                    <Label htmlFor="pr-type">Jenis Tenaga Kesehatan</Label>
                                    <select
                                        id="pr-type"
                                        value={practitionerForm.data.practitioner_type}
                                        onChange={(event) => practitionerForm.setData('practitioner_type', event.target.value)}
                                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    >
                                        <option value="doctor">Dokter</option>
                                        <option value="nurse">Perawat</option>
                                        <option value="pharmacist">Apoteker / Farmasi</option>
                                        <option value="laboratory">Laboratorium</option>
                                        <option value="other">Lainnya</option>
                                    </select>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="pr-spec">Spesialisasi / Unit</Label>
                                    <Input
                                        id="pr-spec"
                                        value={practitionerForm.data.specialty}
                                        onChange={(event) => practitionerForm.setData('specialty', event.target.value)}
                                        placeholder="Contoh: Dokter Umum / Gigi"
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="pr-license">Nomor STR / SIP (Opsional)</Label>
                                    <Input
                                        id="pr-license"
                                        value={practitionerForm.data.license_number}
                                        onChange={(event) => practitionerForm.setData('license_number', event.target.value)}
                                        placeholder="Masukkan nomor izin praktik"
                                        className="tabular-nums"
                                    />
                                </div>

                                <label className="flex min-h-[44px] cursor-pointer items-center gap-3 text-[15px]">
                                    <input
                                        type="checkbox"
                                        checked={practitionerForm.data.is_active}
                                        onChange={(event) => practitionerForm.setData('is_active', event.target.checked)}
                                        className="h-5 w-5 rounded accent-[#0F5C58]"
                                    />
                                    <span>Aktif melayani</span>
                                </label>

                                <Button type="submit" size="lg" className="w-full" disabled={practitionerForm.processing}>
                                    {editingPractitioner ? 'Simpan Perubahan' : 'Daftarkan Tenaga Kesehatan'}
                                </Button>
                            </form>
                        )}
                    </aside>
                </div>
            )}

            {activeTab === 'health' && (
                <div className="space-y-4">
                    <div className="flex flex-col gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="text-lg font-bold text-[#162220]">Pemeriksaan Kesehatan Server Lokal</h2>
                            <p className="text-[14px] text-[#465753]">
                                Menguji koneksi database MySQL lokal, penyimpanan privat, dan tabel antrean pekerjaan secara langsung.
                            </p>
                        </div>
                        <Button type="button" size="lg" disabled={runningHealth} onClick={runHealthCheck}>
                            {runningHealth ? (
                                <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />
                            ) : (
                                <RefreshCw className="size-4 stroke-[2]" aria-hidden="true" />
                            )}
                            <span>Jalankan Pemeriksaan Kesehatan</span>
                        </Button>
                    </div>

                    {healthLogs.length === 0 ? (
                        <DataState
                            variant="empty"
                            title="Belum ada riwayat pemeriksaan kesehatan"
                            description="Klik tombol pemeriksaan di atas untuk merekam kondisi awal server lokal ke tabel log append-only."
                            actionLabel="Jalankan Pemeriksaan Kesehatan"
                            onAction={runHealthCheck}
                        />
                    ) : (
                        <div className="space-y-3">
                            {healthLogs.map((log, index) => {
                                const meta = healthTone(log.status);
                                return (
                                    <article
                                        key={`${log.component}-${log.checked_at}-${index}`}
                                        className="flex flex-col gap-2 rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="text-base font-semibold text-[#162220]">
                                                    {COMPONENT_LABELS[log.component] ?? log.component}
                                                </h3>
                                                <StatusTag tone={meta.tone}>{meta.label}</StatusTag>
                                            </div>
                                            <p className="mt-0.5 text-[14px] text-[#465753]">
                                                {typeof log.details?.message === 'string' ? log.details.message : 'Pemeriksaan selesai.'}
                                            </p>
                                        </div>
                                        <div className="tabular-nums text-[14px] text-[#465753] sm:text-right">
                                            <p className="font-semibold text-[#162220]">{log.response_time_ms ?? 0} ms</p>
                                            <p>{new Date(log.checked_at).toLocaleString('id-ID')}</p>
                                        </div>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}
        </ClinicShell>
    );
}
