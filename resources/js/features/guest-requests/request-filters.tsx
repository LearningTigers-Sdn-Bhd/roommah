import type { ReactNode } from 'react';
import { Link, router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Field, FieldLabel, FieldTitle } from '@/components/ui/field';
import { index } from '@/routes/guest-requests';

type Status = App.Enums.GuestRequests.GuestRequestStatus;
type RequestType = App.Enums.GuestRequests.GuestRequestType;
export const statusLabels = {
    open: 'Open',
    in_progress: 'In progress',
    resolved: 'Resolved',
    cancelled: 'Cancelled',
} satisfies Record<Status, string>;
const statuses = [
    'all',
    'active',
    'open',
    'in_progress',
    'resolved',
    'cancelled',
] as const;
export type RequestFilterProps = {
    counts: Record<Status | 'active', number>;
    filters: {
        status?: Status | 'active' | null;
        type?: RequestType | null;
        assigned_to?: string | null;
        room_id?: string | null;
    };
    types: EnumOption<RequestType>[];
    roomFilters: EnumOption[];
    assigneeFilters: EnumOption[];
};

export function RequestFilters({
    property,
    counts,
    filters,
    types,
    roomFilters,
    assigneeFilters,
    showStatuses = true,
    leading,
}: RequestFilterProps & {
    property: string;
    showStatuses?: boolean;
    /** Sits at the left of the filter row, such as the view tabs. */
    leading?: ReactNode;
}) {
    function change(key: keyof RequestFilterProps['filters'], value: string) {
        router.visit(
            index(property, {
                mergeQuery: { [key]: value === 'all' ? null : value },
            }),
            {
                preserveScroll: true,
                preserveState: true,
            },
        );
    }
    return (
        <div className="grid min-w-0 gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                {leading}
                <div className="grid w-full gap-2 sm:ml-auto sm:flex sm:w-auto sm:flex-wrap sm:items-center sm:justify-end">
                    <Field className="min-w-0 sm:w-36">
                        <FieldLabel
                            htmlFor="request-type-filter"
                            className="sr-only"
                        >
                            Type
                        </FieldLabel>
                        <EnumSelect
                            id="request-type-filter"
                            options={[
                                { value: 'all', label: 'All types' },
                                ...types,
                            ]}
                            value={filters.type ?? 'all'}
                            onValueChange={(value) => change('type', value)}
                        />
                    </Field>
                    {(
                        [
                            ['room_id', 'Room', 'All rooms', roomFilters],
                            [
                                'assigned_to',
                                'Assignee',
                                'All assignees',
                                assigneeFilters,
                            ],
                        ] as const
                    ).map(([key, label, all, options]) => (
                        <Field key={key} className="min-w-0 sm:w-36">
                            <FieldTitle className="sr-only">{label}</FieldTitle>
                            <Combobox
                                label={'Filter by ' + label.toLowerCase()}
                                options={[
                                    { value: 'all', label: all },
                                    ...options,
                                ]}
                                value={filters[key] ?? 'all'}
                                onValueChange={(value) => change(key, value)}
                                placeholder={'Find ' + label.toLowerCase()}
                            />
                        </Field>
                    ))}
                    {Object.values(filters).some(Boolean) && (
                        <Button
                            variant="ghost"
                            asChild
                            className="justify-self-start"
                        >
                            <Link
                                href={index(
                                    property,
                                    showStatuses
                                        ? { query: { view: 'history' } }
                                        : {},
                                )}
                                preserveScroll
                            >
                                <X aria-hidden /> Clear filters
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
            <nav
                aria-label="Property request totals by status"
                className={showStatuses ? 'flex flex-wrap gap-2' : 'hidden'}
            >
                {statuses.map((status) => {
                    const selected = status === (filters.status ?? 'all');
                    return (
                        <Button
                            key={status}
                            asChild
                            variant={selected ? 'default' : 'outline'}
                            className="max-sm:min-h-11"
                        >
                            <Link
                                href={index(property, {
                                    query: {
                                        view: 'history',
                                        ...filters,
                                        status:
                                            status === 'all' ? null : status,
                                    },
                                })}
                                preserveScroll
                                aria-current={selected ? 'page' : undefined}
                            >
                                {status === 'all'
                                    ? 'All'
                                    : status === 'active'
                                      ? 'Active'
                                      : statusLabels[status]}
                                {status !== 'all' && (
                                    <span className="tabular-nums">
                                        {counts[status]}
                                    </span>
                                )}
                            </Link>
                        </Button>
                    );
                })}
            </nav>
        </div>
    );
}
