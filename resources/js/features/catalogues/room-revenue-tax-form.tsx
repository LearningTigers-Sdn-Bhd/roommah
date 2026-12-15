import type { UrlMethodPair } from '@inertiajs/core';
import { http, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Checkbox } from '@/components/ui/checkbox';
import type {
    RoomRevenuePreview,
    TaxOption,
} from '@/features/catalogues/types';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type Props = {
    taxes: TaxOption[];
    taxIds: number[];
    initialPreview: RoomRevenuePreview;
    currency: string;
    currencyDecimals: number;
    editable: boolean;
    previewRoute: UrlMethodPair;
    updateRoute: UrlMethodPair;
};

export function RoomRevenueTaxForm({
    taxes,
    taxIds,
    initialPreview,
    currency,
    currencyDecimals,
    editable,
    previewRoute,
    updateRoute,
}: Props) {
    const form = useForm({ tax_ids: taxIds });
    const [preview, setPreview] = useState<RoomRevenuePreview>(initialPreview);
    const [previewing, setPreviewing] = useState(false);
    const latestPreview = useRef(0);
    const unsaved = useUnsavedChanges(form.isDirty);

    function refreshPreview(nextIds: number[]) {
        const request = ++latestPreview.current;
        setPreviewing(true);
        void http
            .getClient()
            .request({
                ...previewRoute,
                data: { tax_ids: nextIds },
                headers: { Accept: 'application/json' },
            })
            .then((response) => {
                // A slower earlier answer must not replace the newest one.
                if (request === latestPreview.current) {
                    setPreview(JSON.parse(response.data) as RoomRevenuePreview);
                }
            })
            .catch(() =>
                toast.error(
                    'The preview could not be updated. Reload the page and try again.',
                ),
            )
            .finally(() => {
                if (request === latestPreview.current) setPreviewing(false);
            });
    }

    function toggleTax(id: number, checked: boolean) {
        const next = checked
            ? [...form.data.tax_ids, id]
            : form.data.tax_ids.filter((item) => item !== id);
        form.setData('tax_ids', next);
        refreshPreview(next);
    }

    return (
        <div className="grid gap-6 lg:grid-cols-5">
            <form
                noValidate
                className="grid gap-5 lg:col-span-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || form.processing) return;
                    form.submit(updateRoute, { preserveScroll: true });
                }}
            >
                <FormSection title="Applicable taxes">
                    <div className="grid gap-2.5 sm:grid-cols-2">
                        {taxes.map((tax) => (
                            <label
                                key={tax.id}
                                className="flex items-center gap-2 rounded-md border p-3 text-sm"
                            >
                                <Checkbox
                                    disabled={!editable}
                                    checked={form.data.tax_ids.includes(tax.id)}
                                    onCheckedChange={(checked) =>
                                        toggleTax(tax.id, checked === true)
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

            <div className="lg:col-span-2">
                <FormSection
                    title="Server preview"
                    description={
                        previewing
                            ? 'Updating sample calculation...'
                            : 'Sample room night calculated by the server.'
                    }
                >
                    <div className="space-y-3 text-sm">
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">
                                Sample room price
                            </span>
                            <MoneyText
                                amount={preview.sampleAmount}
                                currency={currency}
                                decimals={currencyDecimals}
                            />
                        </div>
                        {preview.refusal ? (
                            <Alert variant="destructive">
                                <AlertDescription>
                                    {preview.refusal}
                                </AlertDescription>
                            </Alert>
                        ) : (
                            <div className="space-y-2 border-t pt-3">
                                <div className="grid grid-cols-3 text-xs font-medium text-muted-foreground">
                                    <span>Line</span>
                                    <span className="text-right">Local</span>
                                    <span className="text-right">Foreign</span>
                                </div>
                                <div className="grid grid-cols-3">
                                    <span>Room net</span>
                                    <span className="text-right">
                                        {preview.localNet ? (
                                            <MoneyText
                                                amount={preview.localNet}
                                                currency={currency}
                                                decimals={currencyDecimals}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </span>
                                    <span className="text-right">
                                        {preview.foreignNet ? (
                                            <MoneyText
                                                amount={preview.foreignNet}
                                                currency={currency}
                                                decimals={currencyDecimals}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </span>
                                </div>
                                {preview.lines.map((line) => (
                                    <div
                                        key={line.taxId}
                                        className="grid grid-cols-3"
                                    >
                                        <span>
                                            {line.name}{' '}
                                            <span className="text-xs text-muted-foreground">
                                                (
                                                {line.inclusive
                                                    ? 'incl.'
                                                    : 'excl.'}
                                                )
                                            </span>
                                        </span>
                                        <span className="text-right">
                                            {line.localAmount ? (
                                                <MoneyText
                                                    amount={line.localAmount}
                                                    currency={currency}
                                                    decimals={currencyDecimals}
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </span>
                                        <span className="text-right">
                                            {line.foreignAmount ? (
                                                <MoneyText
                                                    amount={line.foreignAmount}
                                                    currency={currency}
                                                    decimals={currencyDecimals}
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </span>
                                    </div>
                                ))}
                                <div className="grid grid-cols-3 border-t pt-2 font-medium">
                                    <span>Total</span>
                                    <span className="text-right">
                                        {preview.localTotal ? (
                                            <MoneyText
                                                amount={preview.localTotal}
                                                currency={currency}
                                                decimals={currencyDecimals}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </span>
                                    <span className="text-right">
                                        {preview.foreignTotal ? (
                                            <MoneyText
                                                amount={preview.foreignTotal}
                                                currency={currency}
                                                decimals={currencyDecimals}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </span>
                                </div>
                            </div>
                        )}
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
