import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import {
    index,
    update,
} from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { PackageSetup } from '@/features/rates/package-setup';
import { RatePlanTabs } from '@/features/rates/rate-plan-tabs';
import type {
    EnumChoice,
    RatePlanItem,
} from '@/features/rates/rate-plan-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    ratePlan: RatePlanItem;
    earlyDeparturePolicies: EnumChoice[];
    weekdays: EnumChoice[];
    groupRateOptions: EnumChoice[];
    currency: string;
};

export default function RatePlanEdit({
    ratePlan,
    earlyDeparturePolicies,
    weekdays,
    currency,
}: Props) {
    const {
        currentProperty,
        supportAccess,
        currencyDecimals,
        propertyFeatures,
    } = usePage().props;
    const { can } = usePermissions();

    const form = useForm({
        name: ratePlan.name,
        description: ratePlan.description ?? '',
        early_departure_policy: ratePlan.earlyDeparturePolicy,
        is_complimentary: ratePlan.isComplimentary,
        extra_adult_amount: ratePlan.extraAdultAmount,
        extra_child_amount: ratePlan.extraChildAmount,
        single_supplement: ratePlan.singleSupplement,
        min_rooms: ratePlan.minRooms !== null ? String(ratePlan.minRooms) : '',
        max_rooms: ratePlan.maxRooms !== null ? String(ratePlan.maxRooms) : '',
        arrival_weekdays: ratePlan.arrivalWeekdays,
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

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`${ratePlan.name} · Rate plans`} />
            <PageHeader
                title={ratePlan.name}
                description={ratePlan.pricingLabel}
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

            {editable && propertyFeatures?.packages && (
                <PackageSetup
                    key={ratePlan.id}
                    code={property}
                    id={ratePlan.id}
                />
            )}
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
                        <FieldLabel htmlFor="plan_name">Name</FieldLabel>
                        <Input
                            id="plan_name"
                            required
                            maxLength={100}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                        <InputError role="alert" message={form.errors.name} />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="plan_desc">Description</FieldLabel>
                        <Textarea
                            id="plan_desc"
                            maxLength={2000}
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                        <InputError
                            role="alert"
                            message={form.errors.description}
                        />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="early_dep">
                            Early departure policy
                        </FieldLabel>
                        <EnumSelect
                            id="early_dep"
                            value={form.data.early_departure_policy}
                            options={earlyDeparturePolicies}
                            onValueChange={(v) =>
                                form.setData('early_departure_policy', v)
                            }
                        />
                    </Field>

                    {ratePlan.pricingBasis === 'per_room' && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="extra_adult">
                                    Extra adult amount
                                </FieldLabel>
                                <MoneyInput
                                    id="extra_adult"
                                    currency={currency}
                                    decimals={currencyDecimals}
                                    value={form.data.extra_adult_amount}
                                    onValueChange={(v) =>
                                        form.setData('extra_adult_amount', v)
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.extra_adult_amount}
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="extra_child">
                                    Extra child amount
                                </FieldLabel>
                                <MoneyInput
                                    id="extra_child"
                                    currency={currency}
                                    decimals={currencyDecimals}
                                    value={form.data.extra_child_amount}
                                    onValueChange={(v) =>
                                        form.setData('extra_child_amount', v)
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.extra_child_amount}
                                />
                            </Field>
                        </div>
                    )}

                    {ratePlan.pricingBasis === 'per_guest' && (
                        <Field>
                            <FieldLabel htmlFor="single_supp">
                                Single supplement
                            </FieldLabel>
                            <MoneyInput
                                id="single_supp"
                                currency={currency}
                                decimals={currencyDecimals}
                                value={form.data.single_supplement}
                                onValueChange={(v) =>
                                    form.setData('single_supplement', v)
                                }
                            />
                            <InputError
                                role="alert"
                                message={form.errors.single_supplement}
                            />
                        </Field>
                    )}

                    <div className="space-y-2">
                        <span className="text-sm font-medium">
                            Allowed arrival weekdays
                        </span>
                        <div className="flex flex-wrap gap-3">
                            {weekdays.map((day) => {
                                const checked =
                                    form.data.arrival_weekdays.includes(
                                        day.value,
                                    );
                                return (
                                    <Label
                                        key={day.value}
                                        htmlFor={`wd-${day.value}`}
                                        className="flex items-center gap-2 font-normal"
                                    >
                                        <Checkbox
                                            id={`wd-${day.value}`}
                                            checked={checked}
                                            onCheckedChange={(on) =>
                                                form.setData(
                                                    'arrival_weekdays',
                                                    on === true
                                                        ? [
                                                              ...form.data
                                                                  .arrival_weekdays,
                                                              day.value,
                                                          ]
                                                        : form.data.arrival_weekdays.filter(
                                                              (w) =>
                                                                  w !==
                                                                  day.value,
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

                    <Label
                        htmlFor="is_complimentary"
                        className="flex items-center gap-2 font-normal"
                    >
                        <Checkbox
                            id="is_complimentary"
                            checked={form.data.is_complimentary}
                            onCheckedChange={(on) =>
                                form.setData('is_complimentary', on === true)
                            }
                        />
                        Complimentary rate plan
                    </Label>
                </Card>

                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        label="Save changes"
                        onCancel={() => form.reset()}
                    />
                )}
            </form>
        </div>
    );
}
