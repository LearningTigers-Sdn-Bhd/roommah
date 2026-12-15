import { useForm } from '@inertiajs/react';
import {
    preview as previewPrice,
    update as updatePrice,
} from '@/actions/App/Http/Controllers/Reservations/ReservationUnitPriceController';
import { MoneyInput } from '@/components/app/money-input';
import { MoneyText } from '@/components/app/money-text';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Detail, Unit } from '@/features/reservations/detail-access';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';
import { useDetailPreview } from '@/features/reservations/detail-preview';

export function UnitPriceDialog({
    detail,
    unit,
    onClose,
}: {
    detail: Detail;
    unit: Unit;
    onClose: () => void;
}) {
    const form = useForm({
        night_ids: unit.nights.map((n) => n.id),
        price: unit.nights[0]?.amount ?? '',
        reason: '',
    });
    const preview = useDetailPreview<{
        difference: string | null;
        charged_nights: string[];
        scheduled_nights: string[];
    }>(form.data);
    const unitParams = { ...detail.params, unit: unit.id };

    form.transform((values) => ({
        ...values,
        expected_difference: preview.preview?.difference ?? undefined,
    }));

    return (
        <DetailDialog
            title={`Change nightly rate · #${unit.id}`}
            description="Select nights and preview the folio impact before applying."
            label={preview.preview ? 'Apply rate change' : 'Preview impact'}
            form={form}
            action={updatePrice(unitParams)}
            fields={['night_ids', 'price', 'reason']}
            pending={preview.pending}
            errors={preview.errors ?? form.errors}
            disabled={form.data.night_ids.length === 0 || !form.data.price}
            preview={
                preview.preview
                    ? undefined
                    : () =>
                          void preview.load(previewPrice(unitParams), {
                              night_ids: form.data.night_ids,
                              price: form.data.price,
                          })
            }
            onClose={onClose}
        >
            <div className="space-y-2">
                <span className="text-sm font-medium">Nights</span>
                <div className="grid max-h-40 gap-2 overflow-y-auto rounded-lg border p-3">
                    {unit.nights.map((night) => {
                        const checked = form.data.night_ids.includes(night.id);
                        return (
                            <Label
                                key={night.id}
                                htmlFor={`night-${night.id}`}
                                className="flex items-center justify-between gap-2 font-normal"
                            >
                                <span className="flex items-center gap-2">
                                    <Checkbox
                                        id={`night-${night.id}`}
                                        checked={checked}
                                        onCheckedChange={(on) =>
                                            form.setData(
                                                'night_ids',
                                                on === true
                                                    ? [
                                                          ...form.data
                                                              .night_ids,
                                                          night.id,
                                                      ]
                                                    : form.data.night_ids.filter(
                                                          (id) =>
                                                              id !== night.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span className="tabular-nums">
                                        {night.date}
                                    </span>
                                </span>
                                <MoneyText
                                    amount={night.amount}
                                    {...detail.money}
                                />
                            </Label>
                        );
                    })}
                </div>
            </div>
            <DetailField
                id="new_night_price"
                label="New nightly rate"
                error={preview.errors?.price ?? form.errors.price}
            >
                <MoneyInput
                    id="new_night_price"
                    currency={detail.money.currency}
                    decimals={detail.money.decimals}
                    value={form.data.price}
                    onValueChange={(value) => form.setData('price', value)}
                />
            </DetailField>
            <DetailField
                id="price_reason"
                label="Reason"
                error={form.errors.reason}
            >
                <Input
                    id="price_reason"
                    required
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </DetailField>
            {preview.preview && (
                <div
                    role="status"
                    className="rounded-lg border bg-muted/40 p-3 text-sm"
                >
                    {preview.preview.difference !== null && (
                        <p>
                            Difference:{' '}
                            <MoneyText
                                amount={preview.preview.difference}
                                {...detail.money}
                            />
                        </p>
                    )}
                    <p className="text-muted-foreground">
                        Posted nights: {preview.preview.charged_nights.length} ·
                        Scheduled nights:{' '}
                        {preview.preview.scheduled_nights.length}
                    </p>
                </div>
            )}
        </DetailDialog>
    );
}
