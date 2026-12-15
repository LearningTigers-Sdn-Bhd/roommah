import { useForm } from '@inertiajs/react';
import {
    previewParty,
    updateParty,
} from '@/actions/App/Http/Controllers/Reservations/ReservationUnitController';
import { MoneyText } from '@/components/app/money-text';
import { Input } from '@/components/ui/input';
import type { Detail, Unit } from '@/features/reservations/detail-access';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';
import { useDetailPreview } from '@/features/reservations/detail-preview';

export function UnitPartyDialog({
    detail,
    unit,
    onClose,
}: {
    detail: Detail;
    unit: Unit;
    onClose: () => void;
}) {
    const form = useForm({
        adults: String(unit.adults),
        child_ages: unit.childAges.join(', '),
    });
    const parsedAges = form.data.child_ages
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean)
        .map(Number)
        .filter((n) => Number.isInteger(n) && n >= 0);

    const preview = useDetailPreview<{ before: string; after: string }>(
        form.data,
    );
    const unitParams = { ...detail.params, unit: unit.id };

    form.transform((values) => ({
        adults: Number(values.adults),
        child_ages: parsedAges,
        expected_after: preview.preview?.after,
    }));

    return (
        <DetailDialog
            title={`Edit party · #${unit.id}`}
            description="Preview the rate difference before saving guest counts."
            label={preview.preview ? 'Save party' : 'Preview rate change'}
            form={form}
            action={updateParty(unitParams)}
            fields={['adults', 'child_ages']}
            pending={preview.pending}
            errors={preview.errors ?? form.errors}
            preview={
                preview.preview
                    ? undefined
                    : () =>
                          void preview.load(previewParty(unitParams), {
                              adults: Number(form.data.adults),
                              child_ages: parsedAges,
                          })
            }
            onClose={onClose}
        >
            <DetailField
                id="party_adults"
                label="Adults"
                error={preview.errors?.adults ?? form.errors.adults}
            >
                <Input
                    id="party_adults"
                    type="number"
                    min={1}
                    max={20}
                    value={form.data.adults}
                    onChange={(e) => form.setData('adults', e.target.value)}
                />
            </DetailField>
            <DetailField
                id="party_child_ages"
                label="Child ages (comma-separated, optional)"
                error={preview.errors?.child_ages ?? form.errors.child_ages}
            >
                <Input
                    id="party_child_ages"
                    placeholder="e.g. 5, 9"
                    value={form.data.child_ages}
                    onChange={(e) => form.setData('child_ages', e.target.value)}
                />
            </DetailField>
            {preview.preview && (
                <div
                    role="status"
                    className="rounded-lg border bg-muted/40 p-3 text-sm"
                >
                    Current total:{' '}
                    <MoneyText
                        amount={preview.preview.before}
                        {...detail.money}
                    />{' '}
                    → New total:{' '}
                    <MoneyText
                        amount={preview.preview.after}
                        {...detail.money}
                    />
                </div>
            )}
        </DetailDialog>
    );
}
