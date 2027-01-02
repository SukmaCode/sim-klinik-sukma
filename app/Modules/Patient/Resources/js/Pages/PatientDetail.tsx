import { AlertBanner } from '@/components/clinic/AlertBanner';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Loader2, X } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface PatientProfile {
    id: string;
    patient_number: string;
    full_name: string;
    preferred_name: string | null;
    sex: string | null;
    date_of_birth: string | null;
    place_of_birth: string | null;
    marital_status: string | null;
    occupation: string | null;
    blood_type: string | null;
    address: string | null;
    city: string | null;
    province: string | null;
    postal_code: string | null;
    status: string;
    merged_into_patient_id: string | null;
    notes: string | null;
    has_nik: boolean;
    masked_nik: string | null;
}

interface ContactItem {
    id: string;
    contact_type: string;
    contact_name: string | null;
    contact_value: string;
    relationship: string | null;
    is_primary: boolean;
}

interface AllergyItem {
    id: string;
    allergen: string;
    reaction: string | null;
    severity: string | null;
    notes: string | null;
    is_active: boolean;
    recorded_at: string | null;
}

interface VisitSummary {
    id: string;
    visit_number: string;
    visit_type: string;
    status: string;
    payment_guarantee: string | null;
    registered_at: string;
}

interface DocumentItem {
    id: string;
    document_type: string;
    original_filename: string;
    file_size_bytes: number;
    notes: string | null;
    uploader_name: string;
    uploaded_at: string | null;
}

interface MergeCandidate {
    id: string;
    patient_number: string;
    full_name: string;
    date_of_birth: string | null;
}

interface PatientDetailProps {
    patient: PatientProfile;
    contacts: ContactItem[];
    allergies: AllergyItem[];
    visits: VisitSummary[];
    documents?: DocumentItem[];
    mergeCandidates: MergeCandidate[];
    canUpdate: boolean;
    canMerge: boolean;
}

const CONTACT_LABELS: Record<string, string> = {
    phone: 'Telepon',
    email: 'Email',
    emergency_contact: 'Kontak Darurat',
    other: 'Lainnya',
};

const SEVERITY_LABELS: Record<string, string> = {
    mild: 'Ringan',
    moderate: 'Sedang',
    severe: 'Berat',
    unknown: 'Belum Diketahui',
};

export default function PatientDetail({ patient, contacts, allergies, visits, documents = [], mergeCandidates, canUpdate, canMerge }: PatientDetailProps) {
    const [mergeOpen, setMergeOpen] = useState(false);

    const activeAllergies = allergies.filter((item) => item.is_active);

    const profileForm = useForm({
        full_name: patient.full_name,
        nik: '',
        sex: patient.sex ?? 'unknown',
        date_of_birth: patient.date_of_birth ?? '',
        place_of_birth: patient.place_of_birth ?? '',
        blood_type: patient.blood_type ?? '',
        occupation: patient.occupation ?? '',
        address: patient.address ?? '',
        notes: patient.notes ?? '',
    });

    const contactForm = useForm({
        contact_type: 'emergency_contact',
        contact_name: '',
        contact_value: '',
        relationship: '',
    });

    const allergyForm = useForm({
        allergen: '',
        severity: 'moderate',
        reaction: '',
        notes: '',
    });

    const mergeForm = useForm({
        target_patient_id: mergeCandidates[0]?.id ?? '',
        reason: '',
    });

    const docForm = useForm<{ document_type: string; file: File | null; notes: string }>({
        document_type: 'ktp',
        file: null,
        notes: '',
    });

    useEffect(() => {
        if (!mergeOpen) return;

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setMergeOpen(false);
        };

        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [mergeOpen]);

    const submitProfile: FormEventHandler = (event) => {
        event.preventDefault();
        profileForm.put(route('patients.update', patient.id), {
            preserveScroll: true,
            onSuccess: () => profileForm.setData('nik', ''),
        });
    };

    const submitContact: FormEventHandler = (event) => {
        event.preventDefault();
        contactForm.post(route('patients.contacts.store', patient.id), {
            preserveScroll: true,
            onSuccess: () => contactForm.reset('contact_name', 'contact_value', 'relationship'),
        });
    };

    const submitAllergy: FormEventHandler = (event) => {
        event.preventDefault();
        allergyForm.post(route('patients.allergies.store', patient.id), {
            preserveScroll: true,
            onSuccess: () => allergyForm.reset('allergen', 'reaction', 'notes'),
        });
    };

    const submitMerge: FormEventHandler = (event) => {
        event.preventDefault();
        mergeForm.post(route('patients.merge', patient.id), {
            preserveScroll: true,
        });
    };

    const submitDoc: FormEventHandler = (event) => {
        event.preventDefault();
        docForm.post(route('patients.documents.store', patient.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => docForm.reset('file', 'notes'),
        });
    };

    return (
        <ClinicShell
            title={patient.full_name}
            subtitle={`No. RM: ${patient.patient_number} | ${patient.has_nik ? `NIK: ${patient.masked_nik}` : 'NIK belum dilengkapi'}`}
            actions={
                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="outline">
                        <Link href={route('patients.index')}>Kembali ke Data Pasien</Link>
                    </Button>
                    {canMerge && patient.status !== 'merged' && mergeCandidates.length > 0 && (
                        <Button type="button" variant="outline" onClick={() => setMergeOpen(true)}>
                            Gabungkan Data Duplikat
                        </Button>
                    )}
                </div>
            }
        >
            <Head title={`Pasien ${patient.patient_number}`} />

            {patient.status === 'merged' && (
                <AlertBanner tone="warning" title="Data Pasien Sudah Digabungkan">
                    Rekam pasien ini tidak lagi aktif karena telah digabungkan ke data pasien utama.
                    {patient.merged_into_patient_id && (
                        <>
                            {' '}
                            <Link href={route('patients.show', patient.merged_into_patient_id)} className="font-semibold underline">
                                Buka data pasien utama
                            </Link>
                            .
                        </>
                    )}
                </AlertBanner>
            )}

            {activeAllergies.length > 0 && (
                <AlertBanner tone="warning" title={`Peringatan Alergi Aktif (${activeAllergies.length})`}>
                    {activeAllergies.map((item) => `${item.allergen} (${SEVERITY_LABELS[item.severity ?? 'unknown'] ?? 'Belum diketahui'})`).join(', ')}
                </AlertBanner>
            )}

            <div className="grid gap-6 lg:grid-cols-[58fr_42fr]">
                {/* Left: Administrative profile & visit history */}
                <div className="space-y-6">
                    <section className="rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-lg font-bold text-[#162220]">Identitas Administratif</h2>
                            <StatusTag tone={patient.has_nik ? 'success' : 'warning'}>
                                {patient.has_nik ? 'NIK Lengkap' : 'NIK Belum Dilengkapi'}
                            </StatusTag>
                        </div>

                        <form onSubmit={submitProfile} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="pd-name">Nama Lengkap</Label>
                                    <Input
                                        id="pd-name"
                                        value={profileForm.data.full_name}
                                        onChange={(event) => profileForm.setData('full_name', event.target.value)}
                                        disabled={!canUpdate || patient.status === 'merged'}
                                        required
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="pd-nik">{patient.has_nik ? 'Perbarui NIK (Opsional)' : 'Lengkapi NIK (16 Digit)'}</Label>
                                    <Input
                                        id="pd-nik"
                                        value={profileForm.data.nik}
                                        onChange={(event) => profileForm.setData('nik', event.target.value.replace(/\D/g, '').slice(0, 16))}
                                        placeholder={patient.masked_nik ?? 'Masukkan 16 digit NIK'}
                                        className="tabular-nums"
                                        disabled={!canUpdate || patient.status === 'merged'}
                                    />
                                    {profileForm.errors.nik && <p className="text-[14px] font-medium text-[#912018]">{profileForm.errors.nik}</p>}
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="space-y-1.5">
                                    <Label htmlFor="pd-sex">Jenis Kelamin</Label>
                                    <select
                                        id="pd-sex"
                                        value={profileForm.data.sex}
                                        onChange={(event) => profileForm.setData('sex', event.target.value)}
                                        disabled={!canUpdate || patient.status === 'merged'}
                                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    >
                                        <option value="unknown">Belum Diketahui</option>
                                        <option value="male">Laki-laki</option>
                                        <option value="female">Perempuan</option>
                                    </select>
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="pd-dob">Tanggal Lahir</Label>
                                    <Input
                                        id="pd-dob"
                                        type="date"
                                        value={profileForm.data.date_of_birth}
                                        onChange={(event) => profileForm.setData('date_of_birth', event.target.value)}
                                        disabled={!canUpdate || patient.status === 'merged'}
                                        className="tabular-nums"
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label htmlFor="pd-blood">Gol. Darah</Label>
                                    <Input
                                        id="pd-blood"
                                        value={profileForm.data.blood_type}
                                        onChange={(event) => profileForm.setData('blood_type', event.target.value)}
                                        placeholder="A / B / AB / O"
                                        disabled={!canUpdate || patient.status === 'merged'}
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pd-address">Alamat Lengkap</Label>
                                <Input
                                    id="pd-address"
                                    value={profileForm.data.address}
                                    onChange={(event) => profileForm.setData('address', event.target.value)}
                                    disabled={!canUpdate || patient.status === 'merged'}
                                />
                            </div>

                            {canUpdate && patient.status !== 'merged' && (
                                <Button type="submit" size="lg" disabled={profileForm.processing}>
                                    {profileForm.processing && <Loader2 className="size-4 animate-spin stroke-[2]" aria-hidden="true" />}
                                    <span>Simpan Perubahan Pasien</span>
                                </Button>
                            )}
                        </form>
                    </section>

                    <section className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Riwayat Kunjungan</h2>
                        {visits.length === 0 ? (
                            <p className="text-[15px] text-[#465753]">Pasien belum memiliki riwayat kunjungan rawat jalan.</p>
                        ) : (
                            <div className="space-y-2.5">
                                {visits.map((visit) => (
                                    <div
                                        key={visit.id}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-4 py-3 text-[14px]"
                                    >
                                        <div>
                                            <p className="tabular-nums font-semibold text-[#162220]">{visit.visit_number}</p>
                                            <p className="tabular-nums text-[#465753]">{new Date(visit.registered_at).toLocaleString('id-ID')}</p>
                                        </div>
                                        <StatusTag tone="teal">{visit.status}</StatusTag>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>

                {/* Right: Allergies & Contacts */}
                <div className="space-y-6">
                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Alergi Pasien</h2>

                        {allergies.length === 0 ? (
                            <p className="text-[15px] text-[#465753]">Belum ada catatan alergi untuk pasien ini.</p>
                        ) : (
                            <div className="space-y-2.5">
                                {allergies.map((allergy) => (
                                    <div
                                        key={allergy.id}
                                        className="flex flex-col gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3.5 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="font-semibold text-[#162220]">{allergy.allergen}</p>
                                                <StatusTag tone={allergy.is_active ? 'warning' : 'neutral'}>
                                                    {allergy.is_active ? SEVERITY_LABELS[allergy.severity ?? 'unknown'] : 'Nonaktif'}
                                                </StatusTag>
                                            </div>
                                            {allergy.reaction && <p className="text-[14px] text-[#465753]">Reaksi: {allergy.reaction}</p>}
                                        </div>
                                        {canUpdate && patient.status !== 'merged' && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.patch(route('patients.allergies.toggle', [patient.id, allergy.id]), {}, { preserveScroll: true })
                                                }
                                            >
                                                {allergy.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                            </Button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}

                        {canUpdate && patient.status !== 'merged' && (
                            <form onSubmit={submitAllergy} className="space-y-3 border-t border-[#D5DFDC] pt-4">
                                <h3 className="text-[15px] font-semibold text-[#162220]">Tambah Catatan Alergi</h3>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="space-y-1">
                                        <Label htmlFor="al-name">Pemicu / Zat</Label>
                                        <Input
                                            id="al-name"
                                            value={allergyForm.data.allergen}
                                            onChange={(event) => allergyForm.setData('allergen', event.target.value)}
                                            placeholder="Contoh: Penisilin"
                                            required
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="al-sev">Keparahan</Label>
                                        <select
                                            id="al-sev"
                                            value={allergyForm.data.severity}
                                            onChange={(event) => allergyForm.setData('severity', event.target.value)}
                                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                        >
                                            <option value="mild">Ringan</option>
                                            <option value="moderate">Sedang</option>
                                            <option value="severe">Berat</option>
                                            <option value="unknown">Belum Diketahui</option>
                                        </select>
                                    </div>
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="al-react">Reaksi (Opsional)</Label>
                                    <Input
                                        id="al-react"
                                        value={allergyForm.data.reaction}
                                        onChange={(event) => allergyForm.setData('reaction', event.target.value)}
                                        placeholder="Misal: Gatal, ruam, sesak napas"
                                    />
                                </div>
                                <Button type="submit" variant="secondary" className="w-full" disabled={allergyForm.processing}>
                                    Simpan Alergi
                                </Button>
                            </form>
                        )}
                    </section>

                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Kontak &amp; Kontak Darurat</h2>

                        {contacts.length === 0 ? (
                            <p className="text-[15px] text-[#465753]">Belum ada kontak pasien tercatat.</p>
                        ) : (
                            <div className="space-y-2.5">
                                {contacts.map((contact) => (
                                    <div
                                        key={contact.id}
                                        className="flex items-start justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3.5"
                                    >
                                        <div className="min-w-0">
                                            <p className="text-[13px] font-semibold text-[#0F5C58]">
                                                {CONTACT_LABELS[contact.contact_type] ?? contact.contact_type}
                                                {contact.relationship ? ` (${contact.relationship})` : ''}
                                            </p>
                                            <p className="tabular-nums font-semibold text-[#162220]">{contact.contact_value}</p>
                                            {contact.contact_name && <p className="text-[14px] text-[#465753]">{contact.contact_name}</p>}
                                        </div>
                                        {canUpdate && patient.status !== 'merged' && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.delete(route('patients.contacts.destroy', [patient.id, contact.id]), {
                                                        preserveScroll: true,
                                                    })
                                                }
                                            >
                                                Hapus
                                            </Button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}

                        {canUpdate && patient.status !== 'merged' && (
                            <form onSubmit={submitContact} className="space-y-3 border-t border-[#D5DFDC] pt-4">
                                <h3 className="text-[15px] font-semibold text-[#162220]">Tambah Kontak</h3>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="space-y-1">
                                        <Label htmlFor="ct-type">Jenis</Label>
                                        <select
                                            id="ct-type"
                                            value={contactForm.data.contact_type}
                                            onChange={(event) => contactForm.setData('contact_type', event.target.value)}
                                            className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                        >
                                            <option value="phone">Telepon Pasien</option>
                                            <option value="emergency_contact">Kontak Darurat</option>
                                            <option value="email">Email</option>
                                        </select>
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="ct-rel">Hubungan</Label>
                                        <Input
                                            id="ct-rel"
                                            value={contactForm.data.relationship}
                                            onChange={(event) => contactForm.setData('relationship', event.target.value)}
                                            placeholder="Orang tua / Pasangan"
                                        />
                                    </div>
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="ct-val">Nomor / Email</Label>
                                    <Input
                                        id="ct-val"
                                        value={contactForm.data.contact_value}
                                        onChange={(event) => contactForm.setData('contact_value', event.target.value)}
                                        placeholder="Masukkan nomor telepon atau email"
                                        className="tabular-nums"
                                        required
                                    />
                                </div>
                                <Button type="submit" variant="secondary" className="w-full" disabled={contactForm.processing}>
                                    Simpan Kontak
                                </Button>
                            </form>
                        )}
                    </section>

                    <section className="space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-bold text-[#162220]">Berkas Digital Pasien ({documents.length})</h2>
                        {documents.length === 0 ? (
                            <p className="text-[15px] text-[#465753]">Belum ada dokumen terunggah untuk pasien ini.</p>
                        ) : (
                            <div className="space-y-2.5">
                                {documents.map((doc) => (
                                    <div key={doc.id} className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-3 text-[14px]">
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-[#162220]">{doc.original_filename}</p>
                                            <p className="tabular-nums text-[12px] text-[#465753]">
                                                {doc.document_type} | {Math.max(1, Math.round(doc.file_size_bytes / 1024))} KB | {doc.uploader_name}
                                            </p>
                                        </div>
                                        <div className="flex gap-2">
                                            <Button asChild size="sm" variant="outline">
                                                <a href={route('patients.documents.download', [patient.id, doc.id])}>Unduh</a>
                                            </Button>
                                            {canUpdate && patient.status !== 'merged' && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() =>
                                                        router.delete(route('patients.documents.destroy', [patient.id, doc.id]), {
                                                            preserveScroll: true,
                                                        })
                                                    }
                                                >
                                                    Hapus
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}

                        {canUpdate && patient.status !== 'merged' && (
                            <form onSubmit={submitDoc} className="space-y-3 border-t border-[#D5DFDC] pt-4">
                                <h3 className="text-[15px] font-semibold text-[#162220]">Unggah Berkas (PDF / JPG / PNG, maks 5 MB)</h3>
                                <div className="space-y-1">
                                    <Label htmlFor="doc-type">Jenis Dokumen</Label>
                                    <select
                                        id="doc-type"
                                        value={docForm.data.document_type}
                                        onChange={(e) => docForm.setData('document_type', e.target.value)}
                                        className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                    >
                                        <option value="ktp">KTP / Identitas</option>
                                        <option value="bpjs">Kartu BPJS / Asuransi</option>
                                        <option value="referral">Surat Rujukan</option>
                                        <option value="lab_external">Hasil Lab Eksternal</option>
                                        <option value="other">Lainnya</option>
                                    </select>
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="doc-file">Pilih Berkas</Label>
                                    <input
                                        id="doc-file"
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        onChange={(e) => docForm.setData('file', e.target.files?.[0] ?? null)}
                                        className="block w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 py-2.5 text-[14px] text-[#162220]"
                                        required
                                    />
                                    {docForm.errors.file && <p className="text-[13px] text-[#912018]">{docForm.errors.file}</p>}
                                </div>
                                <Button type="submit" variant="secondary" className="w-full" disabled={docForm.processing || !docForm.data.file}>
                                    Unggah ke Penyimpanan Privat
                                </Button>
                            </form>
                        )}
                    </section>
                </div>
            </div>

            {mergeOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="merge-title">
                    <div className="fixed inset-0 bg-[#162220]/45" onClick={() => setMergeOpen(false)} />
                    <form
                        onSubmit={submitMerge}
                        className="relative z-10 w-full max-w-[480px] space-y-4 rounded-[12px] border border-[#D5DFDC] bg-white p-6 shadow-lg"
                    >
                        <div className="flex items-start justify-between gap-3">
                            <h2 id="merge-title" className="text-lg font-bold text-[#162220]">
                                Gabungkan Data Pasien Duplikat
                            </h2>
                            <Button type="button" variant="outline" size="sm" onClick={() => setMergeOpen(false)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>

                        <AlertBanner tone="warning">
                            Data <strong className="tabular-nums">{patient.patient_number}</strong> akan ditandai sebagai{' '}
                            <strong>merged</strong> dan tidak dapat digunakan untuk kunjungan baru. Kontak dan alergi aktif disalin ke pasien tujuan.
                        </AlertBanner>

                        <div className="space-y-1.5">
                            <Label htmlFor="mg-target">Pasien Utama Tujuan</Label>
                            <select
                                id="mg-target"
                                value={mergeForm.data.target_patient_id}
                                onChange={(event) => mergeForm.setData('target_patient_id', event.target.value)}
                                className="flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3 text-base text-[#162220]"
                                required
                            >
                                {mergeCandidates.map((candidate) => (
                                    <option key={candidate.id} value={candidate.id}>
                                        {candidate.patient_number} - {candidate.full_name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="mg-reason">Alasan Penggabungan (Wajib Audit)</Label>
                            <Input
                                id="mg-reason"
                                value={mergeForm.data.reason}
                                onChange={(event) => mergeForm.setData('reason', event.target.value)}
                                placeholder="Jelaskan alasan penggabungan data duplikat"
                                required
                            />
                            {mergeForm.errors.reason && <p className="text-[14px] font-medium text-[#912018]">{mergeForm.errors.reason}</p>}
                        </div>

                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <Button type="button" variant="outline" onClick={() => setMergeOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" variant="destructive" disabled={mergeForm.processing}>
                                Konfirmasi Gabungkan
                            </Button>
                        </div>
                    </form>
                </div>
            )}
        </ClinicShell>
    );
}
