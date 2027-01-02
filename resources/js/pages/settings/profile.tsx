import { AlertBanner } from '@/components/clinic/AlertBanner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function Profile() {
    const { auth } = usePage<SharedData>().props;
    const user = auth.user;

    const { data, setData, patch, errors, processing, recentlySuccessful } = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        patch(route('profile.update'), { preserveScroll: true });
    };

    return (
        <ClinicShell title="Profil Akun" subtitle="Perbarui informasi nama dan email akun staf Anda.">
            <Head title="Profil Akun" />

            <div className="max-w-2xl space-y-6">
                <div className="flex flex-wrap gap-2">
                    <Button variant="secondary" asChild>
                        <Link href={route('profile.edit')}>Profil</Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={route('password.edit')}>Ubah Kata Sandi</Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={route('mfa.edit')}>Keamanan MFA</Link>
                    </Button>
                </div>

                {recentlySuccessful && <AlertBanner tone="success">Profil akun berhasil diperbarui.</AlertBanner>}

                <form onSubmit={submit} className="space-y-5 rounded-[12px] border border-[#D5DFDC] bg-white p-6">
                    <div className="space-y-1.5">
                        <Label htmlFor="name">Nama Lengkap</Label>
                        <Input
                            id="name"
                            value={data.name}
                            onChange={(event) => setData('name', event.target.value)}
                            required
                            placeholder="Masukkan nama lengkap"
                        />
                        {errors.name && <p className="text-[14px] font-medium text-[#912018]">{errors.name}</p>}
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="email">Email</Label>
                        <Input
                            id="email"
                            type="email"
                            value={data.email}
                            onChange={(event) => setData('email', event.target.value)}
                            placeholder="nama@domain-klinik.local"
                        />
                        {errors.email && <p className="text-[14px] font-medium text-[#912018]">{errors.email}</p>}
                    </div>

                    <Button type="submit" size="lg" disabled={processing}>
                        Simpan Profil
                    </Button>
                </form>

                <AlertBanner tone="info" title="Penonaktifan Akun">
                    Untuk menjaga jejak audit rekam medis dan transaksi, staf tidak dapat menghapus akun sendiri. Hubungi Owner atau Admin Klinik bila
                    akun perlu dinonaktifkan.
                </AlertBanner>
            </div>
        </ClinicShell>
    );
}
