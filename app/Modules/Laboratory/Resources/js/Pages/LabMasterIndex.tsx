import { DataState } from '@/components/clinic/DataState';
import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ClinicShell from '@/layouts/clinic-shell';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface LabTestRow {
    id: string;
    test_code: string;
    name: string;
    specimen_type: string | null;
    default_unit: string | null;
    reference_range: string | null;
    default_price: number;
    is_active: boolean;
}

interface LabMasterIndexProps {
    tests: LabTestRow[];
    canManage: boolean;
}

function formatRupiah(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value);
}

export default function LabMasterIndex({ tests, canManage }: LabMasterIndexProps) {
    const [editingId, setEditingId] = useState<string | null>(null);

    const form = useForm({
        test_code: '',
        name: '',
        specimen_type: '',
        default_unit: '',
        reference_range: '',
        default_price: '0',
        is_active: true,
    });

    const resetForm = () => {
        setEditingId(null);
        form.setData({
            test_code: '',
            name: '',
            specimen_type: '',
            default_unit: '',
            reference_range: '',
            default_price: '0',
            is_active: true,
        });
    };

    const loadForEdit = (test: LabTestRow) => {
        setEditingId(test.id);
        form.setData({
            test_code: test.test_code,
            name: test.name,
            specimen_type: test.specimen_type ?? '',
            default_unit: test.default_unit ?? '',
            reference_range: test.reference_range ?? '',
            default_price: String(test.default_price),
            is_active: test.is_active,
        });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const opts = {
            preserveScroll: true,
            onSuccess: () => resetForm(),
        };
        if (editingId) {
            form.put(route('lab.tests.update', editingId), opts);
        } else {
            form.post(route('lab.tests.store'), opts);
        }
    };

    return (
        <ClinicShell
            title="Master Pemeriksaan Laboratorium"
            subtitle="Katalog jenis pemeriksaan, spesimen, rentang rujukan, dan tarif dasar pemeriksaan."
            actions={
                <Button asChild variant="outline">
                    <Link href={route('lab.index')}>Kembali ke Antrean Lab</Link>
                </Button>
            }
        >
            <Head title="Master Pemeriksaan Lab" />

            <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
                <section className="space-y-3">
                    {tests.length === 0 ? (
                        <DataState
                            variant="empty"
                            title="Belum ada master pemeriksaan laboratorium"
                            description="Tambahkan jenis pemeriksaan melalui formulir di samping."
                        />
                    ) : (
                        <div className="space-y-2.5">
                            {tests.map((test) => (
                                <article
                                    key={test.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-4"
                                >
                                    <div>
                                        <p className="tabular-nums text-[12px] font-semibold text-[#0F5C58]">{test.test_code}</p>
                                        <h2 className="text-base font-bold text-[#162220]">{test.name}</h2>
                                        <p className="text-[14px] text-[#465753]">
                                            Spesimen: {test.specimen_type ?? '-'} | Rujukan: {test.reference_range ?? '-'}
                                        </p>
                                        <p className="tabular-nums text-[14px] font-semibold text-[#162220]">
                                            {formatRupiah(test.default_price)}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <StatusTag tone={test.is_active ? 'success' : 'neutral'}>
                                            {test.is_active ? 'Aktif' : 'Nonaktif'}
                                        </StatusTag>
                                        {canManage && (
                                            <Button type="button" variant="outline" size="sm" onClick={() => loadForEdit(test)}>
                                                Ubah
                                            </Button>
                                        )}
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                {canManage && (
                    <form onSubmit={submit} className="space-y-3 rounded-[12px] border border-[#D5DFDC] bg-white p-5">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="text-lg font-bold text-[#162220]">{editingId ? 'Ubah Pemeriksaan' : 'Tambah Pemeriksaan'}</h2>
                            {editingId && (
                                <Button type="button" variant="outline" size="sm" onClick={resetForm}>
                                    Batal
                                </Button>
                            )}
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="lt-code">Kode Pemeriksaan</Label>
                            <Input
                                id="lt-code"
                                value={form.data.test_code}
                                onChange={(e) => form.setData('test_code', e.target.value)}
                                disabled={editingId !== null}
                                placeholder="Mis. LAB-HB"
                                required
                            />
                            {form.errors.test_code && <p className="text-[13px] text-[#912018]">{form.errors.test_code}</p>}
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="lt-name">Nama Pemeriksaan</Label>
                            <Input id="lt-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="lt-spec">Jenis Spesimen</Label>
                            <Input
                                id="lt-spec"
                                value={form.data.specimen_type}
                                onChange={(e) => form.setData('specimen_type', e.target.value)}
                                placeholder="Mis. Darah EDTA"
                            />
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <Label htmlFor="lt-unit">Satuan</Label>
                                <Input
                                    id="lt-unit"
                                    value={form.data.default_unit}
                                    onChange={(e) => form.setData('default_unit', e.target.value)}
                                    placeholder="mg/dL"
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="lt-price">Tarif (Rp)</Label>
                                <Input
                                    id="lt-price"
                                    type="number"
                                    min="0"
                                    value={form.data.default_price}
                                    onChange={(e) => form.setData('default_price', e.target.value)}
                                    className="tabular-nums"
                                    required
                                />
                            </div>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="lt-ref">Rentang Rujukan</Label>
                            <Input
                                id="lt-ref"
                                value={form.data.reference_range}
                                onChange={(e) => form.setData('reference_range', e.target.value)}
                                placeholder="Mis. 70 - 140 mg/dL"
                            />
                        </div>
                        <label className="flex min-h-[44px] cursor-pointer items-center gap-2 text-[14px] text-[#162220]">
                            <input
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(e) => form.setData('is_active', e.target.checked)}
                                className="h-4 w-4 accent-[#0F5C58]"
                            />
                            <span>Pemeriksaan aktif</span>
                        </label>
                        <Button type="submit" className="w-full" disabled={form.processing}>
                            {editingId ? 'Simpan Perubahan' : 'Simpan Pemeriksaan'}
                        </Button>
                    </form>
                )}
            </div>
        </ClinicShell>
    );
}
