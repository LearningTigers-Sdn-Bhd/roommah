import { Settings } from '@/features/front-desk/timeline-settings';
import {
    useTimelineView,
    type Props,
} from '@/features/front-desk/use-timeline-view';
import { StaySheet } from '@/features/front-desk/stay-sheet';
import { PageHeader } from '@/components/app/page-header';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { MoveStay, type Move } from '@/features/front-desk/move-stay';
import { useState, useEffect } from 'react';
import {
    Settings2,
    ListFilter,
    Maximize2,
    Minimize2,
    SlidersHorizontal,
    CircleHelp,
    ChartNoAxesCombined,
} from 'lucide-react';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { EmptyState } from '@/components/app/empty-state';
import {
    Popover,
    PopoverTrigger,
    PopoverContent,
} from '@/components/ui/popover';
import { EnumSelect } from '@/components/app/enum-select';
import { Button } from '@/components/ui/button';
import { timeline } from '@/routes/front-desk';
import { calendar } from '@/routes/rates';
import { Timeline } from '@/features/facilities/timeline';
import { TimelineGrid } from '@/features/front-desk/timeline-grid';
import type { StayViewStay } from '@/features/front-desk/front-desk-types';
import { useBoard, shift, DateSteps } from '@/features/front-desk/board';
export default function FrontDeskTimeline(props: Props) {
    const { currentProperty, propertyFeatures, supportAccess } =
        usePage().props;
    const { window: w, permissions: perm } = props;
    const { dates, from, to, business_date: today } = w;
    const property = currentProperty!.code;
    const board = useBoard(props, true);
    const [range, setRange] = useState<{
        from: string;
        to: string | null;
    } | null>(null);
    const view = useTimelineView(props);
    const { rates, setRates, cell, setCell, filtersOpen, setFiltersOpen } =
        view;
    const groups = board.groups(board.rows);
    const names = [
        ...groups.map(([name]) => name),
        ...(board.unassigned.length ? ['_unassigned'] : []),
    ];
    const showFacilities =
        view.facilities &&
        propertyFeatures?.facilities &&
        perm.can_view_reservations;
    const [move, setMove] = useState<Move | null>(null);
    const [editing, setEditing] = useState(false);
    const [stay, setStay] = useState<StayViewStay | null>(null);

    const [expanded, setExpanded] = useState(false);
    useEffect(() => {
        if (!expanded) return;
        function escape(e: KeyboardEvent) {
            if (
                e.key === 'Escape' &&
                !e.defaultPrevented &&
                !document.querySelector(
                    '[role="dialog"],[role="listbox"],[role="menu"]',
                )
            )
                setExpanded(false);
        }
        window.addEventListener('keydown', escape);
        return () => window.removeEventListener('keydown', escape);
    }, [expanded]);
    function visit(start: string, end = shift(start, dates.length - 1)) {
        setRange(null);
        router.get(
            timeline.url(property),
            { from: start, to: end },
            { preserveState: true },
        );
    }
    const canPlan =
        !supportAccess &&
        currentProperty!.status !== 'pending_approval' &&
        (perm.can_manage_reservations || perm.can_block_rooms);
    return (
        <div
            className={
                expanded
                    ? 'fixed inset-0 z-40 flex flex-col overflow-auto bg-background'
                    : 'mx-auto flex h-[calc(100dvh-3.5rem)] w-full max-w-7xl min-w-0 flex-col px-4 pt-6 sm:pt-8 md:h-[calc(100dvh-4.5rem)] print:h-auto'
            }
        >
            <Head title="Timeline view" />
            <div className={expanded ? 'px-3 pt-3' : ''}>
                <PageHeader
                    title="Timeline view"
                    description={
                        expanded
                            ? undefined
                            : canPlan
                              ? 'Select a stay for details or drag across free nights to plan a booking or block.'
                              : 'Select a stay to see its details.'
                    }
                />
            </div>
            <div
                className={
                    'flex flex-wrap items-center gap-1.5 py-3 ' +
                    (expanded ? 'px-3' : '')
                }
            >
                <DateSteps
                    inline
                    today="Today"
                    go={(n) =>
                        visit(n ? shift(from, n * dates.length) : w.today)
                    }
                >
                    <DateRangePicker
                        label="Timeline dates (up to 30 days)"
                        businessDate={today}
                        value={range ?? { from, to }}
                        onValueChange={(r) => {
                            if (r?.to) visit(r.from, r.to);
                            else setRange(r);
                        }}
                    />
                </DateSteps>
                <EnumSelect
                    aria-label="Date window"
                    className="w-auto"
                    value={String(dates.length)}
                    options={Array.from(new Set([7, 14, 30, dates.length]))
                        .sort((a, b) => a - b)
                        .map((n) => ({
                            value: String(n),
                            label: n + (n === 1 ? ' day' : ' days'),
                        }))}
                    onValueChange={(n) =>
                        visit(from, shift(from, Number(n) - 1))
                    }
                />
                <Button
                    variant={
                        filtersOpen || board.filtered ? 'secondary' : 'outline'
                    }
                    aria-controls="timeline-filters"
                    aria-expanded={filtersOpen}
                    onClick={() => setFiltersOpen(!filtersOpen)}
                >
                    <ListFilter />
                    {board.filtered ? 'Filters on' : 'Filters'}
                </Button>
                <div className="ml-auto flex flex-wrap items-center gap-1.5">
                    {board.grouping}
                    <div
                        role="group"
                        aria-label="Timeline controls"
                        className="inline-flex items-center rounded-md shadow-xs [&>button]:rounded-none [&>button]:shadow-none [&>button:first-child]:rounded-l-md [&>button:focus-visible]:z-10 [&>button:last-child]:rounded-r-md [&>button:not(:first-child)]:-ml-px"
                    >
                        {props.rates.length > 0 && (
                            <Button
                                variant={rates ? 'default' : 'outline'}
                                aria-pressed={rates}
                                onClick={() => setRates(!rates)}
                            >
                                <ChartNoAxesCombined />
                                Rates
                            </Button>
                        )}
                        <Popover>
                            <PopoverTrigger asChild>
                                <Button variant="outline">
                                    <SlidersHorizontal />
                                    View
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent
                                align="end"
                                className="grid w-64 gap-3"
                            >
                                <label className="grid gap-1 text-sm">
                                    Stay label
                                    <EnumSelect
                                        aria-label="Stay label"
                                        className="w-full"
                                        value={cell}
                                        onValueChange={setCell}
                                        options={[
                                            {
                                                value: 'name',
                                                label: 'Guest name',
                                            },
                                            {
                                                value: 'reference',
                                                label: 'Booking reference',
                                            },
                                            {
                                                value: 'guests',
                                                label: 'Guest count',
                                            },
                                        ]}
                                    />
                                </label>
                                {today !== w.today && (
                                    <Button
                                        variant="outline"
                                        onClick={() => visit(today)}
                                    >
                                        Go to business date
                                    </Button>
                                )}
                                {perm.can_edit_rates && (
                                    <Button variant="outline" asChild>
                                        <Link href={calendar(property)}>
                                            Rate calendar
                                        </Link>
                                    </Button>
                                )}
                            </PopoverContent>
                        </Popover>
                        <Button
                            size="icon"
                            variant="outline"
                            title="Timeline settings"
                            aria-label="Timeline settings"
                            onClick={() => setEditing(true)}
                        >
                            <Settings2 />
                        </Button>
                        <Popover>
                            <PopoverTrigger asChild>
                                <Button
                                    size="icon"
                                    variant="outline"
                                    title="Timeline guide"
                                    aria-label="Timeline guide"
                                >
                                    <CircleHelp />
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent
                                align="end"
                                className="grid gap-3 text-sm"
                            >
                                <strong>Reading the timeline</strong>
                                <p>
                                    Stays run from the middle of arrival day to
                                    the middle of departure day. Select a stay
                                    to see its details. Hover for a quick
                                    preview.
                                </p>
                                {canPlan && (
                                    <p>
                                        Pick a free night or drag across
                                        consecutive nights to plan a stay or
                                        block.
                                    </p>
                                )}
                                {canPlan && perm.can_manage_reservations && (
                                    <p className="hidden md:block">
                                        Drag a grip to change arrival or
                                        departure. Drag the middle to move a
                                        confirmed stay. Review changes before
                                        confirming.
                                    </p>
                                )}
                                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                    {[
                                        [
                                            'Confirmed',
                                            'border border-primary/60 bg-primary/20',
                                        ],
                                        ['Checked in', 'bg-primary'],
                                        ['Checked out', 'bg-muted border'],
                                        [
                                            'Blocked',
                                            'border border-muted-foreground bg-muted',
                                        ],
                                        ...(props.dayUses.length
                                            ? [
                                                  [
                                                      'Day use',
                                                      'border border-dashed border-primary bg-accent',
                                                  ],
                                              ]
                                            : []),
                                        ...(props.permissions.can_view_folio
                                            ? [['Balance due', 'bg-amber-500']]
                                            : []),
                                    ].map(([name, color]) => (
                                        <span
                                            key={name}
                                            className="inline-flex items-center gap-1.5"
                                        >
                                            <span
                                                className={
                                                    'size-2 rounded-full ' +
                                                    color
                                                }
                                            />
                                            {name}
                                        </span>
                                    ))}
                                    <span className="ml-auto">
                                        {board.rows.length} rooms / beds
                                    </span>
                                </div>
                            </PopoverContent>
                        </Popover>
                        <Button
                            size="icon"
                            variant="outline"
                            title={
                                expanded ? 'Exit full screen' : 'Full screen'
                            }
                            aria-label={
                                expanded ? 'Exit full screen' : 'Full screen'
                            }
                            onClick={() => setExpanded(!expanded)}
                        >
                            {expanded ? <Minimize2 /> : <Maximize2 />}
                        </Button>
                    </div>
                </div>
            </div>
            <div
                id="timeline-filters"
                className={
                    filtersOpen ? 'flex flex-wrap gap-2 px-3 pb-3' : 'hidden'
                }
            >
                {board.filters}
            </div>

            {!board.rows.length &&
            !board.unassigned.length &&
            !(props.rooms.length === 0 && showFacilities) ? (
                <EmptyState
                    title={
                        props.rooms.length
                            ? 'No matching rooms'
                            : 'No rooms yet'
                    }
                    description={
                        props.rooms.length
                            ? 'Open filters to reset your search or change the housekeeping status.'
                            : 'Add rooms under Products to see stays here.'
                    }
                />
            ) : (
                <TimelineGrid
                    expanded={expanded}
                    data={props}
                    board={board}
                    view={view}
                    groups={groups}
                    names={names}
                    canPlan={canPlan}
                    cell={cell}
                    open={setStay}
                    move={setMove}
                    extend={(days) => visit(from, shift(to, days))}
                >
                    {showFacilities && (
                        <Timeline
                            key={from + to}
                            from={from}
                            to={to}
                            dates={dates}
                        />
                    )}
                </TimelineGrid>
            )}
            {board.modal}
            {move && (
                <MoveStay
                    property={property}
                    move={move}
                    rooms={props.rooms}
                    today={today}
                    close={() => setMove(null)}
                />
            )}

            {editing && (
                <Settings
                    view={view}
                    groups={names}
                    data={props}
                    close={() => setEditing(false)}
                />
            )}

            <StaySheet
                stay={stay}
                setStay={setStay}
                props={props}
                property={property}
                canPlan={canPlan}
                setMove={setMove}
            />
        </div>
    );
}
