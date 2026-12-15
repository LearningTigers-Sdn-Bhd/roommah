import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { OfficeField, type FieldSpec } from '@/components/app/office-field';
import { Input } from '@/components/ui/input';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { update } from '@/routes/finance/e-invoices/settings';
const supplier = {
    supplier_name: 'Legal name',
    supplier_tin: 'Tax identification number',
    supplier_brn: 'Business registration number',
    supplier_msic: 'MSIC code',
    supplier_email: 'Email',
    supplier_phone: 'Phone',
    supplier_address_line1: 'Street address',
    supplier_city: 'City',
    supplier_postcode: 'Postcode',
    supplier_state_code: 'State code',
};
const credentials = {
    client_id: 'Client ID',
    client_secret: 'Client secret',
    certificate: 'Certificate (PEM)',
    private_key: 'Private key (PEM)',
};
export type Settings = Record<keyof typeof supplier, string | null> &
    Record<`has_${keyof typeof credentials}`, boolean> & {
        enabled: boolean;
        consolidation_enabled: boolean;
        environment: string;
    };
export function SupplierForm({
    settings,
    property,
    editable,
}: {
    settings: Settings;
    property: string;
    editable: boolean;
}) {
    const [reading, setReading] = useState(0);
    const [revision, setRevision] = useState(0);
    const form = useRefusableForm<Record<string, string | boolean>>({
        ...Object.fromEntries(
            (Object.keys(supplier) as (keyof typeof supplier)[]).map((k) => [
                k,
                settings[k] ?? '',
            ]),
        ),
        enabled: settings.enabled,
        environment: settings.environment,
        consolidation_enabled: settings.consolidation_enabled,
        live_confirmed: false,
        client_id: '',
        client_secret: '',
        certificate: '',
        private_key: '',
    });
    const production = form.data.environment === 'production';
    function input(field: FieldSpec) {
        return (
            <OfficeField
                key={field.name}
                field={field}
                value={form.data[field.name]}
                error={form.errors[field.name]}
                change={(v) =>
                    form.setData((prev) => ({
                        ...prev,
                        [field.name]: v,
                        ...(field.name === 'environment'
                            ? { live_confirmed: false }
                            : {}),
                    }))
                }
            />
        );
    }
    async function load(name: string, file?: File) {
        form.setData(name, '');
        form.clearErrors(name);
        if (!file) return;
        if (file.size > 20000) {
            form.setError(
                name,
                'Choose a PEM file no larger than 20,000 bytes.',
            );
            return;
        }
        setReading((n) => n + 1);
        try {
            form.setData(name, await file.text());
        } catch {
            form.setError(
                name,
                'Cannot read this file. Choose a readable PEM file.',
            );
        } finally {
            setReading((n) => n - 1);
        }
    }
    return (
        <fieldset
            className="grid min-w-0 gap-6 rounded-xl border bg-card p-5"
            disabled={!editable || form.processing || reading > 0}
        >
            <FormSection title="Submission mode">
                {input({
                    name: 'environment',
                    label: 'Environment',
                    options: {
                        offline: 'Offline',
                        sandbox: 'Sandbox',
                        production: 'Production',
                    },
                })}
                {input({
                    name: 'enabled',
                    type: 'checkbox',
                    label: 'Enable e-invoices',
                })}
                {input({
                    name: 'consolidation_enabled',
                    type: 'checkbox',
                    label: 'Enable automatic consolidation',
                })}
                {production &&
                    input({
                        name: 'live_confirmed',
                        type: 'checkbox',
                        label: 'Confirm this property goes live with LHDN',
                        required: true,
                    })}
            </FormSection>
            <FormSection title="Supplier">
                <div className="grid gap-4 sm:grid-cols-2">
                    {Object.entries(supplier).map(([name, label]) =>
                        input({
                            name,
                            label,
                            type: name === 'supplier_email' ? 'email' : 'text',
                        }),
                    )}
                </div>
            </FormSection>
            <FormSection
                title="Credentials"
                description="Leave blank to keep saved values. Stored credentials are never returned."
            >
                <div className="grid gap-4 sm:grid-cols-2" key={revision}>
                    {(
                        Object.keys(credentials) as (keyof typeof credentials)[]
                    ).map((name) => {
                        const label =
                            credentials[name] +
                            (settings[`has_${name}`]
                                ? ' · Saved'
                                : ' · Not saved');
                        return name.startsWith('client') ? (
                            input({ name, label, type: 'password' })
                        ) : (
                            <label className="grid gap-2 text-sm" key={name}>
                                {label}
                                <Input
                                    type="file"
                                    accept=".pem,.crt,.key"
                                    aria-invalid={!!form.errors[name]}
                                    onChange={(e) =>
                                        void load(name, e.target.files?.[0])
                                    }
                                />
                                <InputError message={form.errors[name]} />
                            </label>
                        );
                    })}
                </div>
            </FormSection>
            <InputError message={form.refusal} role="alert" />
            {editable && (
                <ConfirmButton
                    disabled={
                        !!reading ||
                        form.processing ||
                        !!(production && !form.data.live_confirmed) ||
                        !!form.errors.private_key ||
                        !!form.errors.certificate
                    }
                    title="Save e-invoice settings?"
                    description={
                        'Apply supplier details and credentials to ' +
                        form.data.environment +
                        ' for this property.'
                    }
                    confirmLabel="Save"
                    onConfirm={() =>
                        form.send(update(property), () => {
                            form.setData((prev) => ({
                                ...prev,
                                client_id: '',
                                client_secret: '',
                                certificate: '',
                                private_key: '',
                                live_confirmed: false,
                            }));
                            setRevision((v) => v + 1);
                        })
                    }
                >
                    Save settings
                </ConfirmButton>
            )}
        </fieldset>
    );
}
