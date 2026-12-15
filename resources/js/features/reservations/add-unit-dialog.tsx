import { useForm } from '@inertiajs/react';
import { store as addUnit } from '@/actions/App/Http/Controllers/Reservations/ReservationUnitController';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { EnumSelect } from '@/components/app/enum-select';
import { Input } from '@/components/ui/input';
import type { Detail } from '@/features/reservations/detail-access';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';

export function AddUnitDialog({
    detail,
    onClose,
}: {
    detail: Detail;
    onClose: () => void;
}) {
    const options = detail.options;
    const firstRoom = options?.roomTypes[0];
    const form = useForm({
        room_type_id: firstRoom ? String(firstRoom.id) : '',
        rate_plan_id: '',
        arrival_date:
            detail.page.staySummary.first_arrival ?? detail.businessDate,
        departure_date:
            detail.page.staySummary.last_departure ?? detail.businessDate,
        adults: '1',
        restriction_override_reason: '',
        credit_override_reason: '',
    });

    const compatiblePlans = (options?.ratePlans ?? []).filter((plan) =>
        plan.room_type_ids.includes(Number(form.data.room_type_id)),
    );

    return (
        <DetailDialog
            title="Add stay unit"
            description="Add another room or bed to this reservation."
            label="Add unit"
            form={form}
            action={addUnit(detail.params)}
            fields={Object.keys(form.data)}
            disabled={!form.data.room_type_id || !form.data.rate_plan_id}
            onClose={onClose}
        >
            <DetailField
                id="add_room_type"
                label="Room type"
                error={form.errors.room_type_id}
            >
                <EnumSelect
                    id="add_room_type"
                    value={form.data.room_type_id}
                    placeholder="Choose a room type"
                    options={(options?.roomTypes ?? []).map((rt) => ({
                        value: String(rt.id),
                        label: rt.name,
                    }))}
                    onValueChange={(value) =>
                        form.setData({
                            ...form.data,
                            room_type_id: value,
                            rate_plan_id: '',
                        })
                    }
                />
            </DetailField>
            <DetailField
                id="add_rate_plan"
                label="Rate plan"
                error={form.errors.rate_plan_id}
            >
                <EnumSelect
                    id="add_rate_plan"
                    value={form.data.rate_plan_id}
                    placeholder="Choose a rate plan"
                    options={compatiblePlans.map((rp) => ({
                        value: String(rp.id),
                        label: rp.name,
                    }))}
                    onValueChange={(value) =>
                        form.setData('rate_plan_id', value)
                    }
                />
            </DetailField>
            <DetailField
                label="Stay dates"
                error={form.errors.arrival_date ?? form.errors.departure_date}
            >
                <DateRangePicker
                    label="Stay dates"
                    businessDate={detail.businessDate}
                    value={
                        form.data.arrival_date
                            ? {
                                  from: form.data.arrival_date,
                                  to: form.data.departure_date || null,
                              }
                            : null
                    }
                    onValueChange={(range) =>
                        form.setData({
                            ...form.data,
                            arrival_date: range?.from ?? '',
                            departure_date: range?.to ?? '',
                        })
                    }
                />
            </DetailField>
            <DetailField
                id="add_adults"
                label="Adults"
                error={form.errors.adults}
            >
                <Input
                    id="add_adults"
                    type="number"
                    min={1}
                    max={20}
                    value={form.data.adults}
                    onChange={(e) => form.setData('adults', e.target.value)}
                />
            </DetailField>
            {detail.override && (
                <DetailField
                    id="restriction_override_reason"
                    label="Restriction override reason (optional)"
                    error={form.errors.restriction_override_reason}
                >
                    <Input
                        id="restriction_override_reason"
                        value={form.data.restriction_override_reason}
                        onChange={(e) =>
                            form.setData(
                                'restriction_override_reason',
                                e.target.value,
                            )
                        }
                    />
                </DetailField>
            )}
            {detail.credit && (
                <DetailField
                    id="add_credit_override"
                    label="Credit override reason (optional)"
                    error={form.errors.credit_override_reason}
                >
                    <Input
                        id="add_credit_override"
                        value={form.data.credit_override_reason}
                        onChange={(e) =>
                            form.setData(
                                'credit_override_reason',
                                e.target.value,
                            )
                        }
                    />
                </DetailField>
            )}
        </DetailDialog>
    );
}
