import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/ChargeItemController';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import { RowErrors } from '@/components/app/row-errors';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type {
    ChargeItemRecord,
    EnumChoice,
    PropertyAgeGroup,
    TaxOption,
} from '@/features/catalogues/types';

type Props = {
    property: string;
    item?: ChargeItemRecord;
    ageGroups: PropertyAgeGroup[];
    units: EnumChoice[];
    categories: EnumChoice[];
    taxOptions: TaxOption[];
    currency: string;
    currencyDecimals: number;
    onClose: () => void;
};

const CHILD_PRICING_OPTIONS: EnumChoice[] = [
    { value: 'free', label: 'Free' },
    { value: 'percent', label: 'Percent of adult price' },
    { value: 'fixed', label: 'Fixed amount' },
];

type ChildPriceDraft = {
    property_age_group_id: number;
    pricing: 'free' | 'percent' | 'fixed';
    value: string;
};

/** Same default as the server: a child pays the adult price until someone lowers it. */
function defaultChildPrice(
    adultPrice: string | null | undefined,
): Pick<ChildPriceDraft, 'pricing' | 'value'> {
    return adultPrice
        ? { pricing: 'percent', value: '100.00' }
        : { pricing: 'free', value: '' };
}

function initialChildPrices(
    item: ChargeItemRecord | undefined,
    ageGroups: PropertyAgeGroup[],
): ChildPriceDraft[] {
    const byGroup = new Map(
        (item?.child_prices ?? []).map((p) => [p.property_age_group_id, p]),
    );

    return ageGroups.map((group) => {
        const existing = byGroup.get(group.id);

        return {
            property_age_group_id: group.id,
            ...(existing
                ? { pricing: existing.pricing, value: existing.value ?? '' }
                : defaultChildPrice(item?.default_amount)),
        };
    });
}

export function ChargeItemDialog({
    property,
    item,
    ageGroups,
    units,
    categories,
    taxOptions,
    currency,
    currencyDecimals,
    onClose,
}: Props) {
    const isEdit = Boolean(item);
    const form = useForm({
        name: item?.name ?? '',
        code: item?.code ?? '',
        category: item?.category ?? categories[0]?.value ?? '',
        description: item?.description ?? '',
        default_amount: item?.default_amount ?? '',
        charging_unit: item?.charging_unit ?? units[0]?.value ?? 'per_item',
        allow_override: item?.allow_override ?? true,
        auto_add: item?.auto_add ?? false,
        auto_add_channels: item?.auto_add_channels ?? false,
        housekeeping_item: item?.housekeeping_item ?? false,
        active: item?.active ?? true,
        tax_ids: item?.tax_ids ?? [],
        child_prices: initialChildPrices(item, ageGroups),
    });
    const [discard, setDiscard] = useState(false);

    const pricesChildren =
        form.data.charging_unit === 'per_guest' ||
        form.data.charging_unit === 'per_guest_night';

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    function toggleTax(id: number, checked: boolean) {
        const next = checked
            ? [...form.data.tax_ids, id]
            : form.data.tax_ids.filter((taxId) => taxId !== id);
        form.setData('tax_ids', next);
    }

    /** Keeps child prices nobody has set yet on the default for the new amount. */
    function changeDefaultAmount(amount: string) {
        const saved = new Set(
            (item?.child_prices ?? []).map((p) => p.property_age_group_id),
        );
        const before = defaultChildPrice(form.data.default_amount);

        form.setData({
            ...form.data,
            default_amount: amount,
            child_prices: form.data.child_prices.map((row) =>
                !saved.has(row.property_age_group_id) &&
                row.pricing === before.pricing &&
                row.value === before.value
                    ? { ...row, ...defaultChildPrice(amount) }
                    : row,
            ),
        });
    }

    function updateChildPrice(index: number, patch: Partial<ChildPriceDraft>) {
        const next = form.data.child_prices.map((row, idx) =>
            idx === index ? { ...row, ...patch } : row,
        );
        form.setData('child_prices', next);
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 gap-5 overflow-y-auto pb-0 sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {isEdit ? 'Edit charge item' : 'Create charge item'}
                    </DialogTitle>
                    <DialogDescription>
                        {isEdit
                            ? 'Update pricing, taxes, child rates and folio behaviour.'
                            : 'Create a charge item with its code and category, then configure pricing.'}
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid min-w-0 gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing) return;
                        if (item) {
                            form.submit(
                                update({ property, chargeItem: item.id }),
                                {
                                    preserveScroll: true,
                                    onSuccess: onClose,
                                },
                            );
                        } else {
                            form.transform((data) => ({
                                name: data.name,
                                code: data.code,
                                category: data.category,
                            }));
                            form.submit(store(property), {
                                preserveScroll: true,
                                onSuccess: onClose,
                            });
                        }
                    }}
                >
                    <FormSection title="Details">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="ci-name">Name</FieldLabel>
                                <Input
                                    id="ci-name"
                                    value={form.data.name}
                                    aria-invalid={Boolean(form.errors.name)}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={form.errors.name} />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="ci-code">
                                    Posting code
                                </FieldLabel>
                                <Input
                                    id="ci-code"
                                    value={form.data.code}
                                    aria-invalid={Boolean(form.errors.code)}
                                    onChange={(e) =>
                                        form.setData('code', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={form.errors.code} />
                            </Field>
                            <Field className="sm:col-span-2">
                                <FieldLabel htmlFor="ci-category">
                                    Category
                                </FieldLabel>
                                <EnumSelect
                                    id="ci-category"
                                    value={form.data.category}
                                    options={categories}
                                    onValueChange={(value) =>
                                        form.setData('category', value)
                                    }
                                />
                                <InputError message={form.errors.category} />
                            </Field>
                            {isEdit && (
                                <Field className="sm:col-span-2">
                                    <FieldLabel htmlFor="ci-description">
                                        Description (optional)
                                    </FieldLabel>
                                    <Textarea
                                        id="ci-description"
                                        rows={2}
                                        value={form.data.description}
                                        onChange={(e) =>
                                            form.setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.description}
                                    />
                                </Field>
                            )}
                        </div>
                    </FormSection>

                    {isEdit && (
                        <>
                            <FormSection title="Pricing">
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field>
                                        <FieldLabel htmlFor="ci-unit">
                                            Charging unit
                                        </FieldLabel>
                                        <EnumSelect
                                            id="ci-unit"
                                            value={form.data.charging_unit}
                                            options={units}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'charging_unit',
                                                    value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={form.errors.charging_unit}
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="ci-amount">
                                            Default amount ({currency},
                                            optional)
                                        </FieldLabel>
                                        <MoneyInput
                                            id="ci-amount"
                                            currency={currency}
                                            decimals={currencyDecimals}
                                            value={form.data.default_amount}
                                            onValueChange={(value) =>
                                                changeDefaultAmount(value)
                                            }
                                        />
                                        <InputError
                                            message={form.errors.default_amount}
                                        />
                                    </Field>
                                </div>
                            </FormSection>

                            {pricesChildren && ageGroups.length > 0 && (
                                <FormSection title="Child prices">
                                    <div className="grid gap-3">
                                        {ageGroups.map((group, idx) => {
                                            const row =
                                                form.data.child_prices[idx];
                                            if (!row) return null;
                                            return (
                                                <div
                                                    key={group.id}
                                                    className="grid items-end gap-2 rounded-md border p-3 sm:grid-cols-3"
                                                >
                                                    <div className="text-sm font-medium">
                                                        {group.label}
                                                        <p className="text-xs font-normal text-muted-foreground">
                                                            Ages {group.min_age}
                                                            –{group.max_age}
                                                        </p>
                                                    </div>
                                                    <Field>
                                                        <FieldLabel>
                                                            Pricing
                                                        </FieldLabel>
                                                        <EnumSelect
                                                            aria-label={`Pricing for ${group.label}`}
                                                            value={row.pricing}
                                                            options={
                                                                CHILD_PRICING_OPTIONS
                                                            }
                                                            onValueChange={(
                                                                value,
                                                            ) =>
                                                                updateChildPrice(
                                                                    idx,
                                                                    {
                                                                        pricing:
                                                                            value as ChildPriceDraft['pricing'],
                                                                        value:
                                                                            value ===
                                                                            'free'
                                                                                ? ''
                                                                                : row.value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </Field>
                                                    {row.pricing !== 'free' && (
                                                        <Field>
                                                            <FieldLabel>
                                                                {row.pricing ===
                                                                'percent'
                                                                    ? 'Percent (%)'
                                                                    : `Amount (${currency})`}
                                                            </FieldLabel>
                                                            {row.pricing ===
                                                            'percent' ? (
                                                                <Input
                                                                    aria-label={`Percent for ${group.label}`}
                                                                    type="text"
                                                                    inputMode="decimal"
                                                                    value={
                                                                        row.value
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateChildPrice(
                                                                            idx,
                                                                            {
                                                                                value: e
                                                                                    .target
                                                                                    .value,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            ) : (
                                                                <MoneyInput
                                                                    aria-label={`Amount for ${group.label}`}
                                                                    currency={
                                                                        currency
                                                                    }
                                                                    decimals={
                                                                        currencyDecimals
                                                                    }
                                                                    value={
                                                                        row.value
                                                                    }
                                                                    onValueChange={(
                                                                        value,
                                                                    ) =>
                                                                        updateChildPrice(
                                                                            idx,
                                                                            {
                                                                                value,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            )}
                                                        </Field>
                                                    )}
                                                    <RowErrors
                                                        errors={form.errors}
                                                        row={`child_prices.${idx}`}
                                                    />
                                                </div>
                                            );
                                        })}
                                        <InputError
                                            message={form.errors.child_prices}
                                        />
                                    </div>
                                </FormSection>
                            )}

                            {taxOptions.length > 0 && (
                                <FormSection title="Applicable taxes">
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {taxOptions.map((tax) => (
                                            <label
                                                key={tax.id}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <Checkbox
                                                    checked={form.data.tax_ids.includes(
                                                        tax.id,
                                                    )}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        toggleTax(
                                                            tax.id,
                                                            checked === true,
                                                        )
                                                    }
                                                />
                                                <span>
                                                    {tax.name}
                                                    {!tax.enabled && (
                                                        <span className="ml-1 text-xs text-muted-foreground">
                                                            (archived)
                                                        </span>
                                                    )}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                    <InputError message={form.errors.tax_ids} />
                                </FormSection>
                            )}

                            <FormSection title="Behaviour and status">
                                <div className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                                    {(
                                        [
                                            [
                                                'allow_override',
                                                'Allow price override',
                                            ],
                                            [
                                                'auto_add',
                                                'Auto-add to direct bookings',
                                            ],
                                            [
                                                'auto_add_channels',
                                                'Auto-add to channel bookings',
                                            ],
                                            [
                                                'housekeeping_item',
                                                'Show in housekeeping',
                                            ],
                                            ['active', 'Active'],
                                        ] as const
                                    ).map(([key, label]) => (
                                        <Field key={key}>
                                            <div className="flex min-h-8 items-center justify-between gap-2">
                                                <FieldLabel
                                                    htmlFor={`ci-${key}`}
                                                >
                                                    {label}
                                                </FieldLabel>
                                                <Switch
                                                    id={`ci-${key}`}
                                                    checked={form.data[key]}
                                                    onCheckedChange={(v) =>
                                                        form.setData(key, v)
                                                    }
                                                />
                                            </div>
                                            <InputError
                                                message={form.errors[key]}
                                            />
                                        </Field>
                                    ))}
                                </div>
                            </FormSection>
                        </>
                    )}

                    <SaveBar
                        processing={form.processing}
                        onCancel={close}
                        label={isEdit ? 'Save changes' : 'Create charge item'}
                    />
                </form>
                <UnsavedChangesDialog
                    open={discard}
                    onOpenChange={setDiscard}
                    onDiscard={onClose}
                />
            </DialogContent>
        </Dialog>
    );
}
