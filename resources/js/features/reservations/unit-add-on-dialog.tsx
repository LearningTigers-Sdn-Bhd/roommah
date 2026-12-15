import { useForm } from '@inertiajs/react';
import { store as addAddOn } from '@/actions/App/Http/Controllers/Reservations/ReservationUnitAddOnController';
import { DatePicker } from '@/components/app/date-picker';
import { EnumSelect } from '@/components/app/enum-select';
import { MoneyInput } from '@/components/app/money-input';
import { Input } from '@/components/ui/input';
import type { Detail, Unit } from '@/features/reservations/detail-access';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';

export function UnitAddOnDialog({
    detail,
    unit,
    onClose,
}: {
    detail: Detail;
    unit: Unit;
    onClose: () => void;
}) {
    const items = detail.options?.chargeItems ?? [];
    const form = useForm({
        charge_item_id: items[0] ? String(items[0].id) : '',
        quantity: '1',
        unit_amount: items[0]?.default_amount ?? '',
        service_date: unit.arrivalDate,
    });
    const selected = items.find(
        (item) => String(item.id) === form.data.charge_item_id,
    );

    return (
        <DetailDialog
            title={`Add scheduled add-on · #${unit.id}`}
            description="Schedule an add-on charge item for this stay unit."
            label="Add item"
            form={form}
            action={addAddOn({ ...detail.params, unit: unit.id })}
            fields={Object.keys(form.data)}
            disabled={!form.data.charge_item_id}
            onClose={onClose}
        >
            <DetailField
                id="addon_item"
                label="Charge item"
                error={form.errors.charge_item_id}
            >
                <EnumSelect
                    id="addon_item"
                    value={form.data.charge_item_id}
                    options={items.map((item) => ({
                        value: String(item.id),
                        label: item.name,
                    }))}
                    onValueChange={(value) => {
                        const found = items.find((i) => String(i.id) === value);
                        form.setData({
                            ...form.data,
                            charge_item_id: value,
                            unit_amount: found?.default_amount ?? '',
                        });
                    }}
                />
            </DetailField>
            <div className="grid gap-4 sm:grid-cols-2">
                <DetailField
                    id="addon_qty"
                    label="Quantity"
                    error={form.errors.quantity}
                >
                    <Input
                        id="addon_qty"
                        type="number"
                        min={1}
                        max={99}
                        value={form.data.quantity}
                        onChange={(e) =>
                            form.setData('quantity', e.target.value)
                        }
                    />
                </DetailField>
                <DetailField
                    label="Service date"
                    error={form.errors.service_date}
                >
                    <DatePicker
                        label="Service date"
                        businessDate={detail.businessDate}
                        value={form.data.service_date}
                        onValueChange={(value) =>
                            form.setData('service_date', value ?? '')
                        }
                    />
                </DetailField>
            </div>
            {(selected?.allow_override || !selected?.default_amount) && (
                <DetailField
                    id="addon_amount"
                    label="Unit amount"
                    error={form.errors.unit_amount}
                >
                    <MoneyInput
                        id="addon_amount"
                        currency={detail.money.currency}
                        decimals={detail.money.decimals}
                        value={form.data.unit_amount}
                        onValueChange={(value) =>
                            form.setData('unit_amount', value)
                        }
                    />
                </DetailField>
            )}
        </DetailDialog>
    );
}
