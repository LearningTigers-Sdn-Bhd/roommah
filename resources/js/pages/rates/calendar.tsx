import {
    RateCalendarGrid,
    type RateRoom,
} from '@/features/rates/rate-calendar-grid';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import {
    CalendarTools,
    EndingNotice,
    type Ending,
    type Inclusion,
} from '@/features/rates/calendar-tools';
import { type Inventory } from '@/features/rates/calendar-inventory';
import { Head, router, usePage } from '@inertiajs/react';

import { useEffect, useRef, useCallback, useMemo, useState } from 'react';
import { BulkRateForm } from '@/features/rates/bulk-rate-form';
import {
    index,
    updateMany,
} from '@/actions/App/Http/Controllers/Rates/RateCalendarController';
import { RateCalendarNavigation } from '@/features/rates/rate-calendar-navigation';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import { FilterSelect } from '@/components/app/filter-select';
import { BedDouble, Tags, PencilLine } from 'lucide-react';
import { cn } from '@/lib/utils';
import {
    type CalendarCell,
    type CalendarPlanRow,
    type QueuedCellChange,
} from '@/features/rates/rate-calendar-row';
import { RateCellDialog } from '@/features/rates/rate-cell-dialog';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    calendar: {
        from: string;
        to: string;
        dates: string[];
        inventory: Inventory;
        ending: Ending[];
        inclusions: Record<number, Inclusion[]>;
        roomTypes: RateRoom[];
    };
    currency: string;
    today: string;
    weekendDays: number[];
    canManage: boolean;
};

type ActiveEdit = {
    roomTypeId: number;
    roomTypeName: string;
    plan: CalendarPlanRow;
    cell: CalendarCell;
};

export default function RateCalendar({
    calendar,
    currency,
    today,
    weekendDays,
    canManage,
}: Props) {
    const { currentProperty, currencyDecimals } = usePage().props;
    const { can } = usePermissions();
    const [queued, setQueued] = useState<Record<string, QueuedCellChange>>({});
    const [expanded, setExpanded] = useState(false);
    const [discard, setDiscard] = useState(false);
    const todayHeader = useRef<HTMLTableCellElement>(null);
    const guard = useUnsavedChanges(
        Object.keys(queued).length > 0,
        currentProperty ? index.url(currentProperty.code) : undefined,
    );
    useEffect(() => {
        if (!expanded) return;
        function escape(event: KeyboardEvent) {
            if (
                event.key === 'Escape' &&
                !event.defaultPrevented &&
                !document.querySelector(
                    '[role="dialog"],[role="alertdialog"],[role="listbox"]',
                )
            )
                setExpanded(false);
        }
        window.addEventListener('keydown', escape);
        return () => window.removeEventListener('keydown', escape);
    }, [expanded]);
    const [editing, setEditing] = useState<ActiveEdit | null>(null);
    const [saving, setSaving] = useState(false);

    const query = new URLSearchParams(usePage().url.split('?')[1]);
    const [bulkOpen, setBulkOpen] = useState(query.get('bulk') === '1');
    const [room, setRoom] = useState('');
    const [rate, setRate] = useState('');

    const [error, setError] = useState('');
    const plans = new Map(
        calendar.roomTypes.flatMap((rt) =>
            rt.plans.map((plan) => [String(plan.id), plan.name] as const),
        ),
    );
    const rooms = calendar.roomTypes
        .filter((rt) => !room || String(rt.id) === room)
        .map((rt) => ({
            ...rt,
            plans: rt.plans.filter((plan) => !rate || String(plan.id) === rate),
        }))
        .filter((rt) => rt.plans.length);
    const roomNameById = useMemo(
        () => new Map(calendar.roomTypes.map((rt) => [rt.id, rt.name])),
        [calendar.roomTypes],
    );

    const handleSelectCell = useCallback(
        (roomTypeId: number, plan: CalendarPlanRow, cell: CalendarCell) => {
            if (
                Object.keys(queued).length >= 200 &&
                !queued[`${plan.id}|${roomTypeId}|${cell.date}`]
            ) {
                setError(
                    'Save or discard your 200 pending changes before editing another date.',
                );
                return;
            }
            setEditing({
                roomTypeId,
                roomTypeName: roomNameById.get(roomTypeId) ?? '',
                plan,
                cell,
            });
        },
        [roomNameById, queued],
    );

    if (!currentProperty || currencyDecimals === null || !can('rates.view')) {
        return null;
    }

    const property = currentProperty.code;
    const editable =
        canManage &&
        can('rates.manage') &&
        currentProperty.status !== 'pending_approval';
    const queuedList = Object.values(queued);

    function visit(from: string, to: string) {
        setError('');
        router.get(
            index.url(property, { query: { from, to } }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                onError: (errors) => setError(Object.values(errors)[0]),
            },
        );
    }
    function saveChanges() {
        if (!editable || saving || queuedList.length === 0) return;
        setError('');
        setSaving(true);
        router.put(
            updateMany.url(property),
            {
                changes: queuedList.map((c) => ({
                    rate_plan_id: c.rate_plan_id,
                    room_type_id: c.room_type_id,
                    date: c.date,
                    ...(c.amount !== null
                        ? { amount: c.amount, occupancy: c.occupancy }
                        : {}),
                    restrictions: c.dayUse
                        ? { stop_sell: c.stop_sell }
                        : {
                              min_stay: c.min_stay,
                              max_stay: c.max_stay,
                              closed_to_arrival: c.closed_to_arrival,
                              closed_to_departure: c.closed_to_departure,
                              stop_sell: c.stop_sell,
                          },
                })),
            },
            {
                preserveScroll: true,
                onError: (errors) =>
                    setError(
                        Object.entries(errors)
                            .map(([field, message]) => {
                                const change =
                                    queuedList[Number(field.split('.')[1])];
                                return change
                                    ? `${roomNameById.get(change.room_type_id)} · ${plans.get(String(change.rate_plan_id))} · ${change.date} — ${message}`
                                    : message;
                            })
                            .join(' '),
                    ),
                onSuccess: () => {
                    router.flushByCacheTags(['rates']);
                    setQueued({});
                },
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <div
            className={cn(
                'flex min-w-0 flex-col gap-3',
                expanded
                    ? 'fixed inset-0 z-40 overflow-auto bg-background pt-3 [&>header]:px-3'
                    : 'mx-auto h-[calc(100dvh-3.5rem)] w-full max-w-7xl px-4 pt-6 sm:pt-8 md:h-[calc(100dvh-4.5rem)] print:h-auto',
            )}
        >
            <Head title="Rate calendar" />
            <PageHeader
                title="Rate calendar"
                description={
                    expanded
                        ? undefined
                        : editable
                          ? 'Select a rate to change its price or stay restrictions. Save when you’re done.'
                          : 'View daily rates and stay restrictions by room type.'
                }
                actions={
                    <div className="flex items-center gap-2">
                        <CalendarTools
                            expanded={expanded}
                            toggle={() => setExpanded(!expanded)}
                        />
                        {editable && (
                            <Button
                                disabled={saving}
                                onClick={() =>
                                    queuedList.length
                                        ? setError(
                                              'Save or discard your calendar changes before opening bulk edit.',
                                          )
                                        : setBulkOpen(true)
                                }
                            >
                                <PencilLine />
                                Bulk edit
                            </Button>
                        )}
                    </div>
                }
            />
            {editable && bulkOpen && (
                <BulkRateForm
                    property={property}
                    currency={currency}
                    decimals={currencyDecimals}
                    today={today}
                    from={query.get('bulk_from') || calendar.from}
                    to={query.get('bulk_to') || calendar.to}
                    weekend={weekendDays}
                    initialPlan={Number(rate || query.get('plan'))}
                    initialRoom={Number(room)}
                    onClose={(saved) => {
                        setBulkOpen(false);
                        if (!saved && query.has('bulk'))
                            router.replace({
                                url: index.url(property, {
                                    query: {
                                        from: calendar.from,
                                        to: calendar.to,
                                    },
                                }),
                                preserveState: true,
                                preserveScroll: true,
                            });
                    }}
                />
            )}
            <EndingNotice
                property={property}
                items={calendar.ending}
                editable={editable && !queuedList.length}
            />

            <div
                className={cn(
                    '@container flex flex-wrap items-center gap-2',
                    expanded && 'px-3',
                )}
            >
                <RateCalendarNavigation
                    key={calendar.from}
                    calendar={calendar}
                    today={today}
                    onRange={visit}
                    onPrefetch={(from, to) =>
                        router.prefetch(
                            index.url(property, { query: { from, to } }),
                            { preserveState: true, preserveScroll: true },
                            { cacheFor: '15s', cacheTags: ['rates'] },
                        )
                    }
                    onToday={() =>
                        todayHeader.current?.scrollIntoView({
                            block: 'nearest',
                            inline: 'center',
                        })
                    }
                />
                <div className="grid w-full grid-cols-2 gap-2 @4xl:ml-auto @4xl:w-80">
                    <FilterSelect
                        label="Room type"
                        icon={BedDouble}
                        value={room}
                        onChange={setRoom}
                    >
                        <option value="">All room types</option>
                        {calendar.roomTypes.map((rt) => (
                            <option key={rt.id} value={rt.id}>
                                {rt.name}
                            </option>
                        ))}
                    </FilterSelect>
                    <FilterSelect
                        label="Rate plan"
                        icon={Tags}
                        value={rate}
                        onChange={setRate}
                    >
                        <option value="">All rate plans</option>
                        {Array.from(plans, ([id, name]) => (
                            <option key={id} value={id}>
                                {name}
                            </option>
                        ))}
                    </FilterSelect>
                </div>
            </div>
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            {calendar.roomTypes.length === 0 ? (
                <EmptyState
                    title="No active rate plans"
                    description="Assign room types to an active rate plan to see daily prices."
                />
            ) : !rooms.length ? (
                <div className="grid justify-items-center gap-2">
                    <EmptyState
                        title="No matching rates"
                        description="Try another room type or rate plan."
                    />
                    <Button
                        variant="outline"
                        onClick={() => {
                            setRoom('');
                            setRate('');
                        }}
                    >
                        Reset filters
                    </Button>
                </div>
            ) : (
                <RateCalendarGrid
                    calendar={calendar}
                    rooms={rooms}
                    room={room}
                    today={today}
                    weekendDays={weekendDays}
                    expanded={expanded}
                    currency={currency}
                    decimals={currencyDecimals}
                    queued={queued}
                    todayHeader={todayHeader}
                    onSelectCell={
                        editable && !saving ? handleSelectCell : undefined
                    }
                />
            )}

            {editable && queuedList.length > 0 && (
                <form
                    className="sticky bottom-0 z-30"
                    onSubmit={(e) => {
                        e.preventDefault();
                        saveChanges();
                    }}
                >
                    <SaveBar
                        processing={saving}
                        label={`Save ${queuedList.length} ${queuedList.length === 1 ? 'change' : 'changes'}`}
                        onCancel={() => setDiscard(true)}
                    />
                </form>
            )}

            <UnsavedChangesDialog
                open={discard || guard.dialogOpen}
                onOpenChange={(open) => {
                    setDiscard(open);
                    guard.setDialogOpen(open);
                }}
                onDiscard={() => {
                    setQueued({});
                    setError('');
                    setDiscard(false);
                    guard.confirmDiscard();
                }}
            />
            {editing && (
                <RateCellDialog
                    maxAdults={
                        calendar.roomTypes.find(
                            (rt) => rt.id === editing.roomTypeId,
                        )?.maxAdults ?? 1
                    }
                    roomTypeId={editing.roomTypeId}
                    roomTypeName={editing.roomTypeName}
                    plan={editing.plan}
                    cell={editing.cell}
                    existing={
                        queued[
                            `${editing.plan.id}|${editing.roomTypeId}|${editing.cell.date}`
                        ]
                    }
                    currency={currency}
                    decimals={currencyDecimals}
                    onApply={(change) => {
                        const key = `${editing.plan.id}|${editing.roomTypeId}|${editing.cell.date}`;
                        setQueued((prev) => {
                            const next = { ...prev };
                            if (change) next[key] = change;
                            else delete next[key];
                            return next;
                        });
                        setError('');
                    }}
                    onClose={() => setEditing(null)}
                />
            )}
        </div>
    );
}
