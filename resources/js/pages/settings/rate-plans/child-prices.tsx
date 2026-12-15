import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { update } from '@/actions/App/Http/Controllers/Rates/RatePlanChildPriceController';
import { index } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { RatePlanTabs } from '@/features/rates/rate-plan-tabs';
import type {
    EnumChoice,
    RatePlanChildPriceRow,
    RatePlanItem,
} from '@/features/rates/rate-plan-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    ratePlan: RatePlanItem;
    childPrices: RatePlanChildPriceRow[];
    ageBandPricings: EnumChoice[];
    currency: string;
};

export default function RatePlanChildPrices({
    ratePlan,
    childPrices,
    ageBandPricings,
    currency,
}: Props) {
    const { currentProperty, supportAccess, currencyDecimals } =
        usePage().props;
    const { can } = usePermissions();

    const form = useForm({
        prices: childPrices.map((row) => ({
            age_group_id: row.ageGroupId,
            pricing: row.pricing,
            value: row.value ?? '',
        })),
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
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Child prices · ${ratePlan.name}`} />
            <PageHeader
                title={ratePlan.name}
                description="Set child pricing rules per age group."
                actions={
                    <Button asChild size="sm" variant="outline">
                        <Link href={index(property)}>
                            <ArrowLeft />
                            All rate plans
                        </Link>
                    </Button>
                }
            />
            <RatePlanTabs
                property={property}
                ratePlanId={ratePlan.id}
                usesChildPrices={ratePlan.usesChildPrices}
                isDayUse={ratePlan.pricingBasis === 'day_use'}
            />

            <form
                className="grid min-w-0 gap-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!editable || form.processing) return;
                    form.submit(update({ property, ratePlan: ratePlan.id }), {
                        preserveScroll: true,
                    });
                }}
            >
                <Card className="min-w-0 divide-y p-0 text-sm">
                    {childPrices.map((row, idx) => {
                        const entry = form.data.prices[idx];
                        return (
                            <div
                                key={row.ageGroupId}
                                className="grid items-end gap-4 p-4 sm:grid-cols-3"
                            >
                                <div>
                                    <p className="font-medium">
                                        {row.ageGroupName}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Ages {row.minAge}–{row.maxAge}
                                    </p>
                                </div>
                                <Field>
                                    <FieldLabel htmlFor={`cp-type-${idx}`}>
                                        Pricing rule
                                    </FieldLabel>
                                    <EnumSelect
                                        id={`cp-type-${idx}`}
                                        value={entry.pricing}
                                        options={ageBandPricings}
                                        onValueChange={(pricing) =>
                                            form.setData(
                                                'prices',
                                                form.data.prices.map((p, i) =>
                                                    i === idx
                                                        ? {
                                                              ...p,
                                                              pricing,
                                                              value:
                                                                  pricing ===
                                                                  'free'
                                                                      ? ''
                                                                      : p.value,
                                                          }
                                                        : p,
                                                ),
                                            )
                                        }
                                    />
                                </Field>
                                {entry.pricing !== 'free' && (
                                    <Field>
                                        <FieldLabel htmlFor={`cp-val-${idx}`}>
                                            {entry.pricing === 'percent'
                                                ? 'Percentage (%)'
                                                : 'Fixed amount'}
                                        </FieldLabel>
                                        {entry.pricing === 'fixed' ? (
                                            <MoneyInput
                                                id={`cp-val-${idx}`}
                                                currency={currency}
                                                decimals={currencyDecimals}
                                                value={entry.value}
                                                onValueChange={(value) =>
                                                    form.setData(
                                                        'prices',
                                                        form.data.prices.map(
                                                            (p, i) =>
                                                                i === idx
                                                                    ? {
                                                                          ...p,
                                                                          value,
                                                                      }
                                                                    : p,
                                                        ),
                                                    )
                                                }
                                            />
                                        ) : (
                                            <Input
                                                id={`cp-val-${idx}`}
                                                inputMode="decimal"
                                                value={entry.value}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'prices',
                                                        form.data.prices.map(
                                                            (p, i) =>
                                                                i === idx
                                                                    ? {
                                                                          ...p,
                                                                          value: e
                                                                              .target
                                                                              .value,
                                                                      }
                                                                    : p,
                                                        ),
                                                    )
                                                }
                                            />
                                        )}
                                        <InputError
                                            role="alert"
                                            message={
                                                errors[`prices.${idx}.value`]
                                            }
                                        />
                                    </Field>
                                )}
                            </div>
                        );
                    })}
                </Card>
                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        label="Save child prices"
                        onCancel={() => form.reset()}
                    />
                )}
            </form>
        </div>
    );
}
