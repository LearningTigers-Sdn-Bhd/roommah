import { Head, Link, router, usePage } from '@inertiajs/react';
import { getISODay, parseISO } from 'date-fns';
import { Fragment, useCallback, useMemo, useState } from 'react';
import { edit as bulkEdit } from '@/actions/App/Http/Controllers/Rates/RateBulkController';
import {
    index,
    updateMany,
} from '@/actions/App/Http/Controllers/Rates/RateCalendarController';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    RateCalendarRow,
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
        roomTypes: {
            id: number;
            name: string;
            plans: CalendarPlanRow[];
        }[];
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
    const { currentProperty, supportAccess, currencyDecimals } =
        usePage().props;
    const { can } = usePermissions();
    const [queued, setQueued] = useState<Record<string, QueuedCellChange>>({});
    const [editing, setEditing] = useState<ActiveEdit | null>(null);
    const [saving, setSaving] = useState(false);

    const weekendSet = useMemo(() => {
        const set = new Set<string>();
        for (const date of calendar.dates) {
            if (weekendDays.includes(getISODay(parseISO(date)))) {
                set.add(date);
            }
        }
        return set;
    }, [calendar.dates, weekendDays]);

    const roomNameById = useMemo(
        () => new Map(calendar.roomTypes.map((rt) => [rt.id, rt.name])),
        [calendar.roomTypes],
    );

    const handleSelectCell = useCallback(
        (roomTypeId: number, plan: CalendarPlanRow, cell: CalendarCell) => {
            setEditing({
                roomTypeId,
                roomTypeName: roomNameById.get(roomTypeId) ?? '',
                plan,
                cell,
            });
        },
        [roomNameById],
    );

    if (!currentProperty || currencyDecimals === null || !can('rates.view')) {
        return null;
    }

    const property = currentProperty.code;
    const editable =
        canManage &&
        can('rates.manage') &&
        !supportAccess &&
        currentProperty.status !== 'pending_approval';
    const queuedList = Object.values(queued);

    function saveChanges() {
        if (!editable || saving || queuedList.length === 0) return;
        setSaving(true);
        router.put(
            updateMany.url(property),
            {
                changes: queuedList.map((c) => ({
                    rate_plan_id: c.rate_plan_id,
                    room_type_id: c.room_type_id,
                    date: c.date,
                    ...(c.amount !== null ? { amount: c.amount } : {}),
                    restrictions: {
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
                onSuccess: () => setQueued({}),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Rate calendar" />
            <PageHeader
                title="Rate calendar"
                description="Review and adjust daily rates and restrictions across room types."
                actions={
                    editable && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={bulkEdit(property)}>Bulk edit</Link>
                        </Button>
                    )
                }
            />

            <div className="flex flex-wrap items-center gap-3">
                <DateRangePicker
                    label="Calendar range"
                    businessDate={today}
                    value={{ from: calendar.from, to: calendar.to }}
                    onValueChange={(range) => {
                        if (range?.from && range?.to) {
                            router.get(
                                index.url(property, {
                                    query: { from: range.from, to: range.to },
                                }),
                                {},
                                { preserveState: true, preserveScroll: true },
                            );
                        }
                    }}
                />
            </div>

            {calendar.roomTypes.length === 0 ? (
                <EmptyState
                    title="No active rate plans"
                    description="Create a rate plan and assign room types to populate the rate calendar."
                />
            ) : (
                <Card className="min-w-0 overflow-hidden p-0">
                    <div className="max-h-[70dvh] overflow-auto">
                        <table className="w-full border-collapse text-xs">
                            <thead className="sticky top-0 z-20 border-b bg-muted text-muted-foreground">
                                <tr>
                                    <th className="sticky left-0 z-30 border-r bg-muted px-3 py-2 text-left font-medium">
                                        Room type / Plan
                                    </th>
                                    {calendar.dates.map((date) => (
                                        <th
                                            key={date}
                                            className={`border-r px-2.5 py-2 text-right font-medium whitespace-nowrap tabular-nums last:border-r-0 ${weekendSet.has(date) ? 'bg-accent/50' : ''}`}
                                        >
                                            {date.slice(5)}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {calendar.roomTypes.map((rt) => (
                                    <Fragment key={rt.id}>
                                        <tr className="bg-muted/40">
                                            <th
                                                colSpan={
                                                    calendar.dates.length + 1
                                                }
                                                className="sticky left-0 z-10 bg-muted/80 px-3 py-1.5 text-left font-semibold"
                                            >
                                                {rt.name}
                                            </th>
                                        </tr>
                                        {rt.plans.map((plan) => (
                                            <RateCalendarRow
                                                key={`${rt.id}-${plan.id}`}
                                                roomTypeId={rt.id}
                                                plan={plan}
                                                weekendSet={weekendSet}
                                                currency={currency}
                                                decimals={currencyDecimals}
                                                canManage={editable}
                                                queuedMap={queued}
                                                onSelectCell={handleSelectCell}
                                            />
                                        ))}
                                    </Fragment>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}

            {editable && queuedList.length > 0 && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        saveChanges();
                    }}
                >
                    <SaveBar
                        processing={saving}
                        label={`Save ${queuedList.length} ${queuedList.length === 1 ? 'change' : 'changes'}`}
                        onCancel={() => setQueued({})}
                    />
                </form>
            )}

            {editing && (
                <RateCellDialog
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
                    onApply={(change) =>
                        setQueued((prev) => ({
                            ...prev,
                            [`${change.rate_plan_id}|${change.room_type_id}|${change.date}`]:
                                change,
                        }))
                    }
                    onClose={() => setEditing(null)}
                />
            )}
        </div>
    );
}
