import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, FileText, Plus } from 'lucide-react';
import { useState } from 'react';
import {
    general as generalRoute,
    layout as layoutRoute,
    update,
    updateFields,
} from '@/actions/App/Http/Controllers/Registration/RegistrationCardSettingsController';
import {
    edit as editTermsRoute,
    index as termsIndexRoute,
    storeDocument,
} from '@/actions/App/Http/Controllers/Registration/RegistrationTermsController';
import { DateText } from '@/components/app/date-text';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { StatusBadge } from '@/components/app/status-badge';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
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
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

type CardSettings = {
    registration_card_scope: string;
    card_required_for_check_in: boolean;
    registration_card_header: string;
    security_deposit_amount: string;
    id_document_retention_days: number | null;
    currency: string;
    core_settings_locked: boolean;
};

type CardField = {
    field: string;
    label: string;
    group: string;
    groupLabel: string;
    visibility: string;
    displayOnly: boolean;
    canHide: boolean;
    canRequire: boolean;
    note: string | null;
};

type TermsDoc = {
    id: number;
    name: string;
    isDefault: boolean;
    canDelete: boolean;
    roomTypeCount: number;
    languages: { locale: string; label: string; version: number | null }[];
    lastPublishedAt: string | null;
};

type Props = {
    settings: CardSettings;
    propertyName: string;
    tab: 'general' | 'layout' | 'terms';
    canManageTerms: boolean;
    registrationCardScopes?: Option[];
    header?: string;
    headers?: Option[];
    fields?: CardField[];
    termsPresets?: Option[];
    defaultTermsPreset?: string;
    termsDocuments?: TermsDoc[];
};

export default function SettingsRegistrationCardEdit({
    settings,
    tab,
    canManageTerms,
    registrationCardScopes = [],
    header,
    headers = [],
    fields = [],
    termsPresets = [],
    defaultTermsPreset = '',
    termsDocuments = [],
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const { editable: termsEditable } = useSetupAccess(
        'registration-card.manage-terms',
    );
    const { currencyDecimals } = usePage().props;
    const [createDocOpen, setCreateDocOpen] = useState(false);

    const generalForm = useForm({
        registration_card_scope: settings.registration_card_scope,
        card_required_for_check_in: settings.card_required_for_check_in,
        id_document_retention_days:
            settings.id_document_retention_days !== null
                ? String(settings.id_document_retention_days)
                : '',
        security_deposit_amount: settings.security_deposit_amount,
    });

    const layoutForm = useForm({
        header: header ?? settings.registration_card_header,
        order: fields.map((f) => f.field),
        fields: Object.fromEntries(fields.map((f) => [f.field, f.visibility])),
    });

    const docForm = useForm({
        name: '',
        preset: defaultTermsPreset || termsPresets[0]?.value || '',
    });

    const unsaved = useUnsavedChanges(
        (tab === 'general' && generalForm.isDirty) ||
            (tab === 'layout' && layoutForm.isDirty),
    );

    const fieldMap = new Map(fields.map((f) => [f.field, f]));

    function moveField(index: number, direction: -1 | 1) {
        const target = index + direction;
        if (target < 0 || target >= layoutForm.data.order.length) return;
        const next = [...layoutForm.data.order];
        [next[index], next[target]] = [next[target], next[index]];
        layoutForm.setData('order', next);
    }

    const tabs = [
        {
            key: 'general',
            label: 'General',
            href: generalRoute.url(propertyCode),
        },
        {
            key: 'layout',
            label: 'Layout & fields',
            href: layoutRoute.url(propertyCode),
        },
        ...(canManageTerms
            ? [
                  {
                      key: 'terms',
                      label: 'Terms & conditions',
                      href: termsIndexRoute.url(propertyCode),
                  },
              ]
            : []),
    ];

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Registration card" />
            <PropertySettingsNav />
            <PageHeader
                title="Registration card"
                description="Configure guest registration card rules, field visibility and signable terms."
                actions={
                    tab === 'terms' &&
                    termsEditable && (
                        <Button onClick={() => setCreateDocOpen(true)}>
                            <Plus />
                            New terms document
                        </Button>
                    )
                }
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <div className="flex flex-wrap gap-1.5">
                {tabs.map((item) => (
                    <Link
                        key={item.key}
                        href={item.href}
                        aria-current={tab === item.key ? 'page' : undefined}
                        className={cn(
                            'rounded-md border px-3 py-1.5 text-sm font-medium transition-colors',
                            tab === item.key
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                        )}
                    >
                        {item.label}
                    </Link>
                ))}
            </div>

            {tab === 'general' && (
                <form
                    noValidate
                    className="grid gap-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!editable || generalForm.processing) return;
                        generalForm.transform((data) => ({
                            ...data,
                            id_document_retention_days:
                                data.id_document_retention_days.trim() === ''
                                    ? null
                                    : Number(data.id_document_retention_days),
                        }));
                        generalForm.submit(update(propertyCode), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <FormSection title="Check-in requirements">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="rc-scope">
                                    Who signs a registration card
                                </FieldLabel>
                                <EnumSelect
                                    id="rc-scope"
                                    disabled={!editable}
                                    value={
                                        generalForm.data.registration_card_scope
                                    }
                                    options={registrationCardScopes}
                                    onValueChange={(v) =>
                                        generalForm.setData(
                                            'registration_card_scope',
                                            v,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        generalForm.errors
                                            .registration_card_scope
                                    }
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="rc-deposit">
                                    Security deposit ({settings.currency})
                                </FieldLabel>
                                <MoneyInput
                                    id="rc-deposit"
                                    disabled={!editable}
                                    currency={settings.currency}
                                    decimals={currencyDecimals ?? 2}
                                    value={
                                        generalForm.data.security_deposit_amount
                                    }
                                    onValueChange={(v) =>
                                        generalForm.setData(
                                            'security_deposit_amount',
                                            v,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        generalForm.errors
                                            .security_deposit_amount
                                    }
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="rc-retention">
                                    ID document retention (days, optional)
                                </FieldLabel>
                                <Input
                                    id="rc-retention"
                                    type="number"
                                    min={1}
                                    max={3650}
                                    disabled={!editable}
                                    value={
                                        generalForm.data
                                            .id_document_retention_days
                                    }
                                    onChange={(e) =>
                                        generalForm.setData(
                                            'id_document_retention_days',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        generalForm.errors
                                            .id_document_retention_days
                                    }
                                />
                            </Field>
                            <Field className="flex items-end">
                                <div className="flex min-h-9 w-full items-center justify-between gap-2">
                                    <FieldLabel htmlFor="rc-required">
                                        Require signed card before check-in
                                    </FieldLabel>
                                    <Switch
                                        id="rc-required"
                                        disabled={!editable}
                                        checked={
                                            generalForm.data
                                                .card_required_for_check_in
                                        }
                                        onCheckedChange={(v) =>
                                            generalForm.setData(
                                                'card_required_for_check_in',
                                                v,
                                            )
                                        }
                                    />
                                </div>
                            </Field>
                        </div>
                    </FormSection>
                    {editable && (
                        <SaveBar
                            processing={generalForm.processing}
                            disabled={!generalForm.isDirty}
                            onCancel={() => generalForm.reset()}
                        />
                    )}
                </form>
            )}

            {tab === 'layout' && (
                <form
                    noValidate
                    className="grid gap-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!editable || layoutForm.processing) return;
                        layoutForm.submit(updateFields(propertyCode), {
                            preserveScroll: true,
                        });
                    }}
                >
                    <FormSection title="Card header">
                        <div className="max-w-sm">
                            <Field>
                                <FieldLabel htmlFor="rc-header">
                                    Header layout
                                </FieldLabel>
                                <EnumSelect
                                    id="rc-header"
                                    disabled={!editable}
                                    value={layoutForm.data.header}
                                    options={headers}
                                    onValueChange={(v) =>
                                        layoutForm.setData('header', v)
                                    }
                                />
                                <InputError
                                    message={layoutForm.errors.header}
                                />
                            </Field>
                        </div>
                    </FormSection>

                    <FormSection title="Fields & order">
                        <div className="divide-y rounded-md border">
                            {layoutForm.data.order.map((fieldKey, idx) => {
                                const info = fieldMap.get(fieldKey);
                                if (!info) return null;
                                const visibilityOptions: Option[] = [
                                    ...(info.canHide
                                        ? [{ value: 'hidden', label: 'Hidden' }]
                                        : []),
                                    {
                                        value: 'optional',
                                        label: info.displayOnly
                                            ? 'Shown'
                                            : 'Optional',
                                    },
                                    ...(info.canRequire ||
                                    info.visibility === 'required'
                                        ? [
                                              {
                                                  value: 'required',
                                                  label: 'Required',
                                              },
                                          ]
                                        : []),
                                ];
                                return (
                                    <div
                                        key={fieldKey}
                                        className="flex flex-wrap items-center justify-between gap-3 p-3 text-sm"
                                    >
                                        <div className="space-y-0.5">
                                            <p className="font-medium">
                                                {info.label}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {info.groupLabel}
                                                {info.note
                                                    ? ` · ${info.note}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <div className="w-36">
                                                <EnumSelect
                                                    aria-label={`Visibility of ${info.label}`}
                                                    disabled={
                                                        !editable ||
                                                        visibilityOptions.length <=
                                                            1
                                                    }
                                                    value={
                                                        layoutForm.data.fields[
                                                            fieldKey
                                                        ]
                                                    }
                                                    options={visibilityOptions}
                                                    onValueChange={(v) =>
                                                        layoutForm.setData(
                                                            'fields',
                                                            {
                                                                ...layoutForm
                                                                    .data
                                                                    .fields,
                                                                [fieldKey]: v,
                                                            },
                                                        )
                                                    }
                                                />
                                            </div>
                                            {editable && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        disabled={idx === 0}
                                                        aria-label={`Move ${info.label} up`}
                                                        onClick={() =>
                                                            moveField(idx, -1)
                                                        }
                                                    >
                                                        <ArrowUp className="size-4" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        disabled={
                                                            idx ===
                                                            layoutForm.data
                                                                .order.length -
                                                                1
                                                        }
                                                        aria-label={`Move ${info.label} down`}
                                                        onClick={() =>
                                                            moveField(idx, 1)
                                                        }
                                                    >
                                                        <ArrowDown className="size-4" />
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </FormSection>
                    {editable && (
                        <SaveBar
                            processing={layoutForm.processing}
                            disabled={!layoutForm.isDirty}
                            onCancel={() => layoutForm.reset()}
                        />
                    )}
                </form>
            )}

            {tab === 'terms' && (
                <FormSection title="Terms documents">
                    <div className="divide-y rounded-md border">
                        {termsDocuments.map((doc) => (
                            <div
                                key={doc.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-3 text-sm"
                            >
                                <div className="space-y-1">
                                    <div className="flex items-center gap-2">
                                        <FileText className="size-4 text-muted-foreground" />
                                        <span className="font-medium">
                                            {doc.name}
                                        </span>
                                        {doc.isDefault && (
                                            <StatusBadge tone="success">
                                                Default
                                            </StatusBadge>
                                        )}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {doc.languages
                                            .map((l) =>
                                                l.version
                                                    ? `${l.label} v${l.version}`
                                                    : `${l.label} draft`,
                                            )
                                            .join(' · ')}
                                        {doc.lastPublishedAt && (
                                            <>
                                                {' '}
                                                · Published{' '}
                                                <DateText
                                                    value={doc.lastPublishedAt}
                                                />
                                            </>
                                        )}
                                    </p>
                                </div>
                                <Button asChild size="sm" variant="outline">
                                    <Link
                                        href={editTermsRoute.url({
                                            property: propertyCode,
                                            termsDocument: doc.id,
                                        })}
                                    >
                                        Edit terms
                                    </Link>
                                </Button>
                            </div>
                        ))}
                    </div>
                </FormSection>
            )}

            {createDocOpen && termsEditable && (
                <Dialog
                    open
                    onOpenChange={(open) => {
                        if (!open && !docForm.processing) {
                            setCreateDocOpen(false);
                        }
                    }}
                >
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>New terms document</DialogTitle>
                            <DialogDescription>
                                Create a separate set of terms that can be
                                assigned to specific room types.
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            noValidate
                            className="grid gap-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                if (docForm.processing) return;
                                docForm.submit(storeDocument(propertyCode), {
                                    onSuccess: () => setCreateDocOpen(false),
                                });
                            }}
                        >
                            <Field>
                                <FieldLabel htmlFor="td-name">Name</FieldLabel>
                                <Input
                                    id="td-name"
                                    required
                                    autoFocus
                                    value={docForm.data.name}
                                    onChange={(e) =>
                                        docForm.setData('name', e.target.value)
                                    }
                                />
                                <InputError message={docForm.errors.name} />
                            </Field>
                            {termsPresets.length > 0 && (
                                <Field>
                                    <FieldLabel htmlFor="td-preset">
                                        Starting template
                                    </FieldLabel>
                                    <EnumSelect
                                        id="td-preset"
                                        value={docForm.data.preset}
                                        options={termsPresets}
                                        onValueChange={(v) =>
                                            docForm.setData('preset', v)
                                        }
                                    />
                                    <InputError
                                        message={docForm.errors.preset}
                                    />
                                </Field>
                            )}
                            <SaveBar
                                processing={docForm.processing}
                                onCancel={() => setCreateDocOpen(false)}
                                label="Create document"
                            />
                        </form>
                    </DialogContent>
                </Dialog>
            )}

            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
