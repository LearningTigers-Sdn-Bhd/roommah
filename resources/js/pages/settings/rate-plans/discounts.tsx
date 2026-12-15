import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Copy, Plus } from 'lucide-react';
import { index } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import {
    copy,
    update,
} from '@/actions/App/Http/Controllers/Rates/RatePlanStayDiscountController';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    DiscountTierRow,
    type DiscountTierDraft,
} from '@/features/rates/discount-tier-row';
import { RatePlanTabs } from '@/features/rates/rate-plan-tabs';
import type {
    EnumChoice,
    RatePlanItem,
    RatePlanStayDiscountRow,
} from '@/features/rates/rate-plan-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    ratePlan: RatePlanItem;
    discounts: RatePlanStayDiscountRow[];
    parentDiscounts: { parentName: string; count: number } | null;
    discountTypes: EnumChoice[];
    currency: string;
};

export default function RatePlanDiscounts({
    ratePlan,
    discounts,
    parentDiscounts,
    discountTypes,
    currency,
}: Props) {
    const { currentProperty, supportAccess, currencyDecimals } =
        usePage().props;
    const { can } = usePermissions();

    const form = useForm<{ discounts: DiscountTierDraft[] }>({
        discounts: discounts.map((d) => ({
            min_nights: String(d.minNights),
            discount_type: d.discountType,
            value: d.value,
            per_room: d.perRoom,
            from_night: String(d.fromNight),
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
            <Head title={`Discounts · ${ratePlan.name}`} />
            <PageHeader
                title={ratePlan.name}
                description="Configure long-stay discounts based on minimum nights."
                actions={
                    <div className="flex flex-wrap gap-2">
                        {editable && parentDiscounts && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        copy.url({
                                            property,
                                            ratePlan: ratePlan.id,
                                        }),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <Copy />
                                Copy from {parentDiscounts.parentName} (
                                {parentDiscounts.count})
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
                <Card className="min-w-0 gap-4 p-4 text-sm">
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="font-semibold">Discount tiers</h2>
                        {editable && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    form.setData('discounts', [
                                        ...form.data.discounts,
                                        {
                                            min_nights: '3',
                                            discount_type:
                                                discountTypes[0]?.value ??
                                                'percent',
                                            value: '',
                                            per_room: false,
                                            from_night: '1',
                                        },
                                    ])
                                }
                            >
                                <Plus />
                                Add tier
                            </Button>
                        )}
                    </div>
                    {form.data.discounts.length === 0 ? (
                        <p className="text-muted-foreground">
                            No long-stay discounts configured.
                        </p>
                    ) : (
                        <div className="divide-y">
                            {form.data.discounts.map((row, idx) => (
                                <DiscountTierRow
                                    key={idx}
                                    index={idx}
                                    row={row}
                                    discountTypes={discountTypes}
                                    currency={currency}
                                    decimals={currencyDecimals}
                                    editable={editable}
                                    valueError={
                                        errors[`discounts.${idx}.value`]
                                    }
                                    onChange={(patch) =>
                                        form.setData(
                                            'discounts',
                                            form.data.discounts.map((d, i) =>
                                                i === idx
                                                    ? { ...d, ...patch }
                                                    : d,
                                            ),
                                        )
                                    }
                                    onRemove={() =>
                                        form.setData(
                                            'discounts',
                                            form.data.discounts.filter(
                                                (_, i) => i !== idx,
                                            ),
                                        )
                                    }
                                />
                            ))}
                        </div>
                    )}
                </Card>

                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        label="Save discounts"
                        onCancel={() => form.reset()}
                    />
                )}
            </form>
        </div>
    );
}
