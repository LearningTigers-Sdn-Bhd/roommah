import { useForm } from '@inertiajs/react';
import { addDays, format, parseISO } from 'date-fns';
import { saveMany } from '@/actions/App/Http/Controllers/Rates/RateBulkController';
import { DateRangePicker } from '@/components/app/date-range-picker';
import InputError from '@/components/app/input-error';
import { SaveBar } from '@/components/app/save-bar';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { BulkPlanPrices } from '@/features/rates/bulk-plan-prices';
import type { BulkPlan } from '@/features/rates/bulk-plan-prices';
import { PricingRestrictionsFields } from '@/features/rates/pricing-restrictions-fields';

const WEEKDAYS = [
    { id: 1, label: 'Mon' },
    { id: 2, label: 'Tue' },
    { id: 3, label: 'Wed' },
    { id: 4, label: 'Thu' },
    { id: 5, label: 'Fri' },
    { id: 6, label: 'Sat' },
    { id: 7, label: 'Sun' },
];

type Props = {
    property: string;
    editable: boolean;
    plans: BulkPlan[];
    currency: string;
    currencyDecimals: number;
    today: string;
    from: string;
    to: string;
};

export function BulkRateForm({
    property,
    editable,
    plans,
    currency,
    currencyDecimals,
    today,
    from,
    to,
}: Props) {
    const form = useForm({
        from: from || today,
        to: to || format(addDays(parseISO(from || today), 29), 'yyyy-MM-dd'),
        weekdays: [1, 2, 3, 4, 5, 6, 7],
        selectedPlanIds: plans[0] ? [plans[0].id] : [],
        amounts: {} as Record<string, string>,
        min_stay: '',
        max_stay: '',
        closed_to_arrival: false,
        closed_to_departure: false,
        stop_sell: false,
    });

    form.transform((values) => ({
        from: values.from,
        to: values.to,
        plans: plans
            .filter((p) => values.selectedPlanIds.includes(p.id))
            .map((p) => ({
                rate_plan_id: p.id,
                room_types: p.roomTypes.map((rt) => {
                    const amount = values.amounts[`${p.id}:${rt.id}`];
                    return {
                        room_type_id: rt.id,
                        days:
                            !p.derived && amount
                                ? values.weekdays.map((weekday) => ({
                                      weekday,
                                      amount,
                                  }))
                                : [],
                    };
                }),
            })),
        restrictions: {
            min_stay: values.min_stay ? Number(values.min_stay) : null,
            max_stay: values.max_stay ? Number(values.max_stay) : null,
            closed_to_arrival: values.closed_to_arrival,
            closed_to_departure: values.closed_to_departure,
            stop_sell: values.stop_sell,
        },
    }));

    const toggleWeekday = (day: number, on: boolean) =>
        form.setData(
            'weekdays',
            on
                ? [...form.data.weekdays, day]
                : form.data.weekdays.filter((w) => w !== day),
        );

    return (
        <form
            className="grid min-w-0 gap-6"
            noValidate
            onSubmit={(e) => {
                e.preventDefault();
                if (!editable || form.processing) return;
                form.submit(saveMany(property));
            }}
        >
            <Card className="min-w-0 gap-4 p-4 text-sm">
                <Field>
                    <FieldLabel asChild>
                        <span>Date range</span>
                    </FieldLabel>
                    <DateRangePicker
                        label="Bulk edit date range"
                        businessDate={today}
                        value={
                            form.data.from
                                ? {
                                      from: form.data.from,
                                      to: form.data.to || null,
                                  }
                                : null
                        }
                        onValueChange={(range) =>
                            form.setData({
                                ...form.data,
                                from: range?.from ?? '',
                                to: range?.to ?? '',
                            })
                        }
                    />
                    <InputError
                        role="alert"
                        message={form.errors.from ?? form.errors.to}
                    />
                </Field>

                <div className="space-y-2">
                    <span className="font-medium">Weekdays</span>
                    <div className="flex flex-wrap gap-3">
                        {WEEKDAYS.map((day) => (
                            <Label
                                key={day.id}
                                htmlFor={`bulk-wd-${day.id}`}
                                className="flex items-center gap-1.5 font-normal"
                            >
                                <Checkbox
                                    id={`bulk-wd-${day.id}`}
                                    checked={form.data.weekdays.includes(
                                        day.id,
                                    )}
                                    onCheckedChange={(on) =>
                                        toggleWeekday(day.id, on === true)
                                    }
                                />
                                {day.label}
                            </Label>
                        ))}
                    </div>
                </div>

                <PricingRestrictionsFields
                    isDayUse={false}
                    minStay={form.data.min_stay}
                    maxStay={form.data.max_stay}
                    closedToArrival={form.data.closed_to_arrival}
                    closedToDeparture={form.data.closed_to_departure}
                    stopSell={form.data.stop_sell}
                    onChange={(patch) =>
                        form.setData({ ...form.data, ...patch })
                    }
                />
            </Card>

            <BulkPlanPrices
                plans={plans}
                currency={currency}
                currencyDecimals={currencyDecimals}
                selectedPlanIds={form.data.selectedPlanIds}
                amounts={form.data.amounts}
                onSelectedChange={(ids) => form.setData('selectedPlanIds', ids)}
                onAmountsChange={(next) => form.setData('amounts', next)}
            />

            {editable && (
                <SaveBar
                    processing={form.processing}
                    disabled={
                        !form.data.from ||
                        !form.data.to ||
                        form.data.selectedPlanIds.length === 0
                    }
                    label="Apply bulk changes"
                    onCancel={() => form.reset()}
                />
            )}
        </form>
    );
}
