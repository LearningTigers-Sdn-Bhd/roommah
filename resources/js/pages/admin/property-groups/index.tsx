import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { show as propertyShow } from '@/routes/admin/properties';
import { store, update } from '@/routes/admin/property-groups';
import {
    destroy as removeProperty,
    store as addProperty,
} from '@/routes/admin/property-groups/properties';

type Props = {
    groups: App.Data.Property.PropertyGroupData[];
    availableProperties: App.Data.Property.PropertySummaryData[];
};

export default function PropertyGroupsIndex({
    groups,
    availableProperties,
}: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const createForm = useRefusableForm({ name: '' });
    const renameForm = useRefusableForm({ name: '' });
    const [editingId, setEditingId] = useState<number | null>(null);
    const [selectedByGroup, setSelectedByGroup] = useState<
        Record<number, string>
    >({});
    const [busy, setBusy] = useState(false);

    function createGroup(e: React.FormEvent) {
        e.preventDefault();
        createForm.send(store(), () => createForm.reset());
    }

    function saveRename(groupId: number) {
        renameForm.send(update(groupId), () => setEditingId(null));
    }

    function attachProperty(groupId: number) {
        const propertyCode = selectedByGroup[groupId];
        if (!propertyCode) return;
        setBusy(true);
        router.post(
            addProperty.url({ propertyGroup: groupId, property: propertyCode }),
            {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    setSelectedByGroup((prev) => ({ ...prev, [groupId]: '' })),
                onFinish: () => setBusy(false),
            },
        );
    }

    function detachProperty(groupId: number, propertyCode: string) {
        setBusy(true);
        router.delete(
            removeProperty.url({
                propertyGroup: groupId,
                property: propertyCode,
            }),
            {
                preserveScroll: true,
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Property groups" />
            <PageHeader
                title="Property groups"
                description="Group properties that share reporting and eligible cross-property staff grants."
            />

            {!locked && (
                <form
                    onSubmit={createGroup}
                    className="flex flex-wrap items-start gap-3 rounded-xl border p-4"
                >
                    <div className="grid flex-1 gap-1.5">
                        <Input
                            aria-label="New property group name"
                            placeholder="New group name"
                            value={createForm.data.name}
                            onChange={(e) =>
                                createForm.setData('name', e.target.value)
                            }
                            disabled={createForm.processing}
                            required
                        />
                        <InputError
                            role="alert"
                            message={
                                createForm.errors.name ?? createForm.refusal
                            }
                        />
                    </div>
                    <Button type="submit" disabled={createForm.processing}>
                        {createForm.processing ? 'Creating…' : 'Create group'}
                    </Button>
                </form>
            )}

            {!groups.length ? (
                <EmptyState
                    title="No property groups yet"
                    description="Create a group to organize multi-property portfolios."
                />
            ) : (
                <div className="grid gap-4">
                    {groups.map((group) => (
                        <section
                            key={group.id}
                            className="grid gap-4 rounded-xl border p-5"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                {editingId === group.id ? (
                                    <form
                                        className="flex flex-wrap items-center gap-2"
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            saveRename(group.id);
                                        }}
                                    >
                                        <Input
                                            aria-label="Rename property group"
                                            value={renameForm.data.name}
                                            onChange={(e) =>
                                                renameForm.setData(
                                                    'name',
                                                    e.target.value,
                                                )
                                            }
                                            disabled={renameForm.processing}
                                            required
                                        />
                                        <Button
                                            size="sm"
                                            type="submit"
                                            disabled={renameForm.processing}
                                        >
                                            Save
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            type="button"
                                            onClick={() => setEditingId(null)}
                                        >
                                            Cancel
                                        </Button>
                                        <InputError
                                            role="alert"
                                            className="w-full"
                                            message={
                                                renameForm.errors.name ??
                                                renameForm.refusal
                                            }
                                        />
                                    </form>
                                ) : (
                                    <div className="flex items-center gap-2">
                                        <h2 className="text-base font-semibold">
                                            {group.name}
                                        </h2>
                                        <StatusBadge tone="neutral">
                                            {group.properties.length} properties
                                        </StatusBadge>
                                    </div>
                                )}
                                {!locked && editingId !== group.id && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => {
                                            setEditingId(group.id);
                                            renameForm.clearErrors();
                                            renameForm.setData(
                                                'name',
                                                group.name,
                                            );
                                        }}
                                    >
                                        Rename
                                    </Button>
                                )}
                            </div>

                            {group.properties.length > 0 ? (
                                <ul className="divide-y rounded-lg border">
                                    {group.properties.map((p) => (
                                        <li
                                            key={p.code}
                                            className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                                        >
                                            <div>
                                                <Link
                                                    href={propertyShow(p.code)}
                                                    className="font-medium hover:underline"
                                                >
                                                    {p.name}
                                                </Link>{' '}
                                                <span className="font-mono text-xs text-muted-foreground">
                                                    {p.code}
                                                </span>
                                            </div>
                                            {!locked && (
                                                <ConfirmButton
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={busy}
                                                    title={`Remove ${p.name} from ${group.name}?`}
                                                    description="Refused if active staff currently hold cross-property group access."
                                                    confirmLabel="Remove"
                                                    onConfirm={() =>
                                                        detachProperty(
                                                            group.id,
                                                            p.code,
                                                        )
                                                    }
                                                >
                                                    Remove
                                                </ConfirmButton>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No properties in this group yet.
                                </p>
                            )}

                            {!locked && availableProperties.length > 0 && (
                                <div className="flex flex-wrap items-center gap-2 pt-1">
                                    <select
                                        aria-label={`Add property to ${group.name}`}
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
                                        value={selectedByGroup[group.id] ?? ''}
                                        onChange={(e) =>
                                            setSelectedByGroup((prev) => ({
                                                ...prev,
                                                [group.id]: e.target.value,
                                            }))
                                        }
                                        disabled={busy}
                                    >
                                        <option value="">
                                            Select unassigned property…
                                        </option>
                                        {availableProperties.map((p) => (
                                            <option key={p.code} value={p.code}>
                                                {p.name} ({p.code})
                                            </option>
                                        ))}
                                    </select>
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        disabled={
                                            busy || !selectedByGroup[group.id]
                                        }
                                        onClick={() => attachProperty(group.id)}
                                    >
                                        Add property
                                    </Button>
                                </div>
                            )}
                        </section>
                    ))}
                </div>
            )}
        </div>
    );
}
