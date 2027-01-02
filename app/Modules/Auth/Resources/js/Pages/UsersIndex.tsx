import { AlertBanner } from '@/components/clinic/AlertBanner';
import { DataState } from '@/components/clinic/DataState';
import { StatusTag, type StatusTone } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { type RoleSummary, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Loader2, Search, X } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface ManagedUser {
    id: string;
    name: string;
    username: string | null;
    email: string | null;
    phone: string | null;
    status: 'active' | 'inactive' | 'suspended';
    mfa_enabled: boolean;
    last_login_at: string | null;
    role: RoleSummary | null;
}

interface UsersIndexProps {
    users: ManagedUser[];
    roles: RoleSummary[];
    filters: {
        search: string;
        status: string;
    };
}

function userStatusMeta(status: ManagedUser['status']): { label: string; tone: StatusTone } {
    switch (status) {
        case 'active':
            return { label: 'Aktif', tone: 'success' };
        case 'suspended':
            return { label: 'Ditangguhkan', tone: 'warning' };
        default:
            return { label: 'Nonaktif', tone: 'neutral' };
    }
}

export default function UsersIndex({ users, roles, filters }: UsersIndexProps) {
    const { props } = usePage<SharedData>();
    const currentUserId = props.auth.user?.id;

    const [searchText, setSearchText] = useState(filters.search);
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const [isFiltering, setIsFiltering] = useState(false);
    const [filterError, setFilterError] = useState<string | null>(null);
    const [editingUser, setEditingUser] = useState<ManagedUser | null>(null);
    const [showPassword, setShowPassword] = useState(false);
    const [statusModalUser, setStatusModalUser] = useState<ManagedUser | null>(null);
    const [statusReason, setStatusReason] = useState('');
    const [statusSubmitting, setStatusSubmitting] = useState(false);
    const [resetMfaUser, setResetMfaUser] = useState<ManagedUser | null>(null);
    const [resetMfaReason, setResetMfaReason] = useState('');
    const [resetMfaSubmitting, setResetMfaSubmitting] = useState(false);

    const form = useForm({
        name: '',
        username: '',
        email: '',
        phone: '',
        password: '',
        role_id: roles[0]?.id ?? '',
    });

    useEffect(() => {
        if (!statusModalUser && !resetMfaUser) return;

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setStatusModalUser(null);
                setResetMfaUser(null);
            }
        };

        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [statusModalUser, resetMfaUser]);

    const applyFilters = (nextSearch: string, nextStatus: string) => {
        setIsFiltering(true);
        setFilterError(null);

        router.get(
            route('auth.users.index'),
            {
                search: nextSearch || undefined,
                status: nextStatus !== 'all' ? nextStatus : undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onError: () => setFilterError('Gagal memuat daftar pengguna dari server lokal. Periksa koneksi jaringan LAN.'),
                onFinish: () => setIsFiltering(false),
            },
        );
    };

    const handleSearchSubmit: FormEventHandler = (event) => {
        event.preventDefault();
        applyFilters(searchText, statusFilter);
    };

    const startCreate = () => {
        setEditingUser(null);
        setShowPassword(false);
        form.clearErrors();
        form.setData({
            name: '',
            username: '',
            email: '',
            phone: '',
            password: '',
            role_id: roles[0]?.id ?? '',
        });
    };

    const startEdit = (target: ManagedUser) => {
        setEditingUser(target);
        setShowPassword(false);
        form.clearErrors();
        form.setData({
            name: target.name,
            username: target.username ?? '',
            email: target.email ?? '',
            phone: target.phone ?? '',
            password: '',
            role_id: target.role?.id ?? roles[0]?.id ?? '',
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    const submitUserForm: FormEventHandler = (event) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                startCreate();
            },
        };

        if (editingUser) {
            form.put(route('auth.users.update', editingUser.id), options);
            return;
        }

        form.post(route('auth.users.store'), options);
    };

    const confirmStatusChange = () => {
        if (!statusModalUser) return;

        const nextStatus = statusModalUser.status === 'active' ? 'inactive' : 'active';
        setStatusSubmitting(true);

        router.patch(
            route('auth.users.status', statusModalUser.id),
            {
                status: nextStatus,
                reason: statusReason.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setStatusModalUser(null);
                    setStatusReason('');
                },
                onFinish: () => setStatusSubmitting(false),
            },
        );
    };

    const confirmResetMfa = () => {
        if (!resetMfaUser || resetMfaReason.trim().length < 5) return;
        setResetMfaSubmitting(true);

        router.post(
            route('auth.users.reset-mfa', resetMfaUser.id),
            { reason: resetMfaReason.trim() },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setResetMfaUser(null);
                    setResetMfaReason('');
                },
                onFinish: () => setResetMfaSubmitting(false),
            },
        );
    };

    return (
        <ClinicShell
            title="Pengguna & Peran"
            subtitle="Satu akun staf ditetapkan tepat satu peran aktif. Penonaktifan tidak menghapus riwayat aktivitas audit."
            actions={
                editingUser ? (
                    <Button type="button" variant="outline" onClick={startCreate}>
                        Tambah Akun Baru
                    </Button>
                ) : undefined
            }
        >
            <Head title="Pengguna & Peran" />

            <div className="grid gap-6 lg:grid-cols-[65fr_35fr]">
                {/* Left column: Search + user list (Desktop 65%) */}
                <section className="min-w-0 space-y-4">
                    <form onSubmit={handleSearchSubmit} className="rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:p-5">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                            <div className="min-w-0 flex-1 space-y-2">
                                <Label htmlFor="user-search">Cari Pengguna</Label>
                                <div className="relative">
                                    <Search
                                        className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 stroke-[2] text-[#465753]"
                                        aria-hidden="true"
                                    />
                                    <Input
                                        id="user-search"
                                        type="search"
                                        value={searchText}
                                        onChange={(event) => setSearchText(event.target.value)}
                                        placeholder="Cari nama, nama pengguna, atau email"
                                        className="pl-10"
                                    />
                                </div>
                            </div>

                            <div className="space-y-2 sm:w-44">
                                <Label htmlFor="status-filter">Filter Status</Label>
                                <select
                                    id="status-filter"
                                    value={statusFilter}
                                    onChange={(event) => {
                                        setStatusFilter(event.target.value);
                                        applyFilters(searchText, event.target.value);
                                    }}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220] focus-visible:border-[#0F5C58] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0F5C58]"
                                >
                                    <option value="all">Semua Status</option>
                                    <option value="active">Aktif</option>
                                    <option value="inactive">Nonaktif</option>
                                    <option value="suspended">Ditangguhkan</option>
                                </select>
                            </div>

                            <Button type="submit" variant="secondary" size="lg" disabled={isFiltering}>
                                Terapkan Filter
                            </Button>
                        </div>
                    </form>

                    {filterError && (
                        <DataState
                            variant="error"
                            title="Gagal Memuat Daftar Pengguna"
                            description={filterError}
                            actionLabel="Coba Muat Ulang"
                            onAction={() => applyFilters(searchText, statusFilter)}
                        />
                    )}

                    {isFiltering && (
                        <DataState
                            variant="loading"
                            title="Memuat data pengguna..."
                            description="Mengambil daftar akun staf dan peran aktif dari server lokal."
                        />
                    )}

                    {!isFiltering && !filterError && users.length === 0 && (
                        <DataState
                            variant="empty"
                            title="Tidak ada pengguna yang cocok"
                            description="Filter pencarian saat ini tidak menemukan akun staf. Reset filter untuk menampilkan seluruh akun klinik."
                            actionLabel="Reset Filter"
                            onAction={() => {
                                setSearchText('');
                                setStatusFilter('all');
                                applyFilters('', 'all');
                            }}
                        />
                    )}

                    {!isFiltering && !filterError && users.length > 0 && (
                        <>
                            {/* Tablet & Desktop Table */}
                            <div className="hidden overflow-x-auto rounded-[12px] border border-[#D5DFDC] bg-white sm:block">
                                <table className="w-full border-collapse text-left text-[15px]">
                                    <thead>
                                        <tr className="border-b border-[#D5DFDC] bg-[#F8F9F7] text-[14px] font-semibold text-[#465753]">
                                            <th className="px-4 py-3.5">Nama &amp; Identitas Masuk</th>
                                            <th className="px-4 py-3.5">Peran</th>
                                            <th className="px-4 py-3.5">Status</th>
                                            <th className="px-4 py-3.5 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-[#D5DFDC]">
                                        {users.map((item) => {
                                            const statusMeta = userStatusMeta(item.status);
                                            const isSelf = item.id === currentUserId;
                                            const isSelected = editingUser?.id === item.id;

                                            return (
                                                <tr key={item.id} className={isSelected ? 'bg-[#E7F1EF]/60' : 'hover:bg-[#F8F9F7]'}>
                                                    <td className="px-4 py-3.5 align-top">
                                                        <p className="font-semibold text-[#162220]">{item.name}</p>
                                                        <p className="text-[14px] text-[#465753]">
                                                            {item.username ? `@${item.username}` : 'Tanpa username'}
                                                            {item.email ? ` | ${item.email}` : ''}
                                                        </p>
                                                    </td>
                                                    <td className="px-4 py-3.5 align-top">
                                                        <span className="font-medium text-[#162220]">{item.role?.name ?? 'Belum ada peran'}</span>
                                                    </td>
                                                    <td className="px-4 py-3.5 align-top">
                                                        <div className="flex flex-wrap gap-1.5">
                                                            <StatusTag tone={statusMeta.tone}>{statusMeta.label}</StatusTag>
                                                            {item.mfa_enabled && <StatusTag tone="teal">MFA Aktif</StatusTag>}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3.5 text-right align-top">
                                                        <div className="flex flex-wrap justify-end gap-2">
                                                            <Button type="button" variant="outline" size="sm" onClick={() => startEdit(item)}>
                                                                Ubah
                                                            </Button>
                                                            {item.mfa_enabled && (
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    onClick={() => {
                                                                        setResetMfaReason('');
                                                                        setResetMfaUser(item);
                                                                    }}
                                                                >
                                                                    Reset MFA
                                                                </Button>
                                                            )}
                                                            {!isSelf && (
                                                                <Button
                                                                    type="button"
                                                                    variant={item.status === 'active' ? 'outline' : 'secondary'}
                                                                    size="sm"
                                                                    onClick={() => {
                                                                        setStatusReason('');
                                                                        setStatusModalUser(item);
                                                                    }}
                                                                >
                                                                    {item.status === 'active' ? 'Nonaktifkan' : 'Aktifkan'}
                                                                </Button>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Mobile 1-column card stack (< 640px) */}
                            <div className="space-y-3 sm:hidden">
                                {users.map((item) => {
                                    const statusMeta = userStatusMeta(item.status);
                                    const isSelf = item.id === currentUserId;

                                    return (
                                        <article key={item.id} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="min-w-0">
                                                    <h3 className="truncate text-base font-bold text-[#162220]">{item.name}</h3>
                                                    <p className="text-[14px] text-[#465753]">{item.role?.name ?? 'Belum ada peran'}</p>
                                                </div>
                                                <div className="flex flex-wrap justify-end gap-1.5">
                                                    <StatusTag tone={statusMeta.tone}>{statusMeta.label}</StatusTag>
                                                    {item.mfa_enabled && <StatusTag tone="teal">MFA Aktif</StatusTag>}
                                                </div>
                                            </div>

                                            <div className="space-y-0.5 text-[14px] text-[#465753]">
                                                <p>Username: {item.username ?? 'Tidak diisi'}</p>
                                                <p className="break-all">Email: {item.email ?? 'Tidak diisi'}</p>
                                            </div>

                                            <div className="flex flex-wrap gap-2 pt-1">
                                                <Button type="button" variant="outline" className="flex-1" onClick={() => startEdit(item)}>
                                                    Ubah
                                                </Button>
                                                {item.mfa_enabled && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        className="flex-1"
                                                        onClick={() => {
                                                            setResetMfaReason('');
                                                            setResetMfaUser(item);
                                                        }}
                                                    >
                                                        Reset MFA
                                                    </Button>
                                                )}
                                                {!isSelf && (
                                                    <Button
                                                        type="button"
                                                        variant={item.status === 'active' ? 'outline' : 'secondary'}
                                                        className="flex-1"
                                                        onClick={() => {
                                                            setStatusReason('');
                                                            setStatusModalUser(item);
                                                        }}
                                                    >
                                                        {item.status === 'active' ? 'Nonaktifkan' : 'Aktifkan'}
                                                    </Button>
                                                )}
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>
                        </>
                    )}
                </section>

                {/* Right column: Create / Edit form panel (Desktop 35%) */}
                <aside className="order-first lg:order-last">
                    <div className="rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <div className="mb-5 flex items-start justify-between gap-3">
                            <div>
                                <h2 className="text-lg font-bold text-[#162220]">
                                    {editingUser ? 'Ubah Akun Staf' : 'Tambah Akun Staf'}
                                </h2>
                                <p className="mt-0.5 text-[14px] text-[#465753]">
                                    {editingUser
                                        ? 'Kosongkan kata sandi bila tidak ingin menggantinya.'
                                        : 'Isi minimal nama pengguna atau email untuk masuk.'}
                                </p>
                            </div>
                            {editingUser && (
                                <Button type="button" variant="outline" size="sm" onClick={startCreate}>
                                    Batal
                                </Button>
                            )}
                        </div>

                        <form onSubmit={submitUserForm} className="space-y-4" noValidate>
                            <div className="space-y-1.5">
                                <Label htmlFor="form-name">Nama Lengkap</Label>
                                <Input
                                    id="form-name"
                                    value={form.data.name}
                                    onChange={(event) => form.setData('name', event.target.value)}
                                    placeholder="Masukkan nama lengkap staf"
                                    required
                                />
                                {form.errors.name && <p className="text-[14px] font-medium text-[#912018]">{form.errors.name}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="form-username">Nama Pengguna</Label>
                                <Input
                                    id="form-username"
                                    value={form.data.username}
                                    onChange={(event) => form.setData('username', event.target.value)}
                                    placeholder="Contoh: admin_pagi"
                                />
                                {form.errors.username && <p className="text-[14px] font-medium text-[#912018]">{form.errors.username}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="form-email">Email</Label>
                                <Input
                                    id="form-email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(event) => form.setData('email', event.target.value)}
                                    placeholder="nama@domain-klinik.local"
                                />
                                {form.errors.email && <p className="text-[14px] font-medium text-[#912018]">{form.errors.email}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="form-phone">Nomor Telepon (Opsional)</Label>
                                <Input
                                    id="form-phone"
                                    type="tel"
                                    value={form.data.phone}
                                    onChange={(event) => form.setData('phone', event.target.value)}
                                    placeholder="Masukkan nomor telepon aktif"
                                    className="tabular-nums"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="form-role">Peran Akun (Satu Peran)</Label>
                                <select
                                    id="form-role"
                                    value={form.data.role_id}
                                    onChange={(event) => form.setData('role_id', event.target.value)}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220] focus-visible:border-[#0F5C58] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0F5C58]"
                                    required
                                >
                                    {roles.map((role) => (
                                        <option key={role.id} value={role.id}>
                                            {role.name}
                                        </option>
                                    ))}
                                </select>
                                {form.errors.role_id && <p className="text-[14px] font-medium text-[#912018]">{form.errors.role_id}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <div className="flex items-center justify-between gap-2">
                                    <Label htmlFor="form-password">{editingUser ? 'Kata Sandi Baru (Opsional)' : 'Kata Sandi Awal'}</Label>
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((prev) => !prev)}
                                        className="min-h-[44px] rounded-[8px] px-2 text-[14px] font-semibold text-[#0F5C58] hover:bg-[#E7F1EF]"
                                        aria-pressed={showPassword}
                                    >
                                        {showPassword ? 'Sembunyikan' : 'Tampilkan'}
                                    </button>
                                </div>
                                <Input
                                    id="form-password"
                                    type={showPassword ? 'text' : 'password'}
                                    value={form.data.password}
                                    onChange={(event) => form.setData('password', event.target.value)}
                                    placeholder={editingUser ? 'Biarkan kosong bila tidak diubah' : 'Minimal 8 karakter'}
                                    required={!editingUser}
                                />
                                {form.errors.password && <p className="text-[14px] font-medium text-[#912018]">{form.errors.password}</p>}
                            </div>

                            <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
                                {form.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>{editingUser ? 'Simpan Perubahan Akun' : 'Simpan Akun Baru'}</span>
                            </Button>
                        </form>
                    </div>
                </aside>
            </div>

            {/* Confirmation Modal for status change */}
            {statusModalUser && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="status-dialog-title">
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setStatusModalUser(null)} />
                    <div className="relative z-10 w-full max-w-[460px] space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg">
                        <div className="flex items-start justify-between gap-3">
                            <h2 id="status-dialog-title" className="text-lg font-bold text-[#162220]">
                                {statusModalUser.status === 'active' ? 'Nonaktifkan Akun Staf' : 'Aktifkan Kembali Akun'}
                            </h2>
                            <Button type="button" variant="outline" size="sm" onClick={() => setStatusModalUser(null)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>

                        <AlertBanner tone={statusModalUser.status === 'active' ? 'warning' : 'info'}>
                            {statusModalUser.status === 'active' ? (
                                <>
                                    Akun <strong>{statusModalUser.name}</strong> tidak akan bisa masuk ke sistem. Seluruh riwayat audit dan catatan
                                    lamanya tetap tersimpan utuh.
                                </>
                            ) : (
                                <>
                                    Akun <strong>{statusModalUser.name}</strong> akan diaktifkan kembali sesuai peran{' '}
                                    <strong>{statusModalUser.role?.name ?? 'yang tercatat'}</strong>.
                                </>
                            )}
                        </AlertBanner>

                        <div className="space-y-1.5">
                            <Label htmlFor="status-reason">Alasan Perubahan (Opsional untuk Audit)</Label>
                            <Input
                                id="status-reason"
                                value={statusReason}
                                onChange={(event) => setStatusReason(event.target.value)}
                                placeholder="Contoh: Selesai masa tugas atau kembali bertugas"
                            />
                        </div>

                        <div className="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                            <Button type="button" variant="outline" onClick={() => setStatusModalUser(null)}>
                                Batal
                            </Button>
                            <Button
                                type="button"
                                variant={statusModalUser.status === 'active' ? 'destructive' : 'default'}
                                disabled={statusSubmitting}
                                onClick={confirmStatusChange}
                            >
                                {statusSubmitting && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>{statusModalUser.status === 'active' ? 'Konfirmasi Nonaktifkan' : 'Konfirmasi Aktifkan'}</span>
                            </Button>
                        </div>
                    </div>
                </div>
            )}
            {/* Confirmation Modal for MFA reset */}
            {resetMfaUser && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="reset-mfa-title">
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setResetMfaUser(null)} />
                    <div className="relative z-10 w-full max-w-[460px] space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg">
                        <div className="flex items-start justify-between gap-3">
                            <h2 id="reset-mfa-title" className="text-lg font-bold text-[#162220]">
                                Reset MFA Akun Staf
                            </h2>
                            <Button type="button" variant="outline" size="sm" onClick={() => setResetMfaUser(null)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>

                        <AlertBanner tone="warning">
                            MFA untuk akun <strong>{resetMfaUser.name}</strong> akan dinonaktifkan dan kode pemulihan lama dihapus. Staf dapat masuk
                            kembali dengan kata sandi lalu menyiapkan ulang MFA jika diperlukan.
                        </AlertBanner>

                        <div className="space-y-1.5">
                            <Label htmlFor="reset-mfa-reason">Alasan Reset MFA (Wajib Audit, min. 5 karakter)</Label>
                            <Input
                                id="reset-mfa-reason"
                                value={resetMfaReason}
                                onChange={(event) => setResetMfaReason(event.target.value)}
                                placeholder="Contoh: Ponsel autentikator staf hilang"
                                required
                            />
                        </div>

                        <div className="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                            <Button type="button" variant="outline" onClick={() => setResetMfaUser(null)}>
                                Batal
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={resetMfaSubmitting || resetMfaReason.trim().length < 5}
                                onClick={confirmResetMfa}
                            >
                                {resetMfaSubmitting && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>Konfirmasi Reset MFA</span>
                            </Button>
                        </div>
                    </div>
                </div>
            )}
        </ClinicShell>
    );
}
