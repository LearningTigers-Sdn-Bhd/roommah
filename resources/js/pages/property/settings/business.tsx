import { Head, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { update } from '@/actions/App/Http/Controllers/Property/PropertyBusinessController';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { RowErrors } from '@/components/app/row-errors';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type Licence = {
    id: number | null;
    issuer: string;
    number: string;
    expires_on: string | null;
    show_on_documents: boolean;
    position?: number;
};

type Props = {
    legal_name: string | null;
    registration_number: string | null;
    tin: string | null;
    licences: Licence[];
};

function BusinessForm({
    legal_name,
    registration_number,
    tin,
    licences,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const form = useForm({
        legal_name: legal_name ?? '',
        registration_number: registration_number ?? '',
        tin: tin ?? '',
        licences: licences.map((l) => ({
            id: l.id,
            issuer: l.issuer,
            number: l.number,
            expires_on: l.expires_on ?? '',
            show_on_documents: l.show_on_documents,
        })),
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    function addLicence() {
        form.setData('licences', [
            ...form.data.licences,
            {
                id: null,
                issuer: '',
                number: '',
                expires_on: '',
                show_on_documents: true,
            },
        ]);
    }

    function updateLicence(
        index: number,
        patch: Partial<(typeof form.data.licences)[number]>,
    ) {
        form.setData(
            'licences',
            form.data.licences.map((row, idx) =>
                idx === index ? { ...row, ...patch } : row,
            ),
        );
    }

    function removeLicence(index: number) {
        form.setData(
            'licences',
            form.data.licences.filter((_, idx) => idx !== index),
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Business details" />
            <PropertySettingsNav />
            <PageHeader
                title="Business details"
                description="Legal entity, tax identification and operating licences printed on invoices and receipts."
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
                        legal_name: data.legal_name.trim() || null,
                        registration_number:
                            data.registration_number.trim() || null,
                        tin: data.tin.trim() || null,
                        licences: data.licences.map((l) => ({
                            id: l.id,
                            issuer: l.issuer,
                            number: l.number,
                            expires_on: l.expires_on.trim() || null,
                            show_on_documents: l.show_on_documents,
                        })),
                    }));
                    form.submit(update(propertyCode), { preserveScroll: true });
                }}
            >
                <FormSection title="Legal entity">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field className="sm:col-span-2">
                            <FieldLabel htmlFor="biz-legal">
                                Legal name
                            </FieldLabel>
                            <Input
                                id="biz-legal"
                                disabled={!editable}
                                value={form.data.legal_name}
                                onChange={(e) =>
                                    form.setData('legal_name', e.target.value)
                                }
                            />
                            <InputError message={form.errors.legal_name} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="biz-reg">
                                Registration number
                            </FieldLabel>
                            <Input
                                id="biz-reg"
                                disabled={!editable}
                                value={form.data.registration_number}
                                onChange={(e) =>
                                    form.setData(
                                        'registration_number',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.registration_number}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="biz-tin">
                                Tax identification number (TIN)
                            </FieldLabel>
                            <Input
                                id="biz-tin"
                                disabled={!editable}
                                value={form.data.tin}
                                onChange={(e) =>
                                    form.setData('tin', e.target.value)
                                }
                            />
                            <InputError message={form.errors.tin} />
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Licences">
                    <div className="space-y-3">
                        {form.data.licences.map((licence, idx) => (
                            <div
                                key={licence.id ?? `new-${idx}`}
                                className="grid gap-3 rounded-md border p-3 sm:grid-cols-2"
                            >
                                <Field>
                                    <FieldLabel>Issuer</FieldLabel>
                                    <Input
                                        disabled={!editable}
                                        aria-label={`Issuer ${idx + 1}`}
                                        value={licence.issuer}
                                        onChange={(e) =>
                                            updateLicence(idx, {
                                                issuer: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field>
                                    <FieldLabel>Licence number</FieldLabel>
                                    <Input
                                        disabled={!editable}
                                        aria-label={`Licence number ${idx + 1}`}
                                        value={licence.number}
                                        onChange={(e) =>
                                            updateLicence(idx, {
                                                number: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field>
                                    <FieldLabel>
                                        Expires on (optional)
                                    </FieldLabel>
                                    <Input
                                        type="date"
                                        disabled={!editable}
                                        aria-label={`Expires on ${idx + 1}`}
                                        value={licence.expires_on}
                                        onChange={(e) =>
                                            updateLicence(idx, {
                                                expires_on: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <RowErrors
                                    errors={form.errors}
                                    row={`licences.${idx}`}
                                />
                                <div className="flex items-end justify-between gap-2">
                                    <label className="flex items-center gap-2 text-sm">
                                        <Switch
                                            disabled={!editable}
                                            checked={licence.show_on_documents}
                                            onCheckedChange={(v) =>
                                                updateLicence(idx, {
                                                    show_on_documents: v,
                                                })
                                            }
                                        />
                                        <span>Show on documents</span>
                                    </label>
                                    {editable && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => removeLicence(idx)}
                                        >
                                            <Trash2 className="size-4" />
                                            Remove
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))}
                        {editable && form.data.licences.length < 20 && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={addLicence}
                            >
                                <Plus />
                                Add licence
                            </Button>
                        )}
                        <InputError message={form.errors.licences} />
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

/** Starts again from the saved licences, so the next save updates new ones instead of replacing them. */
export default function PropertySettingsBusiness(props: Props) {
    return (
        <BusinessForm
            key={props.licences.map((licence) => licence.id).join()}
            {...props}
        />
    );
}
