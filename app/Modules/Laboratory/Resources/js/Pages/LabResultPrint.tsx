import { StatusTag } from '@/components/clinic/StatusTag';
import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/react';

interface LabResultPrintProps {
    clinic: { name: string; address: string | null; phone: string | null };
    order: {
        id: string;
        order_number: string;
        priority: string;
        status: string;
        ordered_by_name: string;
        ordered_at: string | null;
        completed_at: string | null;
        visit_number: string;
    };
    patient: {
        patient_number: string;
        full_name: string;
        sex: string | null;
        date_of_birth: string | null;
    };
    items: Array<{
        id: string;
        test_code: string;
        test_name: string;
        reference_range: string | null;
        result_text: string | null;
        result_numeric: number | null;
        result_unit: string | null;
        reference_min: number | null;
        reference_max: number | null;
        qualitative_flag: string | null;
        interpretation: string | null;
        status: string;
        validator_name: string;
        validated_at: string | null;
        versions: Array<{
            version_number: number;
            correction_reason: string;
            corrector_name: string;
            corrected_at: string | null;
        }>;
    }>;
}

export default function LabResultPrint({ clinic, order, patient, items }: LabResultPrintProps) {
    return (
        <div className="min-h-dvh bg-[#F8F9F7] px-4 py-6 text-[#162220] print:bg-white print:p-0">
            <Head title={`Hasil Lab ${order.order_number}`} />

            <div className="mx-auto max-w-[760px] space-y-4">
                <div className="flex flex-wrap gap-2 print:hidden">
                    <Button asChild variant="outline">
                        <Link href={route('lab.index', { order_id: order.id })}>Kembali ke Laboratorium</Link>
                    </Button>
                    <Button type="button" onClick={() => window.print()}>
                        Cetak Hasil Laboratorium
                    </Button>
                </div>

                <article className="space-y-5 rounded-[12px] border border-[#D5DFDC] bg-white p-6 print:rounded-none print:border-0 print:p-2">
                    <header className="space-y-1 border-b border-[#D5DFDC] pb-4 text-center">
                        <p className="text-xl font-bold text-[#162220]">{clinic.name}</p>
                        {clinic.address && <p className="text-[13px] text-[#465753]">{clinic.address}</p>}
                        {clinic.phone && <p className="tabular-nums text-[13px] text-[#465753]">{clinic.phone}</p>}
                        <p className="pt-2 text-base font-bold text-[#0F5C58]">Lembar Hasil Pemeriksaan Laboratorium</p>
                    </header>

                    <dl className="grid gap-3 text-[14px] sm:grid-cols-2">
                        <div>
                            <dt className="text-[12px] text-[#465753]">Nama Pasien</dt>
                            <dd className="font-bold">{patient.full_name}</dd>
                        </div>
                        <div>
                            <dt className="text-[12px] text-[#465753]">No. RM</dt>
                            <dd className="tabular-nums font-semibold">{patient.patient_number}</dd>
                        </div>
                        <div>
                            <dt className="text-[12px] text-[#465753]">No. Order / Kunjungan</dt>
                            <dd className="tabular-nums font-semibold">
                                {order.order_number} / {order.visit_number}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-[12px] text-[#465753]">Dokter Pengirim</dt>
                            <dd className="font-medium">{order.ordered_by_name}</dd>
                        </div>
                    </dl>

                    {items.length === 0 ? (
                        <p className="rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-4 text-[14px] text-[#465753]">
                            Belum ada hasil pemeriksaan yang divalidasi untuk dicetak.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-left text-[14px]">
                                <thead>
                                    <tr className="border-y border-[#D5DFDC] bg-[#F8F9F7] text-[13px] text-[#465753]">
                                        <th className="px-3 py-2.5">Pemeriksaan</th>
                                        <th className="px-3 py-2.5">Hasil</th>
                                        <th className="px-3 py-2.5">Rentang Rujukan</th>
                                        <th className="px-3 py-2.5">Status</th>
                                        <th className="px-3 py-2.5">Validator</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-[#D5DFDC]">
                                    {items.map((item) => (
                                        <tr key={item.id} className="align-top">
                                            <td className="px-3 py-3">
                                                <p className="font-semibold text-[#162220]">{item.test_name}</p>
                                                <p className="tabular-nums text-[12px] text-[#465753]">{item.test_code}</p>
                                                {item.interpretation && <p className="mt-1 text-[12px] text-[#465753]">{item.interpretation}</p>}
                                                {item.versions.length > 0 && (
                                                    <p className="mt-1 text-[12px] text-[#8C3F16]">
                                                        Terkoreksi ({item.versions.length} versi):{' '}
                                                        {item.versions[item.versions.length - 1].correction_reason}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-3 tabular-nums font-bold">
                                                {item.result_numeric !== null
                                                    ? `${item.result_numeric} ${item.result_unit ?? ''}`
                                                    : item.result_text ?? '-'}
                                            </td>
                                            <td className="px-3 py-3 tabular-nums text-[#465753]">
                                                {item.reference_min !== null || item.reference_max !== null
                                                    ? `${item.reference_min ?? '-'} s.d. ${item.reference_max ?? '-'} ${item.result_unit ?? ''}`
                                                    : item.reference_range ?? '-'}
                                            </td>
                                            <td className="px-3 py-3">
                                                <StatusTag tone={item.status === 'corrected' ? 'warning' : 'success'}>
                                                    {item.status === 'corrected' ? 'Terkoreksi' : 'Final'}
                                                </StatusTag>
                                            </td>
                                            <td className="px-3 py-3 text-[13px]">
                                                <p className="font-medium">{item.validator_name}</p>
                                                <p className="tabular-nums text-[12px] text-[#465753]">
                                                    {item.validated_at ? new Date(item.validated_at).toLocaleString('id-ID') : '-'}
                                                </p>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    <p className="border-t border-[#D5DFDC] pt-3 text-center text-[12px] text-[#465753]">
                        Dokumen ini hanya memuat hasil laboratorium yang telah divalidasi oleh petugas berwenang.
                    </p>
                </article>
            </div>
        </div>
    );
}
