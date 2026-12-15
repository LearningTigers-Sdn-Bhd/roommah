import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Trash2 } from 'lucide-react';
import {
    destroyDocument,
    edit as editTermsRoute,
    index as termsIndexRoute,
    storeVersion,
} from '@/actions/App/Http/Controllers/Registration/RegistrationTermsController';
import { DateText } from '@/components/app/date-text';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { ConfirmButton } from '@/components/app/confirm-button';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { StatusBadge } from '@/components/app/status-badge';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';

type TermsDoc = {
    id: number;
    name: string;
    isDefault: boolean;
    canDelete: boolean;
    roomTypeCount: number;
};

type VersionItem = {
    version: number;
    body: string;
    publishedAt: string;
    publishedBy: string | null;
    isTemplate: boolean;
};

type EditorData = {
    documentId: number;
    locale: string;
    localeOptions: { value: string; label: string; published: boolean }[];
    version: number | null;
    body: string;
    isDraft: boolean;
    publishedAt: string | null;
    publishedBy: string | null;
    placeholderValues: Record<string, string>;
    history: VersionItem[];
};

type Props = {
    document: TermsDoc;
    editor: EditorData;
};

export default function SettingsRegistrationCardTermsEdit({
    document: doc,
    editor,
}: Props) {
    const { propertyCode, locked, editable } = useSetupAccess(
        'registration-card.manage-terms',
    );
    const form = useForm({
        locale: editor.locale,
        body: editor.body,
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Edit terms: ${doc.name}`} />
            <PropertySettingsNav />
            <PageHeader
                title={doc.name}
                description="Publish a new version of these registration terms. Published versions are immutable for past signed cards."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <Link href={termsIndexRoute.url(propertyCode)}>
                                <ArrowLeft className="size-4" />
                                All terms
                            </Link>
                        </Button>
                        {editable && doc.canDelete && (
                            <ConfirmButton
                                size="sm"
                                variant="destructive"
                                title={`Delete ${doc.name}?`}
                                description="This terms document and its versions are removed. This cannot be undone."
                                confirmLabel="Delete document"
                                onConfirm={() =>
                                    router.delete(
                                        destroyDocument.url({
                                            property: propertyCode,
                                            termsDocument: doc.id,
                                        }),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                                Delete
                            </ConfirmButton>
                        )}
                    </div>
                }
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}

            <div className="flex flex-wrap gap-1.5">
                {editor.localeOptions.map((loc) => (
                    <Link
                        key={loc.value}
                        href={editTermsRoute.url(
                            { property: propertyCode, termsDocument: doc.id },
                            { query: { locale: loc.value } },
                        )}
                        aria-current={
                            editor.locale === loc.value ? 'page' : undefined
                        }
                        className={cn(
                            'rounded-md border px-3 py-1.5 text-sm font-medium transition-colors',
                            editor.locale === loc.value
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                        )}
                    >
                        {loc.label}
                        {!loc.published && ' (draft)'}
                    </Link>
                ))}
            </div>

            <form
                noValidate
                className="grid gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || form.processing) return;
                    form.submit(
                        storeVersion({
                            property: propertyCode,
                            termsDocument: doc.id,
                        }),
                        { preserveScroll: true },
                    );
                }}
            >
                <FormSection
                    title={
                        editor.version
                            ? `Version ${editor.version}`
                            : 'Draft (not yet published)'
                    }
                    description={
                        editor.publishedAt
                            ? `Last published by ${editor.publishedBy ?? 'system'}.`
                            : 'Edit the text below and publish version 1.'
                    }
                >
                    <div className="space-y-4">
                        <Field>
                            <FieldLabel htmlFor="terms-body">
                                Terms text
                            </FieldLabel>
                            <Textarea
                                id="terms-body"
                                rows={14}
                                disabled={!editable}
                                value={form.data.body}
                                onChange={(e) =>
                                    form.setData('body', e.target.value)
                                }
                            />
                            <InputError message={form.errors.body} />
                        </Field>
                        {Object.keys(editor.placeholderValues).length > 0 && (
                            <div className="rounded-md border bg-muted/40 p-3 text-xs">
                                <p className="mb-1.5 font-medium text-foreground">
                                    Available placeholders
                                </p>
                                <div className="flex flex-wrap gap-1.5">
                                    {Object.entries(
                                        editor.placeholderValues,
                                    ).map(([key, val]) => (
                                        <span
                                            key={key}
                                            className="rounded border bg-background px-1.5 py-0.5 font-mono"
                                            title={val}
                                        >
                                            {`{${key}}`}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </FormSection>

                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty && !editor.isDraft}
                        onCancel={() => form.reset()}
                        label="Publish new version"
                    />
                )}
            </form>

            {editor.history.length > 0 && (
                <FormSection title="Published history">
                    <div className="divide-y rounded-md border text-sm">
                        {editor.history.map((item) => (
                            <div
                                key={item.version}
                                className="flex flex-wrap items-center justify-between gap-2 p-3"
                            >
                                <div className="flex items-center gap-2">
                                    <StatusBadge>v{item.version}</StatusBadge>
                                    <span>{item.publishedBy ?? 'System'}</span>
                                </div>
                                <span className="text-xs text-muted-foreground">
                                    <DateText value={item.publishedAt} />
                                </span>
                            </div>
                        ))}
                    </div>
                </FormSection>
            )}

            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
