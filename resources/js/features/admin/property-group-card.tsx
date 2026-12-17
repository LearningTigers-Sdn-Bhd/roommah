import { Link, router } from '@inertiajs/react';
import { Building2, Layers, Pencil, Plus, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { show } from '@/routes/admin/properties';
import { destroy as destroyGroup } from '@/routes/admin/property-groups';
import { destroy, store } from '@/routes/admin/property-groups/properties';

const dots = {
    live: 'bg-emerald-500',
    pending_approval: 'bg-amber-500',
    onboarding: 'bg-primary',
    suspended: 'bg-rose-500',
};

type Props = {
    group: App.Data.Property.PropertyGroupData;
    available: App.Data.Property.PropertySummaryData[];
    locked: boolean;
    onRename: () => void;
};

export function PropertyGroupCard({
    group,
    available,
    locked,
    onRename,
}: Props) {
    const [selected, setSelected] = useState('');
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const count = group.properties.length;

    return (
        <section
            aria-label={group.name}
            className="flex min-w-0 flex-col overflow-hidden rounded-xl border bg-card shadow-xs"
        >
            <header className="flex items-center gap-3 border-b bg-muted/40 px-4 py-3">
                <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary">
                    <Layers className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                    <h2 className="truncate font-semibold">{group.name}</h2>
                    <p className="text-xs text-muted-foreground">
                        {count} {count === 1 ? 'property' : 'properties'}
                    </p>
                </div>
                {!locked && (
                    <Button
                        size="icon"
                        variant="outline"
                        className="size-8"
                        aria-label={`Rename ${group.name}`}
                        title="Rename"
                        onClick={onRename}
                    >
                        <Pencil />
                    </Button>
                )}
                {!locked && (
                    <span
                        title={
                            count > 0
                                ? 'Remove its properties before deleting'
                                : 'Delete group'
                        }
                    >
                        <ConfirmButton
                            size="icon"
                            variant="outline"
                            className="size-8 text-destructive hover:text-destructive"
                            disabled={busy || count > 0}
                            aria-label={`Delete ${group.name}`}
                            title={`Delete ${group.name}?`}
                            description="The group is removed for good. No property is affected."
                            confirmLabel="Delete group"
                            onConfirm={() =>
                                router.delete(
                                    destroyGroup.url(group.id),
                                    options,
                                )
                            }
                        >
                            <Trash2 />
                        </ConfirmButton>
                    </span>
                )}
            </header>

            {count > 0 ? (
                <ul className="flex-1 divide-y">
                    {group.properties.map((property) => (
                        <li
                            key={property.code}
                            className="flex items-center gap-3 px-4 py-2.5"
                        >
                            <span
                                aria-hidden="true"
                                className={`size-2 shrink-0 rounded-full ${dots[property.status]}`}
                            />
                            <div className="min-w-0 flex-1">
                                <Link
                                    href={show(property.code)}
                                    className="block truncate text-sm font-medium text-primary hover:underline"
                                >
                                    {property.name}
                                </Link>
                                <span className="text-xs text-muted-foreground capitalize">
                                    <span className="font-mono">
                                        {property.code}
                                    </span>{' '}
                                    · {property.status.replaceAll('_', ' ')}
                                </span>
                            </div>
                            {!locked && (
                                <ConfirmButton
                                    size="icon"
                                    variant="ghost"
                                    className="size-8 text-muted-foreground hover:text-destructive"
                                    disabled={busy}
                                    aria-label={`Remove ${property.name}`}
                                    title={`Remove ${property.name} from ${group.name}?`}
                                    description="Refused if active staff currently hold cross-property group access."
                                    confirmLabel="Remove"
                                    onConfirm={() =>
                                        router.delete(
                                            destroy.url({
                                                propertyGroup: group.id,
                                                property: property.code,
                                            }),
                                            options,
                                        )
                                    }
                                >
                                    <X />
                                </ConfirmButton>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <div className="grid flex-1 justify-items-center gap-2 px-4 py-6 text-center">
                    <Building2 className="size-6 text-muted-foreground" />
                    <p className="text-sm text-muted-foreground">
                        No properties in this group yet.
                    </p>
                </div>
            )}

            {!locked && available.length > 0 && (
                <footer className="flex gap-2 border-t p-3">
                    <div className="grid min-w-0 flex-1 [&>button]:h-9">
                        <Combobox
                            label={`Add property to ${group.name}`}
                            placeholder="Search unassigned properties"
                            options={available.map((property) => ({
                                value: property.code,
                                label: `${property.name} (${property.code})`,
                            }))}
                            value={selected}
                            onValueChange={setSelected}
                        />
                    </div>
                    <Button
                        disabled={busy || !selected}
                        onClick={() =>
                            router.post(
                                store.url({
                                    propertyGroup: group.id,
                                    property: selected,
                                }),
                                {},
                                {
                                    ...options,
                                    onSuccess: () => setSelected(''),
                                },
                            )
                        }
                    >
                        <Plus />
                        Add
                    </Button>
                </footer>
            )}
        </section>
    );
}
