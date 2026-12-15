import { Head, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { update } from '@/actions/App/Http/Controllers/Property/AgeGroupController';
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
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type AgeGroup = {
    id: number;
    label: string;
    min_age: number;
    max_age: number;
};

type Props = {
    ageGroups: AgeGroup[];
};

function AgeGroupsForm({ ageGroups }: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const form = useForm({
        groups: ageGroups.map((g) => ({
            id: g.id as number | null,
            label: g.label,
            max_age: String(g.max_age),
        })),
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    function addGroup() {
        form.setData('groups', [
            ...form.data.groups,
            { id: null, label: '', max_age: '12' },
        ]);
    }

    function updateGroup(
        index: number,
        patch: Partial<(typeof form.data.groups)[number]>,
    ) {
        form.setData(
            'groups',
            form.data.groups.map((row, idx) =>
                idx === index ? { ...row, ...patch } : row,
            ),
        );
    }

    function removeGroup(index: number) {
        form.setData(
            'groups',
            form.data.groups.filter((_, idx) => idx !== index),
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-4xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Age groups" />
            <PropertySettingsNav />
            <PageHeader
                title="Child age groups"
                description="Define child age bands used for rate plans and per-guest charge items. Guests above the highest age band count as adults."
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
                        groups: data.groups.map((g) => ({
                            id: g.id,
                            label: g.label,
                            max_age: g.max_age,
                        })),
                    }));
                    form.submit(update(propertyCode), { preserveScroll: true });
                }}
            >
                <FormSection title="Age bands">
                    <div className="space-y-3">
                        {form.data.groups.map((group, idx) => (
                            <div
                                key={group.id ?? `new-${idx}`}
                                className="grid items-end gap-3 rounded-md border p-3 sm:grid-cols-3"
                            >
                                <Field className="sm:col-span-1">
                                    <FieldLabel>Label</FieldLabel>
                                    <Input
                                        disabled={!editable}
                                        placeholder="e.g. Infant, Child"
                                        aria-label={`Label ${idx + 1}`}
                                        value={group.label}
                                        onChange={(e) =>
                                            updateGroup(idx, {
                                                label: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field>
                                    <FieldLabel>Max age (0–17)</FieldLabel>
                                    <Input
                                        type="number"
                                        min={0}
                                        max={17}
                                        disabled={!editable}
                                        aria-label={`Max age ${idx + 1}`}
                                        value={group.max_age}
                                        onChange={(e) =>
                                            updateGroup(idx, {
                                                max_age: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                {editable && (
                                    <div className="flex justify-end">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => removeGroup(idx)}
                                        >
                                            <Trash2 className="size-4" />
                                            Remove
                                        </Button>
                                    </div>
                                )}
                                <RowErrors
                                    errors={form.errors}
                                    row={`groups.${idx}`}
                                />
                            </div>
                        ))}
                        {editable && form.data.groups.length < 10 && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={addGroup}
                            >
                                <Plus />
                                Add age group
                            </Button>
                        )}
                        <InputError message={form.errors.groups} />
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

/** Starts again from the saved groups, so the next save keeps new groups and their child prices. */
export default function PropertySettingsAgeGroups(props: Props) {
    return (
        <AgeGroupsForm
            key={props.ageGroups.map((group) => group.id).join()}
            {...props}
        />
    );
}
