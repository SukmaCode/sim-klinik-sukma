import { AlertBanner } from '@/components/clinic/AlertBanner';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Copy, Loader2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface MfaSettingsProps {
    mfaEnabled: boolean;
    mfaConfirmedAt: string | null;
    recoveryCodesRemaining: number;
    pendingSetup: {
        secret: string;
        otpauth_uri: string;
    } | null;
    newRecoveryCodes: string[] | null;
}

export default function MfaSettings({ mfaEnabled, mfaConfirmedAt, recoveryCodesRemaining, pendingSetup, newRecoveryCodes }: MfaSettingsProps) {
    const [copiedLabel, setCopiedLabel] = useState<string | null>(null);
    const [startingSetup, setStartingSetup] = useState(false);

    const confirmForm = useForm({
        code: '',
    });

    const disableForm = useForm({
        current_password: '',
    });

    const copyText = async (value: string, label: string) => {
        try {
            await navigator.clipboard.writeText(value);
            setCopiedLabel(label);
            setTimeout(() => setCopiedLabel(null), 2500);
        } catch {
            setCopiedLabel('Gagal menyalin secara otomatis');
        }
    };

    const startSetup = () => {
        setStartingSetup(true);
        router.post(
            route('mfa.setup'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setStartingSetup(false),
            },
        );
    };

    const submitConfirm: FormEventHandler = (event) => {
        event.preventDefault();
        confirmForm.post(route('mfa.confirm'), {
            preserveScroll: true,
            onSuccess: () => confirmForm.reset(),
        });
    };

    const submitDisable: FormEventHandler = (event) => {
        event.preventDefault();
        disableForm.delete(route('mfa.disable'), {
            preserveScroll: true,
            onSuccess: () => disableForm.reset(),
        });
    };

    return (
        <ClinicShell title="Keamanan MFA" subtitle="Opsional per akun: tambahkan kode autentikator TOTP offline untuk perlindungan login.">
            <Head title="Keamanan MFA" />

            <div className="max-w-2xl space-y-6">
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link href={route('profile.edit')}>Profil</Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={route('password.edit')}>Ubah Kata Sandi</Link>
                    </Button>
                    <Button variant="secondary" asChild>
                        <Link href={route('mfa.edit')}>Keamanan MFA</Link>
                    </Button>
                </div>

                {newRecoveryCodes && newRecoveryCodes.length > 0 && (
                    <section className="space-y-4 rounded-[12px] border border-[#0F5C58] bg-[#E7F1EF] p-6">
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <h2 className="text-lg font-bold text-[#162220]">Simpan Kode Pemulihan Anda</h2>
                                <p className="mt-1 text-[14px] text-[#465753]">
                                    Kode ini hanya ditampilkan satu kali. Setiap kode hanya dapat dipakai sekali jika ponsel tidak tersedia.
                                </p>
                            </div>
                            <Button type="button" variant="outline" size="sm" onClick={() => copyText(newRecoveryCodes.join('\n'), 'Kode pemulihan disalin')}>
                                <Copy className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Salin Semua</span>
                            </Button>
                        </div>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {newRecoveryCodes.map((code) => (
                                <code
                                    key={code}
                                    className="rounded-[8px] border border-[#B6D3CE] bg-white px-3 py-2 text-center text-[15px] font-semibold tracking-wider text-[#162220] tabular-nums"
                                >
                                    {code}
                                </code>
                            ))}
                        </div>
                        {copiedLabel && <p className="text-[13px] font-medium text-[#0F5C58]">{copiedLabel}</p>}
                    </section>
                )}

                <section className="space-y-5 rounded-[12px] border border-[#D5DFDC] bg-white p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-bold text-[#162220]">Status Autentikasi Dua Langkah (TOTP)</h2>
                            <p className="mt-0.5 text-[14px] text-[#465753]">
                                Berjalan sepenuhnya secara offline tanpa SMS atau internet setelah dipasangkan.
                            </p>
                        </div>
                        <StatusTag tone={mfaEnabled ? 'success' : 'neutral'}>{mfaEnabled ? 'Aktif' : 'Belum Aktif'}</StatusTag>
                    </div>

                    {mfaEnabled ? (
                        <div className="space-y-4">
                            <div className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-4 text-[14px] text-[#465753]">
                                <p>
                                    Diaktifkan:{' '}
                                    <span className="font-semibold text-[#162220]">
                                        {mfaConfirmedAt ? new Date(mfaConfirmedAt).toLocaleString('id-ID') : '-'}
                                    </span>
                                </p>
                                <p className="mt-1">
                                    Sisa kode pemulihan:{' '}
                                    <span className="font-semibold text-[#162220] tabular-nums">{recoveryCodesRemaining} kode</span>
                                </p>
                            </div>

                            <form onSubmit={submitDisable} className="space-y-4 border-t border-[#D5DFDC] pt-4" noValidate>
                                <h3 className="text-base font-bold text-[#162220]">Nonaktifkan MFA</h3>
                                <div className="space-y-1.5">
                                    <Label htmlFor="disable-password">Kata Sandi Saat Ini</Label>
                                    <Input
                                        id="disable-password"
                                        type="password"
                                        autoComplete="current-password"
                                        value={disableForm.data.current_password}
                                        onChange={(event) => disableForm.setData('current_password', event.target.value)}
                                        placeholder="Konfirmasi dengan kata sandi Anda"
                                        required
                                    />
                                    {disableForm.errors.current_password && (
                                        <p className="text-[14px] font-medium text-[#912018]">{disableForm.errors.current_password}</p>
                                    )}
                                </div>
                                <Button type="submit" variant="destructive" disabled={disableForm.processing}>
                                    {disableForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                    <span>Nonaktifkan MFA</span>
                                </Button>
                            </form>
                        </div>
                    ) : pendingSetup ? (
                        <div className="space-y-5 border-t border-[#D5DFDC] pt-4">
                            <AlertBanner tone="info">
                                Buka aplikasi autentikator (seperti Google Authenticator, Aegis, atau Bitwarden), pilih input manual (enter setup key),
                                lalu masukkan kunci Base32 berikut.
                            </AlertBanner>

                            <div className="space-y-2">
                                <Label>Kunci Rahasia (Base32)</Label>
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <code className="flex-1 overflow-x-auto rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-3 py-3 text-[15px] font-semibold tracking-widest text-[#162220] tabular-nums">
                                        {pendingSetup.secret}
                                    </code>
                                    <Button type="button" variant="outline" onClick={() => copyText(pendingSetup.secret, 'Kunci Base32 disalin')}>
                                        <Copy className="size-4 stroke-[2]" aria-hidden="true" />
                                        <span>Salin</span>
                                    </Button>
                                </div>
                            </div>

                            <div className="space-y-2">
                                <Label>URI Provisioning (otpauth://)</Label>
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <code className="flex-1 overflow-x-auto rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-3 py-3 text-[13px] break-all text-[#465753]">
                                        {pendingSetup.otpauth_uri}
                                    </code>
                                    <Button type="button" variant="outline" onClick={() => copyText(pendingSetup.otpauth_uri, 'URI otpauth disalin')}>
                                        <Copy className="size-4 stroke-[2]" aria-hidden="true" />
                                        <span>Salin</span>
                                    </Button>
                                </div>
                                {copiedLabel && <p className="text-[13px] font-medium text-[#0F5C58]">{copiedLabel}</p>}
                            </div>

                            <form onSubmit={submitConfirm} className="space-y-4 border-t border-[#D5DFDC] pt-4" noValidate>
                                <div className="space-y-1.5">
                                    <Label htmlFor="totp-confirm-code">Konfirmasi Kode 6 Digit</Label>
                                    <Input
                                        id="totp-confirm-code"
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        value={confirmForm.data.code}
                                        onChange={(event) => confirmForm.setData('code', event.target.value)}
                                        placeholder="000000"
                                        className="max-w-xs text-center text-lg font-semibold tracking-[0.2em] tabular-nums"
                                        required
                                    />
                                    {confirmForm.errors.code && <p className="text-[14px] font-medium text-[#912018]">{confirmForm.errors.code}</p>}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" size="lg" disabled={confirmForm.processing}>
                                        {confirmForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                        <span>Aktifkan MFA</span>
                                    </Button>
                                    <Button type="button" variant="outline" size="lg" disabled={startingSetup} onClick={startSetup}>
                                        Buat Kunci Baru
                                    </Button>
                                </div>
                            </form>
                        </div>
                    ) : (
                        <div className="space-y-4 border-t border-[#D5DFDC] pt-4">
                            <p className="text-[15px] text-[#465753]">
                                MFA bersifat opsional. Akun staf tetap dapat masuk dengan kata sandi saja sampai Anda mengaktifkannya di halaman ini.
                            </p>
                            <Button type="button" size="lg" disabled={startingSetup} onClick={startSetup}>
                                {startingSetup && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>Mulai Aktivasi MFA</span>
                            </Button>
                        </div>
                    )}
                </section>
            </div>
        </ClinicShell>
    );
}
