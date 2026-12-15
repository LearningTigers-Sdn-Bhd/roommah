import { useForm } from '@inertiajs/react';
import { updateRemarks } from '@/actions/App/Http/Controllers/Reservations/ReservationDetailsController';
import { Textarea } from '@/components/ui/textarea';
import type { DetailFormProps } from '@/features/reservations/detail-access';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';

const remarkKinds = ['housekeeping', 'dietary', 'package', 'payment'] as const;

export function DetailRemarksDialog({ detail, onClose }: DetailFormProps) {
    const form = useForm({
        remarks: Object.fromEntries(
            remarkKinds.map((kind) => [kind, detail.page.remarks[kind] ?? '']),
        ),
    });

    return (
        <DetailDialog
            title="Edit remarks"
            description="Leave a category blank to clear its remark."
            label="Save remarks"
            action={updateRemarks(detail.params)}
            form={form}
            onClose={onClose}
            fields={remarkKinds.map((kind) => 'remarks.' + kind)}
        >
            {remarkKinds.map((kind) => (
                <DetailField
                    key={kind}
                    id={kind}
                    label={kind[0].toUpperCase() + kind.slice(1)}
                    error={form.errors[`remarks.${kind}`]}
                >
                    <Textarea
                        id={kind}
                        maxLength={2000}
                        value={form.data.remarks[kind]}
                        onChange={(e) =>
                            form.setData('remarks', {
                                ...form.data.remarks,
                                [kind]: e.target.value,
                            })
                        }
                    />
                </DetailField>
            ))}
        </DetailDialog>
    );
}
