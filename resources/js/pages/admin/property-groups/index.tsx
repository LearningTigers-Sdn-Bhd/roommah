import { Head, usePage } from '@inertiajs/react';
import { Layers, Plus, RotateCcw, Search, SearchX } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { FilterSelect } from '@/components/app/filter-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { GroupNameDialog } from '@/features/admin/group-name-dialog';
import { PropertyGroupCard } from '@/features/admin/property-group-card';

type Group = App.Data.Property.PropertyGroupData;
type Props = {
    groups: Group[];
    availableProperties: App.Data.Property.PropertySummaryData[];
};

export default function PropertyGroupsIndex({
    groups,
    availableProperties,
}: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const [search, setSearch] = useState('');
    const [size, setSize] = useState('');
    // null is closed, 'new' creates, a group renames it.
    const [editing, setEditing] = useState<Group | 'new' | null>(null);
    const term = search.trim().toLowerCase();
    const shown = groups.filter(
        (group) =>
            (!size || (size === 'empty') === (group.properties.length === 0)) &&
            (!term ||
                [
                    group.name,
                    ...group.properties.flatMap((p) => [p.name, p.code]),
                ].some((text) => text.toLowerCase().includes(term))),
    );
    const clear = () => {
        setSearch('');
        setSize('');
    };

    const create = !locked && (
        <Button className="h-9 rounded-lg" onClick={() => setEditing('new')}>
            <Plus />
            Create group
        </Button>
    );

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Property groups" />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-[22px] font-semibold tracking-tight">
                        Property groups
                    </h1>
                    <p className="text-[13px] text-muted-foreground">
                        Properties in a group share reporting and can share
                        staff.
                    </p>
                </div>
                {create}
            </header>

            {groups.length > 0 && (
                <div
                    role="search"
                    className="grid gap-2 @xl:grid-cols-[minmax(0,1fr)_13rem]"
                >
                    <div className="relative min-w-0">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            aria-label="Search groups"
                            placeholder="Search by group, property or code"
                            className="h-9 rounded-lg pl-9 shadow-none"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </div>
                    <FilterSelect
                        label="Filter groups"
                        icon={Layers}
                        value={size}
                        onChange={setSize}
                    >
                        <option value="">All groups</option>
                        <option value="filled">With properties</option>
                        <option value="empty">Empty groups</option>
                    </FilterSelect>
                </div>
            )}

            {shown.length > 0 ? (
                <div className="grid items-stretch gap-3 @3xl:grid-cols-2 @7xl:grid-cols-3">
                    {shown.map((group) => (
                        <PropertyGroupCard
                            key={group.id}
                            group={group}
                            available={availableProperties}
                            locked={locked}
                            onRename={() => setEditing(group)}
                        />
                    ))}
                </div>
            ) : groups.length > 0 ? (
                <EmptyState
                    icon={term ? SearchX : Layers}
                    title={
                        term
                            ? 'No matching groups'
                            : size === 'empty'
                              ? 'No empty groups'
                              : 'No groups with properties'
                    }
                    description={
                        term
                            ? `Nothing matches “${search.trim()}”. check the spelling or reset the filters.`
                            : size === 'empty'
                              ? 'Every group has at least one property.'
                              : 'Add a property to a group and it shows here.'
                    }
                >
                    <Button variant="outline" onClick={clear}>
                        <RotateCcw />
                        Reset filters
                    </Button>
                </EmptyState>
            ) : (
                <EmptyState
                    icon={Layers}
                    title="No property groups yet"
                    description="Group properties to report on them together and share staff between them."
                >
                    {create}
                </EmptyState>
            )}

            <GroupNameDialog
                open={editing !== null}
                group={editing === 'new' ? undefined : (editing ?? undefined)}
                onClose={() => setEditing(null)}
            />
        </div>
    );
}
