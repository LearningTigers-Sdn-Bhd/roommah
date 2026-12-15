import { Head, useForm } from '@inertiajs/react';
import { update } from '@/actions/App/Http/Controllers/Property/PrintSettingsController';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type Option = { value: string; label: string };

type PrintSettings = {
    font: string;
    font_size: string;
    table_style: string;
    show_logo: boolean;
    show_address: boolean;
    show_contact: boolean;
    show_registration_number: boolean;
    show_tin: boolean;
    footer_text: string | null;
    show_unit_on_lines: boolean;
    nightly_breakdown: boolean;
    tax_breakdown: boolean;
    show_amount_in_words: boolean;
    show_signature_lines: boolean;
    bank_details: string | null;
    tax_ids: number[];
};

type TaxItem = {
    id: number;
    name: string;
    registration_number: string | null;
    enabled: boolean;
};

type Props = {
    settings: PrintSettings;
    taxes: TaxItem[];
    options: {
        fonts: Option[];
        font_sizes: Option[];
        table_styles: Option[];
    };
};

const DISPLAY_TOGGLES = [
    ['show_logo', 'Show property logo'],
    ['show_address', 'Show property address'],
    ['show_contact', 'Show contact details'],
    ['show_registration_number', 'Show business registration number'],
    ['show_tin', 'Show TIN'],
    ['show_unit_on_lines', 'Show unit / room on line items'],
    ['nightly_breakdown', 'Show nightly rate breakdown'],
    ['tax_breakdown', 'Show tax breakdown'],
    ['show_amount_in_words', 'Show total amount in words'],
    ['show_signature_lines', 'Show signature lines'],
] as const;

export default function SettingsPrintingEdit({
    settings,
    taxes,
    options,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const form = useForm({
        ...settings,
        footer_text: settings.footer_text ?? '',
        bank_details: settings.bank_details ?? '',
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    function toggleTax(id: number, checked: boolean) {
        form.setData(
            'tax_ids',
            checked
                ? [...form.data.tax_ids, id]
                : form.data.tax_ids.filter((item) => item !== id),
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Printing settings" />
            <PropertySettingsNav />
            <PageHeader
                title="Printing & PDF settings"
                description="Control typography, header fields, tax registration numbers and footers on printed PDFs."
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <form
                noValidate
                className="grid gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || form.processing) return;
                    form.transform((data) => ({
                        ...data,
                        footer_text: data.footer_text.trim() || null,
                        bank_details: data.bank_details.trim() || null,
                    }));
                    form.submit(update(propertyCode), { preserveScroll: true });
                }}
            >
                <FormSection title="Style">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field>
                            <FieldLabel htmlFor="pr-font">Font</FieldLabel>
                            <EnumSelect
                                id="pr-font"
                                disabled={!editable}
                                value={form.data.font}
                                options={options.fonts}
                                onValueChange={(v) => form.setData('font', v)}
                            />
                            <InputError message={form.errors.font} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="pr-size">Font size</FieldLabel>
                            <EnumSelect
                                id="pr-size"
                                disabled={!editable}
                                value={form.data.font_size}
                                options={options.font_sizes}
                                onValueChange={(v) =>
                                    form.setData('font_size', v)
                                }
                            />
                            <InputError message={form.errors.font_size} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="pr-table">
                                Table style
                            </FieldLabel>
                            <EnumSelect
                                id="pr-table"
                                disabled={!editable}
                                value={form.data.table_style}
                                options={options.table_styles}
                                onValueChange={(v) =>
                                    form.setData('table_style', v)
                                }
                            />
                            <InputError message={form.errors.table_style} />
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Document sections">
                    <div className="grid gap-x-6 gap-y-2.5 sm:grid-cols-2">
                        {DISPLAY_TOGGLES.map(([key, label]) => (
                            <div
                                key={key}
                                className="flex min-h-8 items-center justify-between gap-2"
                            >
                                <FieldLabel htmlFor={`pr-${key}`}>
                                    {label}
                                </FieldLabel>
                                <Switch
                                    id={`pr-${key}`}
                                    disabled={!editable}
                                    checked={form.data[key]}
                                    onCheckedChange={(v) =>
                                        form.setData(key, v)
                                    }
                                />
                            </div>
                        ))}
                    </div>
                </FormSection>

                {taxes.length > 0 && (
                    <FormSection title="Tax registration numbers on documents">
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
                                        onCheckedChange={(v) =>
                                            toggleTax(tax.id, v === true)
                                        }
                                    />
                                    <span>
                                        {tax.name}
                                        {tax.registration_number && (
                                            <span className="ml-1 font-mono text-xs text-muted-foreground">
                                                ({tax.registration_number})
                                            </span>
                                        )}
                                    </span>
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.tax_ids} />
                    </FormSection>
                )}

                <FormSection title="Footer & payment text">
                    <div className="grid gap-4">
                        <Field>
                            <FieldLabel htmlFor="pr-bank">
                                Bank transfer details (optional)
                            </FieldLabel>
                            <Textarea
                                id="pr-bank"
                                rows={3}
                                disabled={!editable}
                                value={form.data.bank_details}
                                onChange={(e) =>
                                    form.setData('bank_details', e.target.value)
                                }
                            />
                            <InputError message={form.errors.bank_details} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="pr-footer">
                                Footer text (optional)
                            </FieldLabel>
                            <Textarea
                                id="pr-footer"
                                rows={3}
                                disabled={!editable}
                                value={form.data.footer_text}
                                onChange={(e) =>
                                    form.setData('footer_text', e.target.value)
                                }
                            />
                            <InputError message={form.errors.footer_text} />
                        </Field>
                    </div>
                </FormSection>

                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        onCancel={() => form.reset()}
                    />
                )}
            </form>
            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
