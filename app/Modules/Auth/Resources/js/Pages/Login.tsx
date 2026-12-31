import { AlertBanner } from '@/components/clinic/AlertBanner';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, Loader2, ShieldCheck } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface LoginProps {
    status?: string | null;
}

export default function Login({ status }: LoginProps) {
    const { props } = usePage<SharedData>();
    const { clinic, systemStatus } = props;
    const [showPassword, setShowPassword] = useState(false);
    const [helpOpen, setHelpOpen] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm<{
        identifier: string;
        password: string;
        remember: boolean;
    }>({
        identifier: '',
        password: '',
        remember: false,
    });

    const localHealthy = systemStatus.localServer.status === 'active';

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <>
            <Head title="Masuk ke Sistem" />
            <div className="grid min-h-dvh bg-[#F8F9F7] text-[#162220] lg:grid-cols-[42fr_58fr]">
                {/* Left context panel (42% on Desktop) */}
                <section className="flex flex-col justify-between gap-8 border-b border-[#D5DFDC] bg-[#E7F1EF] px-6 py-8 sm:px-10 sm:py-10 lg:border-r lg:border-b-0 lg:px-12 lg:py-14">
                    <div className="space-y-8">
                        <div className="flex items-center gap-3.5">
                            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-[10px] border border-[#B6D3CE] bg-white text-xs font-bold text-[#0F5C58]">
                                [LOGO]
                            </div>
                            <div className="min-w-0">
                                <p className="text-lg leading-tight font-bold text-[#162220]">{clinic.name}</p>
                                <p className="text-[14px] text-[#465753]">SIM Klinik Rawat Jalan (Local-First)</p>
                            </div>
                        </div>

                        <div className="max-w-md space-y-3">
                            <h1 className="text-[24px] leading-snug font-bold text-[#162220] sm:text-[28px]">
                                Sistem Operasional Klinik di Jaringan Lokal
                            </h1>
                            <p className="text-base leading-relaxed text-[#465753]">
                                Pendaftaran pasien, antrean poli, rekam medis elektronik, farmasi berbasis batch FEFO, serta kasir tetap berjalan di
                                jaringan LAN klinik meskipun koneksi internet sedang terputus.
                            </p>
                        </div>

                        <div className="flex items-start gap-3 rounded-[12px] border border-[#B6D3CE] bg-white/80 p-4 text-[14px] text-[#162220]">
                            <ShieldCheck className="mt-0.5 size-5 shrink-0 stroke-[2] text-[#0F5C58]" aria-hidden="true" />
                            <p className="leading-relaxed">
                                Akses dibatasi berdasarkan peran staf yang ditetapkan oleh Owner atau Admin Klinik. Setiap aktivitas masuk dicatat
                                dalam log audit sistem.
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

                {/* Right login form panel (58% on Desktop) */}
                <main className="flex items-center justify-center px-5 py-10 sm:px-10 lg:px-14">
                    <div className="w-full max-w-[420px] rounded-[12px] border border-[#D5DFDC] bg-white p-6 sm:p-8">
                        <div className="mb-6 space-y-1.5">
                            <h2 className="text-[22px] leading-tight font-bold text-[#162220] sm:text-[24px]">Masuk Staf Klinik</h2>
                            <p className="text-[15px] text-[#465753]">Gunakan akun yang diberikan oleh Admin Klinik.</p>
                        </div>

                        {status && (
                            <AlertBanner tone="success" className="mb-5">
                                {status}
                            </AlertBanner>
                        )}

                        {!localHealthy && (
                            <AlertBanner tone="warning" title="Koneksi Database Lokal Terganggu" className="mb-5">
                                Server lokal belum dapat terhubung ke database. Laporkan kepada Technical Support sebelum memproses layanan.
                            </AlertBanner>
                        )}

                        {(errors.identifier || errors.password) && (
                            <AlertBanner tone="danger" title="Gagal Masuk" className="mb-5">
                                {errors.identifier || errors.password}
                            </AlertBanner>
                        )}

                        <form onSubmit={submit} className="space-y-5" noValidate>
                            <div className="space-y-2">
                                <Label htmlFor="identifier">Nama Pengguna atau Email</Label>
                                <Input
                                    id="identifier"
                                    name="identifier"
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="username"
                                    value={data.identifier}
                                    onChange={(event) => setData('identifier', event.target.value)}
                                    placeholder="Masukkan nama pengguna atau email"
                                    aria-invalid={Boolean(errors.identifier)}
                                />
                            </div>

                            <div className="space-y-2">
                                <div className="flex items-center justify-between gap-2">
                                    <Label htmlFor="password">Kata Sandi</Label>
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((prev) => !prev)}
                                        className="min-h-[44px] rounded-[8px] px-2.5 text-[14px] font-semibold text-[#0F5C58] hover:bg-[#E7F1EF]"
                                        aria-pressed={showPassword}
                                    >
                                        {showPassword ? 'Sembunyikan' : 'Tampilkan'}
                                    </button>
                                </div>
                                <Input
                                    id="password"
                                    name="password"
                                    type={showPassword ? 'text' : 'password'}
                                    required
                                    autoComplete="current-password"
                                    value={data.password}
                                    onChange={(event) => setData('password', event.target.value)}
                                    placeholder="Masukkan kata sandi"
                                    aria-invalid={Boolean(errors.password)}
                                />
                            </div>

                            <label htmlFor="remember" className="flex min-h-[44px] cursor-pointer items-center gap-3">
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    checked={data.remember}
                                    onCheckedChange={(checked) => setData('remember', checked === true)}
                                    className="size-5 border-[#9FB2AE] data-[state=checked]:border-[#0F5C58] data-[state=checked]:bg-[#0F5C58]"
                                />
                                <span className="text-[15px] text-[#162220]">Tetap masuk di perangkat klinik ini</span>
                            </label>

                            <Button type="submit" size="lg" className="w-full" disabled={processing}>
                                {processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>{processing ? 'Memeriksa akun dan peran...' : 'Masuk ke Sistem'}</span>
                            </Button>
                        </form>

                        {/* Help accordion directing to Admin Klinik */}
                        <div className="mt-6 border-t border-[#D5DFDC] pt-4">
                            <button
                                type="button"
                                onClick={() => setHelpOpen((prev) => !prev)}
                                aria-expanded={helpOpen}
                                aria-controls="login-help-panel"
                                className="flex min-h-[44px] w-full items-center justify-between gap-2 rounded-[8px] px-2 text-left text-[15px] font-medium text-[#0F5C58] hover:bg-[#E7F1EF]"
                            >
                                <span>Lupa kata sandi atau akun terkunci?</span>
                                <ChevronDown className={cn('size-4 shrink-0 stroke-[2] transition-transform', helpOpen && 'rotate-180')} aria-hidden="true" />
                            </button>

                            {helpOpen && (
                                <div
                                    id="login-help-panel"
                                    className="mt-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-3 text-[14px] leading-relaxed text-[#465753]"
                                >
                                    Demi keamanan rekam medis, akun staf tidak mendukung pendaftaran atau pemulihan mandiri. Hubungi Owner atau Admin
                                    Klinik untuk mengatur ulang kata sandi atau mengaktifkan kembali akun Anda.
                                </div>
                            )}
                        </div>
                    </div>
                </main>
            </div>
        </>
    );
}
