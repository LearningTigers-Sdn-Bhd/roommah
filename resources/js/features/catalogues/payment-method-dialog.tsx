import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/PaymentMethodController';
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
import type {
    ChargeItemOption,
    EnumChoice,
    PaymentMethodRecord,
} from '@/features/catalogues/types';

type Props = {
    property: string;
    method?: PaymentMethodRecord;
    types: EnumChoice[];
    surchargeTypes: EnumChoice[];
    chargeItems: ChargeItemOption[];
    currency: string;
    currencyDecimals: number;
    onClose: () => void;
};

export function PaymentMethodDialog({
    property,
    method,
    types,
    surchargeTypes,
    chargeItems,
    currency,
    currencyDecimals,
    onClose,
}: Props) {
    const form = useRefusableForm({
        name: method?.name ?? '',
        code: method?.code ?? '',
        type: method?.type ?? types[0]?.value ?? '',
        surcharge_type: method?.surcharge_type ?? 'none',
        surcharge_value: method?.surcharge_value ?? '',
        surcharge_charge_item_id: method?.surcharge_charge_item_id
            ? String(method.surcharge_charge_item_id)
            : '',
        requires_reference: method?.requires_reference ?? false,
        active: method?.active ?? true,
    });
    const [discard, setDiscard] = useState(false);

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    const chargeItemOptions: EnumChoice[] = chargeItems.map((item) => ({
        value: String(item.id),
        label: `${item.code} — ${item.name}`,
    }));

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 gap-5 overflow-y-auto pb-0 sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {method
                            ? 'Edit payment method'
                            : 'Create payment method'}
                    </DialogTitle>
                    <DialogDescription>
                        Configure payment method details, surcharges and
                        reference requirements.
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid min-w-0 gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing) return;
                        form.transform((data) => ({
                            ...data,
                            surcharge_charge_item_id:
                                data.surcharge_type === 'none' ||
                                !data.surcharge_charge_item_id
                                    ? null
                                    : Number(data.surcharge_charge_item_id),
                        }));
                        form.send(
                            method
                                ? update({
                                      property,
                                      paymentMethod: method.id,
                                  })
                                : store(property),
                            onClose,
                        );
                    }}
                >
                    <FormSection title="Details">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="pm-name">Name</FieldLabel>
                                <Input
                                    id="pm-name"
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
                                <FieldLabel htmlFor="pm-code">
                                    Posting code
                                </FieldLabel>
                                <Input
                                    id="pm-code"
                                    value={form.data.code}
                                    aria-invalid={Boolean(form.errors.code)}
                                    onChange={(e) =>
                                        form.setData('code', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={form.errors.code} />
                            </Field>
                            {!method && (
                                <Field className="sm:col-span-2">
                                    <FieldLabel htmlFor="pm-type">
                                        Method type
                                    </FieldLabel>
                                    <EnumSelect
                                        id="pm-type"
                                        value={form.data.type}
                                        options={types}
                                        onValueChange={(value) =>
                                            form.setData('type', value)
                                        }
                                    />
                                    <InputError message={form.errors.type} />
                                </Field>
                            )}
                        </div>
                    </FormSection>

                    <FormSection title="Surcharge">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field className="sm:col-span-2">
                                <FieldLabel htmlFor="pm-surcharge-type">
                                    Surcharge type
                                </FieldLabel>
                                <EnumSelect
                                    id="pm-surcharge-type"
                                    value={form.data.surcharge_type}
                                    options={surchargeTypes}
                                    onValueChange={(value) => {
                                        form.setData({
                                            ...form.data,
                                            surcharge_type:
                                                value as PaymentMethodRecord['surcharge_type'],
                                            surcharge_value: '',
                                            surcharge_charge_item_id:
                                                value === 'none'
                                                    ? ''
                                                    : form.data
                                                          .surcharge_charge_item_id,
                                        });
                                        form.clearErrors(
                                            'surcharge_type',
                                            'surcharge_value',
                                            'surcharge_charge_item_id',
                                        );
                                    }}
                                />
                                <InputError
                                    message={form.errors.surcharge_type}
                                />
                            </Field>
                            {form.data.surcharge_type !== 'none' && (
                                <>
                                    <Field>
                                        <FieldLabel htmlFor="pm-surcharge-val">
                                            {form.data.surcharge_type ===
                                            'percent'
                                                ? 'Surcharge (%)'
                                                : `Surcharge (${currency})`}
                                        </FieldLabel>
                                        {form.data.surcharge_type ===
                                        'percent' ? (
                                            <Input
                                                id="pm-surcharge-val"
                                                type="text"
                                                inputMode="decimal"
                                                value={
                                                    form.data.surcharge_value
                                                }
                                                onChange={(e) =>
                                                    form.setData(
                                                        'surcharge_value',
                                                        e.target.value,
                                                    )
                                                }
                                                required
                                            />
                                        ) : (
                                            <MoneyInput
                                                id="pm-surcharge-val"
                                                currency={currency}
                                                decimals={currencyDecimals}
                                                value={
                                                    form.data.surcharge_value
                                                }
                                                onValueChange={(value) =>
                                                    form.setData(
                                                        'surcharge_value',
                                                        value,
                                                    )
                                                }
                                                required
                                            />
                                        )}
                                        <InputError
                                            message={
                                                form.errors.surcharge_value
                                            }
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="pm-surcharge-item">
                                            Surcharge charge item
                                        </FieldLabel>
                                        <EnumSelect
                                            id="pm-surcharge-item"
                                            value={
                                                form.data
                                                    .surcharge_charge_item_id
                                            }
                                            options={chargeItemOptions}
                                            placeholder="Select charge item"
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'surcharge_charge_item_id',
                                                    value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                form.errors
                                                    .surcharge_charge_item_id
                                            }
                                        />
                                    </Field>
                                </>
                            )}
                        </div>
                    </FormSection>

                    <FormSection title="Options">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field>
                                <div className="flex min-h-8 items-center justify-between gap-2">
                                    <FieldLabel htmlFor="pm-ref">
                                        Require reference number
                                    </FieldLabel>
                                    <Switch
                                        id="pm-ref"
                                        checked={form.data.requires_reference}
                                        onCheckedChange={(v) =>
                                            form.setData(
                                                'requires_reference',
                                                v,
                                            )
                                        }
                                    />
                                </div>
                            </Field>
                            <Field>
                                <div className="flex min-h-8 items-center justify-between gap-2">
                                    <FieldLabel htmlFor="pm-active">
                                        Active
                                    </FieldLabel>
                                    <Switch
                                        id="pm-active"
                                        checked={form.data.active}
                                        onCheckedChange={(v) =>
                                            form.setData('active', v)
                                        }
                                    />
                                </div>
                            </Field>
                        </div>
                    </FormSection>

                    <InputError role="alert" message={form.refusal} />

                    <SaveBar
                        processing={form.processing}
                        onCancel={close}
                        label={
                            method ? 'Save changes' : 'Create payment method'
                        }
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
