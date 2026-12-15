import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/TaxController';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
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
import { taxFields, type TaxFields } from '@/features/catalogues/tax-fields';
import type { TaxPageProps } from '@/pages/catalogues/taxes';

const options = [
    ['is_inclusive', 'Included in price'],
    ['foreign_guests_only', 'Foreign guests only'],
    ['collect_at_check_in', 'Collect at check-in'],
    ['can_be_waived', 'Can be waived'],
    ['enabled', 'Enabled'],
] as const;
type Props = Omit<TaxPageProps, 'taxes'> & {
    property: string;
    tax?: App.Data.Catalogues.TaxData;
    onClose: () => void;
};
export function TaxForm({
    property,
    tax,
    rateTypes,
    currency,
    currencyDecimals,
    onClose,
}: Props) {
    const { data, setData, errors, isDirty, processing, submit, clearErrors } =
        useForm(taxFields(tax, currencyDecimals));
    const [discard, setDiscard] = useState(false);
    function close() {
        if (processing) return;
        if (isDirty) setDiscard(true);
        else onClose();
    }
    function field(key: keyof TaxFields) {
        return {
            id: key,
            name: key,
            'aria-invalid': Boolean(errors[key]),
            'aria-describedby': errors[key] ? key + '-error' : undefined,
        };
    }
    function error(key: keyof TaxFields) {
        return (
            <InputError
                role="alert"
                id={key + '-error'}
                message={errors[key]}
            />
        );
    }
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 gap-5 overflow-y-auto pb-0 sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{tax ? 'Edit tax' : 'Create tax'}</DialogTitle>
                    <DialogDescription>
                        {tax
                            ? 'Update the rate and collection rules for this property.'
                            : 'Set the rate and how this property collects the tax.'}
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid min-w-0 gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (processing) return;
                        submit(
                            tax
                                ? update({ property, tax: tax.id })
                                : store(property),
                            {
                                preserveScroll: true,
                                onSuccess: onClose,
                                onError: () =>
                                    requestAnimationFrame(() =>
                                        document
                                            .querySelector<HTMLElement>(
                                                '[aria-invalid="true"]',
                                            )
                                            ?.focus(),
                                    ),
                            },
                        );
                    }}
                >
                    <FormSection title="Tax details">
                        <div className="grid gap-3 sm:grid-cols-2">
                            {(
                                [
                                    ['name', 'Tax name'],
                                    ['code', 'Code'],
                                    [
                                        'registration_number',
                                        'Registration number (optional)',
                                    ],
                                ] as const
                            ).map(([key, label]) => (
                                <Field
                                    key={key}
                                    className={
                                        key === 'registration_number'
                                            ? 'sm:col-span-2'
                                            : undefined
                                    }
                                >
                                    <FieldLabel htmlFor={key}>
                                        {label}
                                    </FieldLabel>
                                    <Input
                                        {...field(key)}
                                        required={key !== 'registration_number'}
                                        value={data[key]}
                                        onChange={(event) =>
                                            setData(key, event.target.value)
                                        }
                                    />
                                    {error(key)}
                                </Field>
                            ))}
                        </div>
                    </FormSection>
                    <FormSection title="Rate">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="rate_type">
                                    Rate type
                                </FieldLabel>
                                <EnumSelect
                                    {...field('rate_type')}
                                    value={data.rate_type}
                                    options={rateTypes}
                                    onValueChange={(rate_type) => {
                                        setData({
                                            ...data,
                                            rate_type,
                                            rate: '',
                                            bed_rate: '',
                                        });
                                        clearErrors(
                                            'rate_type',
                                            'rate',
                                            'bed_rate',
                                        );
                                    }}
                                />
                                {error('rate_type')}
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="rate">
                                    {data.rate_type === 'percent'
                                        ? 'Rate (%)'
                                        : 'Flat rate (' + currency + ')'}
                                </FieldLabel>
                                {data.rate_type === 'percent' ? (
                                    <Input
                                        {...field('rate')}
                                        type="text"
                                        required
                                        inputMode="decimal"
                                        value={data.rate}
                                        onChange={(event) =>
                                            setData('rate', event.target.value)
                                        }
                                    />
                                ) : (
                                    <MoneyInput
                                        {...field('rate')}
                                        required
                                        currency={currency}
                                        decimals={currencyDecimals}
                                        value={data.rate}
                                        onValueChange={(value) =>
                                            setData('rate', value)
                                        }
                                    />
                                )}
                                {error('rate')}
                            </Field>
                            {data.rate_type === 'flat' && (
                                <Field>
                                    <FieldLabel htmlFor="bed_rate">
                                        Bed rate (optional)
                                    </FieldLabel>
                                    <MoneyInput
                                        {...field('bed_rate')}
                                        currency={currency}
                                        decimals={currencyDecimals}
                                        value={data.bed_rate}
                                        onValueChange={(value) =>
                                            setData('bed_rate', value)
                                        }
                                    />
                                    {error('bed_rate')}
                                </Field>
                            )}
                        </div>
                    </FormSection>
                    <FormSection title="Collection and status">
                        <div className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                            {options.map(([key, label]) => (
                                <Field key={key}>
                                    <div className="flex min-h-8 items-center justify-between gap-2">
                                        <FieldLabel htmlFor={key}>
                                            {label}
                                        </FieldLabel>
                                        <Switch
                                            {...field(key)}
                                            checked={data[key]}
                                            onCheckedChange={(checked) =>
                                                setData(key, checked)
                                            }
                                        />
                                    </div>
                                    {error(key)}
                                </Field>
                            ))}
                        </div>
                    </FormSection>
                    <SaveBar
                        processing={processing}
                        onCancel={close}
                        label={tax ? 'Save changes' : 'Create tax'}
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
