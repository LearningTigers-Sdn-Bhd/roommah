import { http, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    preview as previewAction,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/RoomRevenuePolicyController';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import { RowErrors } from '@/components/app/row-errors';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { MoneyText } from '@/components/app/money-text';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type {
    EnumChoice,
    RoomRevenuePolicy,
    RoomRevenuePolicyPreview,
    TaxOption,
} from '@/features/catalogues/types';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type StepDraft = {
    days_before: string;
    amount: string;
    percent: string;
};

type Props = {
    property: string;
    tab: string;
    policy: RoomRevenuePolicy;
    roomTaxIds: number[];
    taxes: TaxOption[];
    initialPreview: RoomRevenuePolicyPreview;
    currency: string;
    currencyDecimals: number;
    chargeModes: EnumChoice[];
    rateBases: EnumChoice[];
    scopes: EnumChoice[];
    editable: boolean;
};

export function RoomRevenuePolicyForm({
    property,
    tab,
    policy,
    roomTaxIds,
    taxes,
    initialPreview,
    currency,
    currencyDecimals,
    chargeModes,
    rateBases,
    scopes,
    editable,
}: Props) {
    const isCancellation = tab === 'cancellation';
    const form = useForm({
        charge_mode: policy.chargeMode,
        amount: policy.amount ?? '',
        percent: policy.percent ?? '',
        percent_basis: policy.percentBasis ?? rateBases[0]?.value ?? '',
        applies_to: policy.appliesTo,
        steps: policy.steps.map((s): StepDraft => ({
            days_before: String(s.daysBefore),
            amount: s.amount ?? '',
            percent: s.percent ?? '',
        })),
        own_taxes: policy.ownTaxes,
        tax_ids: policy.ownTaxes ? policy.taxIds : roomTaxIds,
        text_en: policy.textEn,
        text_ms: policy.textMs,
    });
    const [preview, setPreview] =
        useState<RoomRevenuePolicyPreview>(initialPreview);
    const [previewing, setPreviewing] = useState(false);
    const unsaved = useUnsavedChanges(form.isDirty);

    function buildPayload() {
        return {
            charge_mode: form.data.charge_mode,
            amount: form.data.amount || null,
            percent: form.data.percent || null,
            percent_basis: form.data.percent_basis || null,
            applies_to: form.data.applies_to,
            steps: form.data.steps.map((s) => ({
                days_before: s.days_before,
                amount: s.amount || null,
                percent: s.percent || null,
            })),
            own_taxes: form.data.own_taxes,
            tax_ids: form.data.tax_ids,
            text_en: form.data.text_en,
            text_ms: form.data.text_ms,
        };
    }

    function refreshPreview() {
        setPreviewing(true);
        void http
            .getClient()
            .request({
                ...previewAction({ property, tab }),
                data: buildPayload(),
                headers: { Accept: 'application/json' },
            })
            .then((response) => {
                setPreview(
                    JSON.parse(response.data) as RoomRevenuePolicyPreview,
                );
            })
            .catch(() =>
                toast.error(
                    'The preview could not be updated. Check the amounts and try again.',
                ),
            )
            .finally(() => setPreviewing(false));
    }

    function addStep() {
        form.setData('steps', [
            ...form.data.steps,
            { days_before: '1', amount: '', percent: '' },
        ]);
    }

    function updateStep(index: number, patch: Partial<StepDraft>) {
        form.setData(
            'steps',
            form.data.steps.map((s, i) =>
                i === index ? { ...s, ...patch } : s,
            ),
        );
    }

    function removeStep(index: number) {
        form.setData(
            'steps',
            form.data.steps.filter((_, i) => i !== index),
        );
    }

    function toggleTax(id: number, checked: boolean) {
        form.setData(
            'tax_ids',
            checked
                ? [...form.data.tax_ids, id]
                : form.data.tax_ids.filter((item) => item !== id),
        );
    }

    return (
        <div className="grid gap-6 lg:grid-cols-5">
            <form
                noValidate
                className="grid gap-6 lg:col-span-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || form.processing) return;
                    form.transform(() => buildPayload());
                    form.submit(update({ property, tab }), {
                        preserveScroll: true,
                    });
                }}
            >
                <FormSection title="Charge rules">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field>
                            <FieldLabel htmlFor="pol-mode">
                                Charge mode
                            </FieldLabel>
                            <EnumSelect
                                id="pol-mode"
                                disabled={!editable}
                                value={form.data.charge_mode}
                                options={chargeModes}
                                onValueChange={(value) =>
                                    form.setData(
                                        'charge_mode',
                                        value as RoomRevenuePolicy['chargeMode'],
                                    )
                                }
                            />
                            <InputError message={form.errors.charge_mode} />
                        </Field>

                        {scopes.length > 1 && (
                            <Field>
                                <FieldLabel htmlFor="pol-scope">
                                    Applies to
                                </FieldLabel>
                                <EnumSelect
                                    id="pol-scope"
                                    disabled={!editable}
                                    value={form.data.applies_to}
                                    options={scopes}
                                    onValueChange={(value) =>
                                        form.setData('applies_to', value)
                                    }
                                />
                                <InputError message={form.errors.applies_to} />
                            </Field>
                        )}

                        {!isCancellation &&
                            form.data.charge_mode === 'fixed_amount' && (
                                <Field>
                                    <FieldLabel htmlFor="pol-amount">
                                        Amount ({currency})
                                    </FieldLabel>
                                    <MoneyInput
                                        id="pol-amount"
                                        disabled={!editable}
                                        currency={currency}
                                        decimals={currencyDecimals}
                                        value={form.data.amount}
                                        onValueChange={(value) =>
                                            form.setData('amount', value)
                                        }
                                    />
                                    <InputError message={form.errors.amount} />
                                </Field>
                            )}

                        {!isCancellation &&
                            form.data.charge_mode === 'percentage' && (
                                <Field>
                                    <FieldLabel htmlFor="pol-percent">
                                        Percentage (%)
                                    </FieldLabel>
                                    <Input
                                        id="pol-percent"
                                        type="text"
                                        inputMode="decimal"
                                        disabled={!editable}
                                        value={form.data.percent}
                                        onChange={(e) =>
                                            form.setData(
                                                'percent',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={form.errors.percent} />
                                </Field>
                            )}

                        {form.data.charge_mode === 'percentage' && (
                            <Field>
                                <FieldLabel htmlFor="pol-basis">
                                    Percent basis
                                </FieldLabel>
                                <EnumSelect
                                    id="pol-basis"
                                    disabled={!editable}
                                    value={form.data.percent_basis}
                                    options={rateBases}
                                    onValueChange={(value) =>
                                        form.setData('percent_basis', value)
                                    }
                                />
                                <InputError
                                    message={form.errors.percent_basis}
                                />
                            </Field>
                        )}
                    </div>
                </FormSection>

                {isCancellation && form.data.charge_mode !== 'free' && (
                    <FormSection title="Cancellation steps">
                        <div className="space-y-3">
                            {form.data.steps.map((step, idx) => (
                                <div
                                    key={idx}
                                    className="grid items-end gap-2 rounded-md border p-3 sm:grid-cols-3"
                                >
                                    <Field>
                                        <FieldLabel>
                                            Days before arrival
                                        </FieldLabel>
                                        <Input
                                            type="number"
                                            min={0}
                                            max={365}
                                            disabled={!editable}
                                            aria-label={`Days before arrival ${idx + 1}`}
                                            value={step.days_before}
                                            onChange={(e) =>
                                                updateStep(idx, {
                                                    days_before: e.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel>
                                            {form.data.charge_mode ===
                                            'fixed_amount'
                                                ? `Amount (${currency})`
                                                : 'Percent (%)'}
                                        </FieldLabel>
                                        {form.data.charge_mode ===
                                        'fixed_amount' ? (
                                            <MoneyInput
                                                disabled={!editable}
                                                currency={currency}
                                                decimals={currencyDecimals}
                                                aria-label={`Amount ${idx + 1}`}
                                                value={step.amount}
                                                onValueChange={(value) =>
                                                    updateStep(idx, {
                                                        amount: value,
                                                    })
                                                }
                                            />
                                        ) : (
                                            <Input
                                                type="text"
                                                inputMode="decimal"
                                                disabled={!editable}
                                                aria-label={`Percent ${idx + 1}`}
                                                value={step.percent}
                                                onChange={(e) =>
                                                    updateStep(idx, {
                                                        percent: e.target.value,
                                                    })
                                                }
                                            />
                                        )}
                                    </Field>
                                    {editable && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => removeStep(idx)}
                                        >
                                            <Trash2 className="size-4" />
                                            Remove
                                        </Button>
                                    )}
                                    <RowErrors
                                        errors={form.errors}
                                        row={`steps.${idx}`}
                                    />
                                </div>
                            ))}
                            {editable && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addStep}
                                >
                                    <Plus />
                                    Add step
                                </Button>
                            )}
                            <InputError message={form.errors.steps} />
                        </div>
                    </FormSection>
                )}

                <FormSection title="Taxes">
                    <div className="space-y-3">
                        <div className="flex items-center justify-between gap-2">
                            <FieldLabel htmlFor="pol-own-taxes">
                                Use custom taxes instead of room revenue taxes
                            </FieldLabel>
                            <Switch
                                id="pol-own-taxes"
                                disabled={!editable}
                                checked={form.data.own_taxes}
                                onCheckedChange={(v) =>
                                    form.setData('own_taxes', v)
                                }
                            />
                        </div>
                        {form.data.own_taxes && (
                            <div className="grid gap-2 sm:grid-cols-2">
                                {taxes.map((tax) => (
                                    <label
                                        key={tax.id}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            disabled={!editable}
                                            checked={form.data.tax_ids.includes(
                                                tax.id,
                                            )}
                                            onCheckedChange={(checked) =>
                                                toggleTax(
                                                    tax.id,
                                                    checked === true,
                                                )
                                            }
                                        />
                                        <span>{tax.name}</span>
                                    </label>
                                ))}
                            </div>
                        )}
                        <InputError message={form.errors.tax_ids} />
                    </div>
                </FormSection>

                <FormSection title="Guest policy text">
                    <div className="grid gap-3">
                        <Field>
                            <FieldLabel htmlFor="pol-text-en">
                                English
                            </FieldLabel>
                            <Textarea
                                id="pol-text-en"
                                rows={3}
                                disabled={!editable}
                                value={form.data.text_en}
                                onChange={(e) =>
                                    form.setData('text_en', e.target.value)
                                }
                            />
                            <InputError message={form.errors.text_en} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="pol-text-ms">
                                Bahasa Melayu
                            </FieldLabel>
                            <Textarea
                                id="pol-text-ms"
                                rows={3}
                                disabled={!editable}
                                value={form.data.text_ms}
                                onChange={(e) =>
                                    form.setData('text_ms', e.target.value)
                                }
                            />
                            <InputError message={form.errors.text_ms} />
                        </Field>
                    </div>
                </FormSection>

                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        onCancel={() => {
                            form.reset();
                            setPreview(initialPreview);
                        }}
                    />
                )}
            </form>

            <div className="space-y-4 lg:col-span-2">
                <FormSection
                    title="Server preview"
                    description={`Sample ${preview.sampleNights}-night stay at ${currency} ${preview.sampleNight}/night.`}
                >
                    <div className="space-y-3 text-sm">
                        {editable && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={previewing}
                                onClick={refreshPreview}
                            >
                                {previewing
                                    ? 'Refreshing...'
                                    : 'Refresh preview'}
                            </Button>
                        )}
                        {preview.lines.map((line, index) => (
                            <div
                                key={index}
                                className="space-y-1 rounded-md border p-3"
                            >
                                <p className="font-medium">{line.label}</p>
                                {line.free ? (
                                    <p className="text-muted-foreground">
                                        No charge
                                    </p>
                                ) : (
                                    <div className="grid grid-cols-3 gap-2 text-xs">
                                        <div>
                                            <span className="block text-muted-foreground">
                                                Net
                                            </span>
                                            {line.net ? (
                                                <MoneyText
                                                    amount={line.net}
                                                    currency={currency}
                                                    decimals={currencyDecimals}
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </div>
                                        <div>
                                            <span className="block text-muted-foreground">
                                                Local total
                                            </span>
                                            {line.localTotal ? (
                                                <MoneyText
                                                    amount={line.localTotal}
                                                    currency={currency}
                                                    decimals={currencyDecimals}
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </div>
                                        <div>
                                            <span className="block text-muted-foreground">
                                                Foreign total
                                            </span>
                                            {line.foreignTotal ? (
                                                <MoneyText
                                                    amount={line.foreignTotal}
                                                    currency={currency}
                                                    decimals={currencyDecimals}
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </div>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </FormSection>
            </div>

            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
