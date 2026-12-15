import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { addDays, format, parseISO } from 'date-fns';
import { ArrowLeft, CalendarPlus } from 'lucide-react';
import { index } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import {
    extend,
    update,
} from '@/actions/App/Http/Controllers/Rates/RatePlanPricingController';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, FieldLabel } from '@/components/ui/field';
import { PricingRestrictionsFields } from '@/features/rates/pricing-restrictions-fields';
import { RatePlanTabs } from '@/features/rates/rate-plan-tabs';
import type {
    RatePlanItem,
    RatePlanPricingRoomType,
} from '@/features/rates/rate-plan-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    ratePlan: RatePlanItem;
    roomTypes: RatePlanPricingRoomType[];
    currency: string;
};

const ALL_WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

export default function RatePlanPricing({
    ratePlan,
    roomTypes,
    currency,
}: Props) {
    const { currentProperty, supportAccess, businessDate, currencyDecimals } =
        usePage().props;
    const { can } = usePermissions();
    const today = businessDate ?? format(new Date(), 'yyyy-MM-dd');
    const defaultTo = format(addDays(parseISO(today), 89), 'yyyy-MM-dd');

    const form = useForm({
        from: today,
        to: defaultTo,
        amounts: Object.fromEntries(roomTypes.map((rt) => [rt.id, ''])),
        min_stay: '',
        max_stay: '',
        closed_to_arrival: false,
        closed_to_departure: false,
        stop_sell: false,
    });

    if (
        !currentProperty ||
        currencyDecimals === null ||
        !can('settings.manage')
    ) {
        return null;
    }

    const property = currentProperty.code;
    const editable =
        !supportAccess && currentProperty.status !== 'pending_approval';
    const isDayUse = ratePlan.pricingBasis === 'day_use';

    form.transform((values) => ({
        from: values.from,
        to: values.to,
        room_types: roomTypes.map((rt) => ({
            room_type_id: rt.id,
            days:
                !isDayUse && !ratePlan.isDerived && values.amounts[rt.id]
                    ? ALL_WEEKDAYS.map((weekday) => ({
                          weekday,
                          amount: values.amounts[rt.id],
                      }))
                    : [],
        })),
        restrictions: isDayUse
            ? { stop_sell: values.stop_sell }
            : {
                  min_stay: values.min_stay ? Number(values.min_stay) : null,
                  max_stay: values.max_stay ? Number(values.max_stay) : null,
                  closed_to_arrival: values.closed_to_arrival,
                  closed_to_departure: values.closed_to_departure,
                  stop_sell: values.stop_sell,
              },
    }));

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Pricing · ${ratePlan.name}`} />
            <PageHeader
                title={ratePlan.name}
                description="Set date-range prices and restrictions, or extend existing rates."
                actions={
                    <div className="flex flex-wrap gap-2">
                        {editable && !ratePlan.isDerived && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        extend.url({
                                            property,
                                            ratePlan: ratePlan.id,
                                        }),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <CalendarPlus />
                                Extend rates
                            </Button>
                        )}
                        <Button asChild size="sm" variant="outline">
                            <Link href={index(property)}>
                                <ArrowLeft />
                                All rate plans
                            </Link>
                        </Button>
                    </div>
                }
            />
            <RatePlanTabs
                property={property}
                ratePlanId={ratePlan.id}
                usesChildPrices={ratePlan.usesChildPrices}
                isDayUse={isDayUse}
            />

            <form
                className="grid min-w-0 gap-6"
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!editable || form.processing) return;
                    form.submit(update({ property, ratePlan: ratePlan.id }), {
                        preserveScroll: true,
                    });
                }}
            >
                <Card className="min-w-0 gap-4 p-4 text-sm">
                    <Field>
                        <FieldLabel asChild>
                            <span>Date range</span>
                        </FieldLabel>
                        <DateRangePicker
                            label="Pricing date range"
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

                    {!ratePlan.isDerived && !isDayUse && (
                        <div className="divide-y rounded-lg border">
                            {roomTypes.map((rt) => (
                                <div
                                    key={rt.id}
                                    className="grid items-center gap-3 p-3 sm:grid-cols-[minmax(0,1fr)_12rem]"
                                >
                                    <div>
                                        <p className="font-medium">{rt.name}</p>
                                        <p className="text-xs text-muted-foreground">
                                            {rt.pricedUntil ? (
                                                <>
                                                    Priced until{' '}
                                                    <DateText
                                                        value={rt.pricedUntil}
                                                    />
                                                </>
                                            ) : (
                                                'No prices set yet'
                                            )}
                                            {rt.endingSoon && (
                                                <>
                                                    {' '}
                                                    <StatusBadge tone="warning">
                                                        Ending soon
                                                    </StatusBadge>
                                                </>
                                            )}
                                        </p>
                                    </div>
                                    <MoneyInput
                                        aria-label={`Price for ${rt.name}`}
                                        currency={currency}
                                        decimals={currencyDecimals}
                                        value={form.data.amounts[rt.id] ?? ''}
                                        onValueChange={(val) =>
                                            form.setData('amounts', {
                                                ...form.data.amounts,
                                                [rt.id]: val,
                                            })
                                        }
                                    />
                                </div>
                            ))}
                        </div>
                    )}

                    <PricingRestrictionsFields
                        isDayUse={isDayUse}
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

                {editable && roomTypes.length > 0 && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.data.from || !form.data.to}
                        label="Save prices"
                        onCancel={() => form.reset()}
                    />
                )}
            </form>
        </div>
    );
}
