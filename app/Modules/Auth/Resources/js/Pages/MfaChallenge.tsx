import { AlertBanner } from '@/components/clinic/AlertBanner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Loader2, ShieldCheck } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface MfaChallengeProps {
    accountHint: string;
}

export default function MfaChallenge({ accountHint }: MfaChallengeProps) {
    const { clinic, systemStatus } = usePage<SharedData>().props;
    const [mode, setMode] = useState<'totp' | 'recovery'>('totp');

    const form = useForm<{ code: string; mode: 'totp' | 'recovery' }>({
        code: '',
        mode: 'totp',
    });

    const localHealthy = systemStatus.localServer.status === 'active';

    const toggleMode = () => {
        const next = mode === 'totp' ? 'recovery' : 'totp';
        setMode(next);
        form.clearErrors();
        form.setData({ code: '', mode: next });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        form.post(route('login.mfa.verify'));
    };

    const cancel = () => {
        router.post(route('login.mfa.cancel'));
    };

    return (
        <>
            <Head title="Verifikasi MFA" />
            <div className="grid min-h-dvh bg-[#F8F9F7] text-[#162220] lg:grid-cols-[42fr_58fr]">
                <section className="flex flex-col justify-between gap-8 border-b border-[#D5DFDC] bg-[#E7F1EF] px-6 py-8 sm:px-10 sm:py-10 lg:border-r lg:border-b-0 lg:px-12 lg:py-14">
                    <div className="space-y-8">
                        <div className="flex items-center gap-3.5">
                            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-[10px] border border-[#B6D3CE] bg-white text-xs font-bold text-[#0F5C58]">
                                [LOGO]
                            </div>
                            <div className="min-w-0">
                                <p className="text-lg leading-tight font-bold text-[#162220]">{clinic.name}</p>
                                <p className="text-[14px] text-[#465753]">Verifikasi Keamanan Dua Langkah</p>
                            </div>
                        </div>

                        <div className="max-w-md space-y-3">
                            <h1 className="text-[24px] leading-snug font-bold text-[#162220] sm:text-[28px]">
                                Konfirmasi Identitas Akun Staf
                            </h1>
                            <p className="text-base leading-relaxed text-[#465753]">
                                Akun <strong>{accountHint}</strong> mengaktifkan autentikasi dua langkah (TOTP). Masukkan kode dari aplikasi
                                autentikator untuk melanjutkan ke ruang kerja klinik.
                            </p>
                        </div>

                        <div className="flex items-start gap-3 rounded-[12px] border border-[#B6D3CE] bg-white/80 p-4 text-[14px] text-[#162220]">
                            <ShieldCheck className="mt-0.5 size-5 shrink-0 stroke-[2] text-[#0F5C58]" aria-hidden="true" />
                            <p className="leading-relaxed">
                                Kehilangan akses aplikasi autentikator? Gunakan salah satu kode pemulihan sekali pakai atau minta Owner klinik
                                mereset MFA akun Anda.
                            </p>
                        </div>
                    </div>

                    <div className="space-y-1.5 border-t border-[#B6D3CE] pt-5 text-[14px]">
                        <div className="flex items-center gap-2 font-semibold text-[#162220]">
                            <span
                                className={cn('inline-block h-2.5 w-2.5 shrink-0 rounded-full', localHealthy ? 'bg-[#1B6B46]' : 'bg-[#C25E28]')}
                                aria-hidden="true"
                            />
                            <span>Server Lokal: {systemStatus.localServer.label}</span>
                        </div>
                        <p className="pl-[18px] text-[#465753]">Sinkronisasi Cloud: {systemStatus.cloudSync.label}</p>
                    </div>
                </section>

                <main className="flex items-center justify-center px-5 py-10 sm:px-10 lg:px-14">
                    <div className="w-full max-w-[420px] rounded-[12px] border border-[#D5DFDC] bg-white p-6 sm:p-8">
                        <div className="mb-6 space-y-1.5">
                            <h2 className="text-[22px] leading-tight font-bold text-[#162220] sm:text-[24px]">
                                {mode === 'totp' ? 'Kode Autentikator 6 Digit' : 'Kode Pemulihan Sekali Pakai'}
                            </h2>
                            <p className="text-[15px] text-[#465753]">
                                {mode === 'totp'
                                    ? 'Buka aplikasi autentikator di ponsel Anda dan masukkan 6 digit angka saat ini.'
                                    : 'Masukkan salah satu kode pemulihan format XXXX-XXXX yang disimpan saat aktivasi.'}
                            </p>
                        </div>

                        {form.errors.code && (
                            <AlertBanner tone="danger" title="Verifikasi Gagal" className="mb-5">
                                {form.errors.code}
                            </AlertBanner>
                        )}

                        <form onSubmit={submit} className="space-y-5" noValidate>
                            <div className="space-y-2">
                                <Label htmlFor="mfa-code">{mode === 'totp' ? 'Kode 6 Digit' : 'Kode Pemulihan'}</Label>
                                <Input
                                    id="mfa-code"
                                    name="code"
                                    type="text"
                                    inputMode={mode === 'totp' ? 'numeric' : 'text'}
                                    autoComplete="one-time-code"
                                    autoFocus
                                    required
                                    value={form.data.code}
                                    onChange={(event) => form.setData('code', event.target.value)}
                                    placeholder={mode === 'totp' ? '000000' : 'XXXX-XXXX'}
                                    className="h-12 text-center text-lg font-semibold tracking-[0.2em] tabular-nums"
                                    aria-invalid={Boolean(form.errors.code)}
                                />
                            </div>

                            <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
                                {form.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>{form.processing ? 'Memverifikasi kode...' : 'Verifikasi & Masuk'}</span>
                            </Button>
                        </form>

                        <div className="mt-6 space-y-2 border-t border-[#D5DFDC] pt-4">
                            <Button type="button" variant="outline" className="w-full" onClick={toggleMode}>
                                {mode === 'totp' ? 'Gunakan Kode Pemulihan' : 'Kembali ke Kode 6 Digit'}
                            </Button>
                            <Button type="button" variant="ghost" className="w-full text-[#465753]" onClick={cancel}>
                                Gunakan Akun Lain
                            </Button>
                        </div>
                    </div>
                </main>
            </div>
        </>
    );
}
