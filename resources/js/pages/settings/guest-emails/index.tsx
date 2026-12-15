import { Head, router, useForm } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    reset,
    update,
} from '@/actions/App/Http/Controllers/Reservations/GuestEmailSettingsController';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { ConfirmButton } from '@/components/app/confirm-button';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { StatusBadge } from '@/components/app/status-badge';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';

type EmailTemplate = {
    email: string;
    label: string;
    subject: string;
    body: string;
    is_custom: boolean;
    placeholders: string[];
};

type Props = {
    templates: EmailTemplate[];
};

function GuestEmailEditor({
    propertyCode,
    template,
    editable,
    onDirtyChange,
}: {
    propertyCode: string;
    template: EmailTemplate;
    editable: boolean;
    onDirtyChange: (dirty: boolean) => void;
}) {
    const form = useForm({
        subject: template.subject,
        body: template.body,
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    useEffect(() => {
        onDirtyChange(form.isDirty);
    }, [form.isDirty, onDirtyChange]);

    return (
        <form
            noValidate
            className="grid gap-5"
            onSubmit={(event) => {
                event.preventDefault();
                if (!editable || form.processing) return;
                form.submit(
                    update({ property: propertyCode, email: template.email }),
                    { preserveScroll: true },
                );
            }}
        >
            <FormSection
                title={template.label}
                description={
                    template.is_custom
                        ? 'Customized for this property.'
                        : 'Using default template.'
                }
            >
                <div className="space-y-4">
                    <div className="flex items-center justify-between gap-2">
                        <StatusBadge
                            tone={template.is_custom ? 'success' : 'neutral'}
                        >
                            {template.is_custom ? 'Custom' : 'Default'}
                        </StatusBadge>
                        {editable && template.is_custom && (
                            <ConfirmButton
                                size="sm"
                                variant="ghost"
                                title={`Reset ${template.label}?`}
                                description="Your custom subject and text are replaced by the default."
                                confirmLabel="Reset to default"
                                onConfirm={() =>
                                    router.delete(
                                        reset.url({
                                            property: propertyCode,
                                            email: template.email,
                                        }),
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <RotateCcw className="size-4" />
                                Reset to default
                            </ConfirmButton>
                        )}
                    </div>
                    <Field>
                        <FieldLabel htmlFor="ge-subject">Subject</FieldLabel>
                        <Input
                            id="ge-subject"
                            disabled={!editable}
                            value={form.data.subject}
                            onChange={(e) =>
                                form.setData('subject', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.subject} />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="ge-body">
                            Body (plain text)
                        </FieldLabel>
                        <Textarea
                            id="ge-body"
                            rows={10}
                            disabled={!editable}
                            value={form.data.body}
                            onChange={(e) =>
                                form.setData('body', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.body} />
                    </Field>
                    <div className="rounded-md border bg-muted/40 p-3 text-xs">
                        <p className="mb-1.5 font-medium">
                            Supported placeholders
                        </p>
                        <div className="flex flex-wrap gap-1.5">
                            {template.placeholders.map((ph) => (
                                <span
                                    key={ph}
                                    className="rounded border bg-background px-1.5 py-0.5 font-mono"
                                >
                                    {`{${ph}}`}
                                </span>
                            ))}
                        </div>
                    </div>
                </div>
            </FormSection>
            {editable && (
                <SaveBar
                    processing={form.processing}
                    disabled={!form.isDirty}
                    onCancel={() => form.reset()}
                />
            )}
            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </form>
    );
}

export default function SettingsGuestEmailsIndex({ templates }: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const [selectedKey, setSelectedKey] = useState(templates[0]?.email ?? '');
    const [dirty, setDirty] = useState(false);
    const [pendingKey, setPendingKey] = useState<string | null>(null);
    const selected =
        templates.find((t) => t.email === selectedKey) ?? templates[0];

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Guest emails" />
            <PropertySettingsNav />
            <PageHeader
                title="Guest email templates"
                description="Customize automated plain-text guest emails and supported placeholders."
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <div className="grid gap-6 lg:grid-cols-4">
                <div className="space-y-1">
                    {templates.map((tpl) => (
                        <button
                            key={tpl.email}
                            type="button"
                            aria-current={selected?.email === tpl.email}
                            onClick={() => {
                                if (tpl.email === selected?.email) return;
                                if (dirty) setPendingKey(tpl.email);
                                else setSelectedKey(tpl.email);
                            }}
                            className={cn(
                                'flex w-full items-center justify-between rounded-md border px-3 py-2 text-left text-sm transition-colors',
                                selected?.email === tpl.email
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-background text-foreground hover:bg-muted',
                            )}
                        >
                            <span>{tpl.label}</span>
                            {tpl.is_custom && (
                                <span className="text-xs opacity-80">
                                    Custom
                                </span>
                            )}
                        </button>
                    ))}
                </div>
                <div className="lg:col-span-3">
                    {selected && (
                        <GuestEmailEditor
                            key={`${selected.email}-${selected.is_custom}-${selected.subject}`}
                            propertyCode={propertyCode}
                            template={selected}
                            editable={editable}
                            onDirtyChange={setDirty}
                        />
                    )}
                </div>
            </div>
            <UnsavedChangesDialog
                open={pendingKey !== null}
                onOpenChange={(open) => {
                    if (!open) setPendingKey(null);
                }}
                onDiscard={() => {
                    if (pendingKey) setSelectedKey(pendingKey);
                }}
            />
        </div>
    );
}
