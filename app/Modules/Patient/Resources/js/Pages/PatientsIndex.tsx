import { AlertBanner } from '@/components/clinic/AlertBanner';
import { DataState } from '@/components/clinic/DataState';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Loader2, Search } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface PatientRow {
    id: string;
    patient_number: string;
    full_name: string;
    sex: string | null;
    date_of_birth: string | null;
    status: string;
    has_nik: boolean;
    masked_nik: string | null;
    phone: string | null;
    active_allergy_count: number;
}

interface DuplicateCandidate {
    id: string;
    patient_number: string;
    full_name: string;
    date_of_birth: string | null;
    reason: string;
}

interface PatientsIndexProps {
    patients: PatientRow[];
    filters: {
        search: string;
        nik_status: string;
    };
    canCreate: boolean;
}

const SEX_LABELS: Record<string, string> = {
    male: 'Laki-laki',
    female: 'Perempuan',
    unknown: 'Belum diketahui',
    not_recorded: 'Belum dicatat',
};

export default function PatientsIndex({ patients, filters, canCreate }: PatientsIndexProps) {
    const [searchText, setSearchText] = useState(filters.search);
    const [nikFilter, setNikFilter] = useState(filters.nik_status || 'all');
    const [isFiltering, setIsFiltering] = useState(false);
    const [filterError, setFilterError] = useState<string | null>(null);
    const [duplicates, setDuplicates] = useState<DuplicateCandidate[]>([]);
    const [checkingDupes, setCheckingDupes] = useState(false);
    const [checkedDupes, setCheckedDupes] = useState(false);

    const form = useForm({
        full_name: '',
        nik: '',
        sex: 'unknown',
        date_of_birth: '',
        phone: '',
        address: '',
    });

    const applyFilter = (nextSearch: string, nextNikStatus: string) => {
        setIsFiltering(true);
        setFilterError(null);

        router.get(
            route('patients.index'),
            {
                search: nextSearch || undefined,
                nik_status: nextNikStatus !== 'all' ? nextNikStatus : undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onError: () => setFilterError('Gagal memuat data pasien dari server lokal.'),
                onFinish: () => setIsFiltering(false),
            },
        );
    };

    const handleSearch: FormEventHandler = (event) => {
        event.preventDefault();
        applyFilter(searchText, nikFilter);
    };

    const checkPotentialDuplicates = async () => {
        if (!form.data.full_name.trim() && !form.data.nik.trim()) {
            return;
        }

        setCheckingDupes(true);
        setCheckedDupes(false);
        try {
            const params = new URLSearchParams();
            if (form.data.nik.trim()) params.set('nik', form.data.nik.trim());
            if (form.data.full_name.trim()) params.set('full_name', form.data.full_name.trim());
            if (form.data.date_of_birth) params.set('date_of_birth', form.data.date_of_birth);

            const response = await fetch(`${route('patients.duplicates')}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            if (response.ok) {
                const payload = (await response.json()) as { duplicates: DuplicateCandidate[] };
                setDuplicates(payload.duplicates ?? []);
                setCheckedDupes(true);
            }
        } finally {
            setCheckingDupes(false);
        }
    };

    const submitCreate: FormEventHandler = (event) => {
        event.preventDefault();
        form.post(route('patients.store'), {
            preserveScroll: true,
        });
    };

    return (
        <ClinicShell
            title="Data Pasien"
            subtitle="No. RM internal adalah kunci utama operasional klinik. NIK bersifat pendukung dan dapat dilengkapi kemudian untuk kasus darurat atau bayi."
        >
            <Head title="Data Pasien" />

            <div className={canCreate ? 'grid gap-6 lg:grid-cols-[62fr_38fr]' : 'space-y-4'}>
                {/* Left: Search & patient list */}
                <section className="min-w-0 space-y-4">
                    <form onSubmit={handleSearch} className="rounded-[12px] border border-[#D5DFDC] bg-white p-4 sm:p-5">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                            <div className="min-w-0 flex-1 space-y-1.5">
                                <Label htmlFor="patient-search">Cari Pasien</Label>
                                <div className="relative">
                                    <Search
                                        className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 stroke-[2] text-[#465753]"
                                        aria-hidden="true"
                                    />
                                    <Input
                                        id="patient-search"
                                        type="search"
                                        value={searchText}
                                        onChange={(event) => setSearchText(event.target.value)}
                                        placeholder="Cari No. RM, NIK 16 digit, atau nama lengkap"
                                        className="pl-10"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5 sm:w-48">
                                <Label htmlFor="nik-filter">Status NIK</Label>
                                <select
                                    id="nik-filter"
                                    value={nikFilter}
                                    onChange={(event) => {
                                        setNikFilter(event.target.value);
                                        applyFilter(searchText, event.target.value);
                                    }}
                                    className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                >
                                    <option value="all">Semua Pasien</option>
                                    <option value="complete">NIK Lengkap</option>
                                    <option value="missing">NIK Belum Lengkap</option>
                                </select>
                            </div>

                            <Button type="submit" variant="secondary" size="lg" disabled={isFiltering}>
                                Cari Pasien
                            </Button>
                        </div>
                    </form>

                    {filterError && (
                        <DataState
                            variant="error"
                            title="Gagal Memuat Data Pasien"
                            description={filterError}
                            actionLabel="Coba Muat Ulang"
                            onAction={() => applyFilter(searchText, nikFilter)}
                        />
                    )}

                    {isFiltering && (
                        <DataState
                            variant="loading"
                            title="Mencari data pasien..."
                            description="Memeriksa No. RM, indeks NIK terenkripsi, dan nama pasien di server lokal."
                        />
                    )}

                    {!isFiltering && !filterError && patients.length === 0 && (
                        <DataState
                            variant="empty"
                            title="Tidak ada pasien ditemukan"
                            description="Belum ada data pasien yang cocok dengan pencarian Anda. Periksa kembali No. RM atau daftarkan pasien baru melalui formulir."
                            actionLabel={filters.search || filters.nik_status !== 'all' ? 'Reset Filter' : undefined}
                            onAction={
                                filters.search || filters.nik_status !== 'all'
                                    ? () => {
                                          setSearchText('');
                                          setNikFilter('all');
                                          applyFilter('', 'all');
                                      }
                                    : undefined
                            }
                        />
                    )}

                    {!isFiltering && !filterError && patients.length > 0 && (
                        <>
                            <div className="hidden overflow-x-auto rounded-[12px] border border-[#D5DFDC] bg-white sm:block">
                                <table className="w-full border-collapse text-left text-[15px]">
                                    <thead>
                                        <tr className="border-b border-[#D5DFDC] bg-[#F8F9F7] text-[14px] font-semibold text-[#465753]">
                                            <th className="px-4 py-3.5">No. RM</th>
                                            <th className="px-4 py-3.5">Nama Pasien</th>
                                            <th className="px-4 py-3.5">Kelengkapan NIK</th>
                                            <th className="px-4 py-3.5">Peringatan</th>
                                            <th className="px-4 py-3.5 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-[#D5DFDC]">
                                        {patients.map((patient) => (
                                            <tr key={patient.id} className="hover:bg-[#F8F9F7]">
                                                <td className="tabular-nums px-4 py-3.5 font-semibold whitespace-nowrap text-[#0F5C58]">
                                                    {patient.patient_number}
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <p className="font-semibold text-[#162220]">{patient.full_name}</p>
                                                    <p className="tabular-nums text-[13px] text-[#465753]">
                                                        {patient.sex ? SEX_LABELS[patient.sex] ?? patient.sex : 'Belum dicatat'}
                                                        {patient.date_of_birth ? ` | Lahir ${patient.date_of_birth}` : ''}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <StatusTag tone={patient.has_nik ? 'success' : 'warning'}>
                                                        {patient.has_nik ? 'NIK Lengkap' : 'NIK Belum Ada'}
                                                    </StatusTag>
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    {patient.active_allergy_count > 0 ? (
                                                        <StatusTag tone="warning">{patient.active_allergy_count} Alergi Aktif</StatusTag>
                                                    ) : (
                                                        <span className="text-[14px] text-[#465753]">Tidak ada</span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3.5 text-right">
                                                    <Button asChild variant="outline" size="sm">
                                                        <Link href={route('patients.show', patient.id)}>Detail</Link>
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div className="space-y-3 sm:hidden">
                                {patients.map((patient) => (
                                    <article key={patient.id} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="tabular-nums text-[13px] font-bold text-[#0F5C58]">{patient.patient_number}</p>
                                                <h3 className="truncate text-base font-bold text-[#162220]">{patient.full_name}</h3>
                                            </div>
                                            <StatusTag tone={patient.has_nik ? 'success' : 'warning'}>
                                                {patient.has_nik ? 'NIK Lengkap' : 'NIK Kosong'}
                                            </StatusTag>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2 text-[14px] text-[#465753]">
                                            <span className="tabular-nums">{patient.date_of_birth ?? 'Tanggal lahir belum diisi'}</span>
                                            {patient.active_allergy_count > 0 && (
                                                <StatusTag tone="warning">{patient.active_allergy_count} Alergi Aktif</StatusTag>
                                            )}
                                        </div>

                                        <Button asChild variant="outline" className="w-full">
                                            <Link href={route('patients.show', patient.id)}>Buka Detail Pasien</Link>
                                        </Button>
                                    </article>
                                ))}
                            </div>
                        </>
                    )}
                </section>

                {/* Right: Registration form with duplicate check */}
                {canCreate && (
                    <aside className="order-first rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6 lg:order-last">
                        <div className="mb-4 space-y-1">
                            <h2 className="text-lg font-bold text-[#162220]">Daftarkan Pasien Baru</h2>
                            <p className="text-[14px] text-[#465753]">
                                Periksa potensi data ganda sebelum membuat profil pasien baru. Nomor RM akan diterbitkan otomatis.
                            </p>
                        </div>

                        {duplicates.length > 0 && (
                            <AlertBanner tone="warning" title="Ditemukan Potensi Pasien Duplikat" className="mb-4">
                                <ul className="mt-1 space-y-1.5 text-[14px]">
                                    {duplicates.map((item) => (
                                        <li key={item.id} className="flex flex-wrap items-center justify-between gap-2">
                                            <span>
                                                <strong className="tabular-nums">{item.patient_number}</strong> {item.full_name} ({item.reason})
                                            </span>
                                            <Link href={route('patients.show', item.id)} className="font-semibold text-[#0F5C58] underline">
                                                Lihat
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </AlertBanner>
                        )}

                        {checkedDupes && duplicates.length === 0 && (
                            <AlertBanner tone="success" className="mb-4">
                                Tidak ditemukan data pasien duplikat untuk nama/NIK yang dimasukkan.
                            </AlertBanner>
                        )}

                        <form onSubmit={submitCreate} className="space-y-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="pt-name">Nama Lengkap Pasien</Label>
                                <Input
                                    id="pt-name"
                                    value={form.data.full_name}
                                    onChange={(event) => form.setData('full_name', event.target.value)}
                                    placeholder="Sesuai identitas resmi pasien"
                                    required
                                />
                                {form.errors.full_name && <p className="text-[14px] font-medium text-[#912018]">{form.errors.full_name}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pt-nik">NIK (16 Digit, Opsional Sementara)</Label>
                                <Input
                                    id="pt-nik"
                                    value={form.data.nik}
                                    onChange={(event) => form.setData('nik', event.target.value.replace(/\D/g, '').slice(0, 16))}
                                    placeholder="Kosongkan bila bayi / kondisi darurat"
                                    inputMode="numeric"
                                    className="tabular-nums"
                                />
                                {form.errors.nik && <p className="text-[14px] font-medium text-[#912018]">{form.errors.nik}</p>}
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="pt-sex">Jenis Kelamin</Label>
                                    <select
                                        id="pt-sex"
                                        value={form.data.sex}
                                        onChange={(event) => form.setData('sex', event.target.value)}
                                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    >
                                        <option value="unknown">Belum Diketahui</option>
                                        <option value="male">Laki-laki</option>
                                        <option value="female">Perempuan</option>
                                    </select>
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="pt-dob">Tanggal Lahir</Label>
                                    <Input
                                        id="pt-dob"
                                        type="date"
                                        value={form.data.date_of_birth}
                                        onChange={(event) => form.setData('date_of_birth', event.target.value)}
                                        className="tabular-nums"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pt-phone">Nomor Telepon Utama (Opsional)</Label>
                                <Input
                                    id="pt-phone"
                                    type="tel"
                                    value={form.data.phone}
                                    onChange={(event) => form.setData('phone', event.target.value)}
                                    placeholder="Nomor telepon pasien atau keluarga"
                                    className="tabular-nums"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pt-address">Alamat (Opsional)</Label>
                                <Input
                                    id="pt-address"
                                    value={form.data.address}
                                    onChange={(event) => form.setData('address', event.target.value)}
                                    placeholder="Alamat tempat tinggal saat ini"
                                />
                            </div>

                            <Button type="button" variant="outline" className="w-full" onClick={checkPotentialDuplicates} disabled={checkingDupes}>
                                {checkingDupes && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>Periksa Potensi Duplikat</span>
                            </Button>

                            <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
                                {form.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                <span>Simpan Pasien Baru</span>
                            </Button>
                        </form>
                    </aside>
                )}
            </div>
        </ClinicShell>
    );
}
