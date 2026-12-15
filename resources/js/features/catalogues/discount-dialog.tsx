import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/DiscountController';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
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
import type {
    DiscountRecord,
    EnumChoice,
    TransactionCodeOption,
} from '@/features/catalogues/types';

type Props = {
    property: string;
    discount?: DiscountRecord;
    types: EnumChoice[];
    scopes: EnumChoice[];
    charges: TransactionCodeOption[];
    currency: string;
    currencyDecimals: number;
    onClose: () => void;
};

export function DiscountDialog({
    property,
    discount,
    types,
    scopes,
    charges,
    currency,
    currencyDecimals,
    onClose,
}: Props) {
    const form = useRefusableForm({
        name: discount?.name ?? '',
        code: discount?.code ?? '',
        type:
            discount?.type ??
            (types[0]?.value as 'percent' | 'fixed') ??
            'percent',
        value: discount?.value ?? '',
        allow_override: discount?.allow_override ?? false,
        scope: discount?.scope ?? scopes[0]?.value ?? 'all',
        active: discount?.active ?? true,
        transaction_code_ids: discount?.selected_transaction_code_ids ?? [],
    });
    const [discard, setDiscard] = useState(false);

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    function toggleCharge(id: number, checked: boolean) {
        const next = checked
            ? [...form.data.transaction_code_ids, id]
            : form.data.transaction_code_ids.filter((item) => item !== id);
        form.setData('transaction_code_ids', next);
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
                    <DialogTitle>
                        {discount ? 'Edit discount' : 'Create discount'}
                    </DialogTitle>
                    <DialogDescription>
                        Set the discount type, amount and eligible charges.
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid min-w-0 gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing) return;
                        form.send(
                            discount
                                ? update({ property, discount: discount.id })
                                : store(property),
                            onClose,
                        );
                    }}
                >
                    <FormSection title="Details">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="disc-name">
                                    Name
                                </FieldLabel>
                                <Input
                                    id="disc-name"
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
                                <FieldLabel htmlFor="disc-code">
                                    Posting code
                                </FieldLabel>
                                <Input
                                    id="disc-code"
                                    value={form.data.code}
                                    aria-invalid={Boolean(form.errors.code)}
                                    onChange={(e) =>
                                        form.setData('code', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={form.errors.code} />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="disc-type">
                                    Type
                                </FieldLabel>
                                <EnumSelect
                                    id="disc-type"
                                    value={form.data.type}
                                    options={types}
                                    onValueChange={(value) => {
                                        form.setData({
                                            ...form.data,
                                            type: value as 'percent' | 'fixed',
                                            value: '',
                                        });
                                        form.clearErrors('type', 'value');
                                    }}
                                />
                                <InputError message={form.errors.type} />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="disc-value">
                                    {form.data.type === 'percent'
                                        ? 'Percentage (%)'
                                        : `Fixed amount (${currency})`}
                                </FieldLabel>
                                {form.data.type === 'percent' ? (
                                    <Input
                                        id="disc-value"
                                        type="text"
                                        inputMode="decimal"
                                        value={form.data.value}
                                        aria-invalid={Boolean(
                                            form.errors.value,
                                        )}
                                        onChange={(e) =>
                                            form.setData(
                                                'value',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                ) : (
                                    <MoneyInput
                                        id="disc-value"
                                        currency={currency}
                                        decimals={currencyDecimals}
                                        value={form.data.value}
                                        onValueChange={(value) =>
                                            form.setData('value', value)
                                        }
                                        required
                                    />
                                )}
                                <InputError message={form.errors.value} />
                            </Field>
                        </div>
                    </FormSection>

                    <FormSection title="Scope">
                        <Field>
                            <FieldLabel htmlFor="disc-scope">
                                Applies to
                            </FieldLabel>
                            <EnumSelect
                                id="disc-scope"
                                value={form.data.scope}
                                options={scopes}
                                onValueChange={(value) =>
                                    form.setData('scope', value)
                                }
                            />
                            <InputError message={form.errors.scope} />
                        </Field>
                        {form.data.scope === 'selected' && (
                            <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                {charges.map((charge) => (
                                    <label
                                        key={charge.id}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={form.data.transaction_code_ids.includes(
                                                charge.id,
                                            )}
                                            onCheckedChange={(checked) =>
                                                toggleCharge(
                                                    charge.id,
                                                    checked === true,
                                                )
                                            }
                                        />
                                        <span>
                                            <span className="font-mono text-xs text-muted-foreground">
                                                {charge.code}
                                            </span>{' '}
                                            {charge.name}
                                        </span>
                                    </label>
                                ))}
                            </div>
                        )}
                        <InputError
                            message={form.errors.transaction_code_ids}
                        />
                    </FormSection>

                    <FormSection title="Options">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field>
                                <div className="flex min-h-8 items-center justify-between gap-2">
                                    <FieldLabel htmlFor="disc-override">
                                        Allow override
                                    </FieldLabel>
                                    <Switch
                                        id="disc-override"
                                        checked={form.data.allow_override}
                                        onCheckedChange={(v) =>
                                            form.setData('allow_override', v)
                                        }
                                    />
                                </div>
                            </Field>
                            <Field>
                                <div className="flex min-h-8 items-center justify-between gap-2">
                                    <FieldLabel htmlFor="disc-active">
                                        Active
                                    </FieldLabel>
                                    <Switch
                                        id="disc-active"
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
                        label={discount ? 'Save changes' : 'Create discount'}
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
