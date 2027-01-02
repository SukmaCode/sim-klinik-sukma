import { AlertBanner } from '@/components/clinic/AlertBanner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function Password() {
    const { data, setData, errors, put, reset, processing, recentlySuccessful } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: (formErrors) => {
                if (formErrors.password) {
                    reset('password', 'password_confirmation');
                }
                if (formErrors.current_password) {
                    reset('current_password');
                }
            },
        });
    };

    return (
        <ClinicShell title="Ubah Kata Sandi" subtitle="Gunakan kata sandi kuat untuk melindungi akses data klinik.">
            <Head title="Ubah Kata Sandi" />

            <div className="max-w-2xl space-y-6">
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link href={route('profile.edit')}>Profil</Link>
                    </Button>
                    <Button variant="secondary" asChild>
                        <Link href={route('password.edit')}>Ubah Kata Sandi</Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={route('mfa.edit')}>Keamanan MFA</Link>
                    </Button>
                </div>

                {recentlySuccessful && <AlertBanner tone="success">Kata sandi berhasil diperbarui.</AlertBanner>}

                <form onSubmit={submit} className="space-y-5 rounded-[12px] border border-[#D5DFDC] bg-white p-6">
                    <div className="space-y-1.5">
                        <Label htmlFor="current_password">Kata Sandi Saat Ini</Label>
                        <Input
                            id="current_password"
                            type="password"
                            value={data.current_password}
                            onChange={(event) => setData('current_password', event.target.value)}
                            autoComplete="current-password"
                            placeholder="Masukkan kata sandi saat ini"
                        />
                        {errors.current_password && <p className="text-[14px] font-medium text-[#912018]">{errors.current_password}</p>}
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="password">Kata Sandi Baru</Label>
                        <Input
                            id="password"
                            type="password"
                            value={data.password}
                            onChange={(event) => setData('password', event.target.value)}
                            autoComplete="new-password"
                            placeholder="Minimal 8 karakter"
                        />
                        {errors.password && <p className="text-[14px] font-medium text-[#912018]">{errors.password}</p>}
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="password_confirmation">Konfirmasi Kata Sandi Baru</Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            value={data.password_confirmation}
                            onChange={(event) => setData('password_confirmation', event.target.value)}
                            autoComplete="new-password"
                            placeholder="Ulangi kata sandi baru"
                        />
                        {errors.password_confirmation && (
                            <p className="text-[14px] font-medium text-[#912018]">{errors.password_confirmation}</p>
                        )}
                    </div>

                    <Button type="submit" size="lg" disabled={processing}>
                        Simpan Kata Sandi
                    </Button>
                </form>
            </div>
        </ClinicShell>
    );
}
