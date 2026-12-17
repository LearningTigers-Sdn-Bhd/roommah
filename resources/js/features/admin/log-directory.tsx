import { router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Building2, List, SearchX, Tag } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import { DatePicker } from '@/components/app/date-picker';
import { EmptyState } from '@/components/app/empty-state';
import { FilterSelect } from '@/components/app/filter-select';
import InputError from '@/components/app/input-error';
import { OfficeTabs } from '@/components/app/office-tabs';
import {
    RowsSummary,
    sizeQuery,
    type RowsPagination,
} from '@/components/app/rows-summary';
import { Button } from '@/components/ui/button';
import { DirectoryToolbar } from '@/features/admin/directory-toolbar';
import { malaysiaToday } from '@/lib/format-date';
import type { RouteDefinition, RouteQueryOptions } from '@/wayfinder';

type Filters = {
    search: string | null;
    from: string | null;
    to: string | null;
    type?: string | null;
    property?: number | null;
    status?: string | null;
    result?: string | null;
    sort?: string | null;
};

export type LogProps<T> = {
    events: RowsPagination & { data: T[] };
    counts: Record<string, number>;
    filters: Filters;
    properties?: { value: number; label: string }[];
};

type Props<T> = LogProps<T> & {
    route: (options?: RouteQueryOptions) => RouteDefinition<'get'>;
    columns: ColumnDef<T>[];
    label: string;
    statusKey: 'result' | 'status';
    types?: { value: string; label: string }[];
    tabs: { value: string; label: string; icon: LucideIcon }[];
    searchLabel: string;
    noun: [string, string];
    emptyTitle: string;
    emptyDescription: string;
    icon: LucideIcon;
};

const directoryProps = ['filters', 'events', 'counts', 'errors'];

export function LogDirectory<T extends { id: number }>({
    route,
    columns,
    label,
    events,
    filters,
    properties,
    statusKey,
    counts,
    types,
    tabs,
    searchLabel,
    noun,
    emptyTitle,
    emptyDescription,
    icon,
}: Props<T>) {
    const { errors } = usePage().props;
    const [draft, setDraft] = useState(filters);
    const [busy, setBusy] = useState(false);
    const timer = useRef<number | undefined>(undefined);
    useEffect(() => () => window.clearTimeout(timer.current), []);
    const { sort, ...narrowing } = draft;
    const filtered = Object.values(narrowing).some(Boolean);
    const total = Object.values(counts).reduce((sum, count) => sum + count, 0);
    const size = sizeQuery(events.per_page);
    const today = malaysiaToday();

    function apply(next: Filters, delay = false, rows = size) {
        window.clearTimeout(timer.current);
        setDraft(next);
        const visit = () =>
            router.visit(route({ query: { ...rows, ...next } }), {
                only: directoryProps,
                preserveState: true,
                preserveScroll: true,
                replace: delay,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            });
        if (delay) timer.current = window.setTimeout(visit, 300);
        else visit();
    }

    function reset() {
        apply({ search: null, from: null, to: null });
    }

    return (
        <>
            <OfficeTabs
                label={`Filter by ${statusKey}`}
                variant="segmented"
                itemClassName="@2xl:px-2 @2xl:gap-1.5 @2xl:text-[13px] @5xl:px-3 @5xl:gap-2 @5xl:text-sm"
                items={[{ label: 'All', value: '', icon: List }, ...tabs].map(
                    ({ label, value, icon }) => {
                        const next = { ...draft, [statusKey]: value || null };
                        return {
                            label,
                            icon,
                            count: value ? counts[value] : total,
                            active: (filters[statusKey] ?? '') === value,
                            preserveScroll: true,
                            preserveState: true,
                            only: directoryProps,
                            href: route({ query: { ...size, ...next } }),
                            onBefore: () => window.clearTimeout(timer.current),
                            onStart: () => setDraft(next),
                        };
                    },
                )}
            />
            <DirectoryToolbar
                label={`Search ${label.toLowerCase()}`}
                placeholder={searchLabel}
                maxLength={255}
                busy={busy}
                search={draft.search ?? ''}
                filtered={filtered}
                total={events.total}
                onSearch={(value) =>
                    apply({ ...draft, search: value || null }, true)
                }
                onSubmit={() => apply(draft)}
                onReset={reset}
                className={
                    types
                        ? '@2xl:grid-cols-2 @4xl:grid-cols-[minmax(0,1fr)_18%_17%_8rem_8rem] @5xl:grid-cols-[minmax(0,1fr)_18%_17%_9rem_9rem] @2xl:[&>div:first-child]:col-span-2 @4xl:[&>div:first-child]:col-span-1'
                        : properties
                          ? '@2xl:grid-cols-[minmax(0,1fr)_22%_8rem_8rem] @4xl:grid-cols-[minmax(0,1fr)_20%_9rem_9rem]'
                          : undefined
                }
            >
                {types && (
                    <div className="min-w-0">
                        <FilterSelect
                            label="Filter by type"
                            icon={Tag}
                            value={draft.type ?? ''}
                            onChange={(value) =>
                                apply({ ...draft, type: value || null })
                            }
                        >
                            <option value="">All types</option>
                            {types.map(({ value, label }) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </FilterSelect>
                    </div>
                )}
                {properties && (
                    <div
                        className={
                            types
                                ? 'min-w-0'
                                : 'col-span-full min-w-0 @2xl:col-span-1'
                        }
                    >
                        <FilterSelect
                            label="Filter by property"
                            icon={Building2}
                            value={String(draft.property ?? '')}
                            onChange={(value) =>
                                apply({
                                    ...draft,
                                    property: value ? Number(value) : null,
                                })
                            }
                        >
                            <option value="">All properties</option>
                            {properties.map(({ value, label }) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </FilterSelect>
                    </div>
                )}
                {(['from', 'to'] as const).map((field) => (
                    <DatePicker
                        key={field}
                        label={field === 'from' ? 'From date' : 'To date'}
                        value={draft[field]}
                        minimum="2000-01-01"
                        businessDate={today}
                        className="h-9 justify-start rounded-lg px-3 font-normal shadow-none [&_svg]:text-muted-foreground"
                        onValueChange={(value) =>
                            apply({ ...draft, [field]: value })
                        }
                    />
                ))}
            </DirectoryToolbar>
            {['search', 'type', 'property', 'from', 'to', statusKey].map(
                (key) => (
                    <InputError key={key} role="alert" message={errors[key]} />
                ),
            )}
            <div className="min-w-0 [&_tbody_tr]:relative @max-3xl:[&_tbody_tr]:grid @max-3xl:[&_tbody_tr]:grid-cols-1 @max-3xl:[&_tbody_tr]:gap-1.5 @max-3xl:[&_tbody_tr]:p-4 @max-3xl:[&_td]:p-0 @max-3xl:[&_thead]:sr-only">
                <DataTable
                    label={label}
                    columns={columns}
                    data={events.data}
                    getRowId={(row) => String(row.id)}
                    empty={
                        <EmptyState
                            icon={filtered ? SearchX : icon}
                            title={
                                filtered ? `No matching ${noun[1]}` : emptyTitle
                            }
                            description={
                                filtered
                                    ? 'Try a different search or reset your filters.'
                                    : emptyDescription
                            }
                        >
                            {filtered && (
                                <Button variant="outline" onClick={reset}>
                                    Reset filters
                                </Button>
                            )}
                        </EmptyState>
                    }
                    server={{
                        route: ({ mergeQuery }) => {
                            window.clearTimeout(timer.current);
                            return route({
                                query: {
                                    ...size,
                                    ...draft,
                                    ...mergeQuery,
                                    ...(draft.search !== filters.search
                                        ? { page: 1 }
                                        : {}),
                                },
                            });
                        },
                        only: directoryProps,
                        sort: sort ?? undefined,
                        pagination: events,
                        paginationSummary: events.total > 0 && (
                            <RowsSummary
                                pagination={events}
                                noun={noun}
                                onSizeChange={(perPage) =>
                                    apply(draft, false, sizeQuery(perPage))
                                }
                            />
                        ),
                    }}
                />
            </div>
        </>
    );
}
