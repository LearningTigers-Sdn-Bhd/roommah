import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { addDays, format, parseISO } from 'date-fns';
import { ArrowLeft } from 'lucide-react';
import { saveMany } from '@/actions/App/Http/Controllers/Rates/RateBulkController';
import { index as calendarIndex } from '@/actions/App/Http/Controllers/Rates/RateCalendarController';
import { DateRangePicker } from '@/components/app/date-range-picker';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { PricingRestrictionsFields } from '@/features/rates/pricing-restrictions-fields';
import { usePermissions } from '@/hooks/use-permissions';

type BulkPlan = {
    id: number;
    name: string;
    pricingBasis: string;
    derived: boolean;
    roomTypes: { id: number; name: string }[];
};

type Props = {
    plans: BulkPlan[];
    currency: string;
    today: string;
    from: string;
    to: string;
};

const WEEKDAYS = [
    { id: 1, label: 'Mon' },
    { id: 2, label: 'Tue' },
    { id: 3, label: 'Wed' },
    { id: 4, label: 'Thu' },
    { id: 5, label: 'Fri' },
    { id: 6, label: 'Sat' },
    { id: 7, label: 'Sun' },
];

export default function RateBulk({ plans, currency, today, from, to }: Props) {
    const { currentProperty, supportAccess, currencyDecimals } =
        usePage().props;
    const { can } = usePermissions();
    const eligiblePlans = plans.filter((p) => p.pricingBasis !== 'day_use');
    const defaultTo =
        to || format(addDays(parseISO(from || today), 29), 'yyyy-MM-dd');

    const form = useForm({
        from: from || today,
        to: defaultTo,
        weekdays: [1, 2, 3, 4, 5, 6, 7],
        selectedPlanIds: eligiblePlans[0] ? [eligiblePlans[0].id] : [],
        amounts: {} as Record<string, string>,
        min_stay: '',
        max_stay: '',
        closed_to_arrival: false,
        closed_to_departure: false,
        stop_sell: false,
    });

    if (!currentProperty || currencyDecimals === null || !can('rates.manage')) {
        return null;
    }

    const property = currentProperty.code;
    const editable =
        !supportAccess && currentProperty.status !== 'pending_approval';

    form.transform((values) => ({
        from: values.from,
        to: values.to,
        plans: eligiblePlans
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

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Bulk edit rates" />
            <PageHeader
                title="Bulk edit rates"
                description="Apply prices and restrictions across multiple rate plans and weekdays."
                actions={
                    <Button asChild size="sm" variant="outline">
                        <Link href={calendarIndex(property)}>
                            <ArrowLeft />
                            Rate calendar
                        </Link>
                    </Button>
                }
            />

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
                            {WEEKDAYS.map((day) => {
                                const checked = form.data.weekdays.includes(
                                    day.id,
                                );
                                return (
                                    <Label
                                        key={day.id}
                                        htmlFor={`bulk-wd-${day.id}`}
                                        className="flex items-center gap-1.5 font-normal"
                                    >
                                        <Checkbox
                                            id={`bulk-wd-${day.id}`}
                                            checked={checked}
                                            onCheckedChange={(on) =>
                                                form.setData(
                                                    'weekdays',
                                                    on === true
                                                        ? [
                                                              ...form.data
                                                                  .weekdays,
                                                              day.id,
                                                          ]
                                                        : form.data.weekdays.filter(
                                                              (w) =>
                                                                  w !== day.id,
                                                          ),
                                                )
                                            }
                                        />
                                        {day.label}
                                    </Label>
                                );
                            })}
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

                <Card className="min-w-0 divide-y p-0 text-sm">
                    {eligiblePlans.map((plan) => {
                        const selected = form.data.selectedPlanIds.includes(
                            plan.id,
                        );
                        return (
                            <div key={plan.id} className="space-y-3 p-4">
                                <Label
                                    htmlFor={`bulk-plan-${plan.id}`}
                                    className="flex items-center gap-2 font-semibold"
                                >
                                    <Checkbox
                                        id={`bulk-plan-${plan.id}`}
                                        checked={selected}
                                        onCheckedChange={(on) =>
                                            form.setData(
                                                'selectedPlanIds',
                                                on === true
                                                    ? [
                                                          ...form.data
                                                              .selectedPlanIds,
                                                          plan.id,
                                                      ]
                                                    : form.data.selectedPlanIds.filter(
                                                          (id) =>
                                                              id !== plan.id,
                                                      ),
                                            )
                                        }
                                    />
                                    {plan.name}
                                    {plan.derived && (
                                        <span className="text-xs font-normal text-muted-foreground">
                                            (derived · restrictions only)
                                        </span>
                                    )}
                                </Label>
                                {selected && !plan.derived && (
                                    <div className="grid gap-3 pl-6 sm:grid-cols-2">
                                        {plan.roomTypes.map((rt) => {
                                            const key = `${plan.id}:${rt.id}`;
                                            return (
                                                <Field key={key}>
                                                    <FieldLabel
                                                        htmlFor={`bulk-amt-${key}`}
                                                    >
                                                        {rt.name}
                                                    </FieldLabel>
                                                    <MoneyInput
                                                        id={`bulk-amt-${key}`}
                                                        currency={currency}
                                                        decimals={
                                                            currencyDecimals
                                                        }
                                                        value={
                                                            form.data.amounts[
                                                                key
                                                            ] ?? ''
                                                        }
                                                        onValueChange={(val) =>
                                                            form.setData(
                                                                'amounts',
                                                                {
                                                                    ...form.data
                                                                        .amounts,
                                                                    [key]: val,
                                                                },
                                                            )
                                                        }
                                                    />
                                                </Field>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </Card>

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
        </div>
    );
}
