import { Link } from '@inertiajs/react';
import { usePermissions } from '@/hooks/use-permissions';
import { index as boats } from '@/routes/boats';

import { summary } from './house-status-filters';
import {
    TriangleAlert,
    ArrowDownLeft,
    ArrowUpRight,
    ArrowRightLeft,
    Moon,
    KeyRound,
    Users,
} from 'lucide-react';
import { Checkbox } from '@/components/ui/checkbox';
import { StatusBadge } from '@/components/app/status-badge';
import {
    CleaningCell,
    type Cleaning,
    type CleaningRoom,
} from '@/features/housekeeping/cleaning-cell';
import { cn } from '@/lib/utils';

export type Tile = {
    key: string;
    group: string;
    groupKey: string;
    kind: 'out' | 'in' | 'move_out' | 'move_in' | 'occ' | 'management';
    room: string;
    label: string;
    type: string;
    pax: number;
    flags: string[];
    warnings: ('dnd' | 'priority' | 'maintenance')[];
    remark: string;
    roomId: number | null;
    assigneeId: number | null;
    warning: boolean;
    checkedOut: boolean;
    cleaning: Cleaning | null;
};

export const kinds = {
    out: {
        label: 'Departure',
        icon: ArrowUpRight,
        tone: 'text-orange-700 dark:text-orange-300',
    },
    in: {
        label: 'Arrival',
        icon: ArrowDownLeft,
        tone: 'text-teal-700 dark:text-teal-300',
    },
    move_in: {
        label: 'Moving in',
        icon: ArrowRightLeft,
        tone: 'text-blue-700 dark:text-blue-300',
    },
    move_out: {
        label: 'Moving out',
        icon: ArrowRightLeft,
        tone: 'text-blue-700 dark:text-blue-300',
    },
    occ: {
        label: 'Stay-over',
        icon: Moon,
        tone: 'text-indigo-700 dark:text-indigo-300',
    },
    management: {
        label: 'Owner use',
        icon: KeyRound,
        tone: 'text-muted-foreground',
    },
} as const;

function CleaningSummary({
    tile,
    assigned,
}: {
    tile: Tile;
    assigned?: string;
}) {
    return (
        <div className="min-w-0 flex-1 text-xs tabular-nums">
            {tile.cleaning ? (
                <>
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <StatusBadge
                            tone={tile.cleaning.outTime ? 'success' : 'blue'}
                        >
                            {tile.cleaning.outTime ? 'Cleaned' : 'In progress'}
                        </StatusBadge>
                        <span>
                            {tile.cleaning.inTime}
                            {tile.cleaning.outTime &&
                                ' – ' + tile.cleaning.outTime}
                            {tile.cleaning.outDate &&
                                tile.cleaning.outDate !== tile.cleaning.date &&
                                ' (' + tile.cleaning.outDate + ')'}
                        </span>
                    </div>
                    <p className="mt-1">{tile.cleaning.housekeeper}</p>
                </>
            ) : (
                <>
                    <StatusBadge>Not started</StatusBadge>
                    {assigned && <p className="mt-1">Assigned to {assigned}</p>}
                </>
            )}
        </div>
    );
}

function StatusTile({
    tile,
    access,
    selected,
    onSelect,
}: {
    tile: Tile;
    selected: boolean;
    onSelect?: () => void;
    access: Omit<
        CleaningRoom,
        'roomId' | 'roomNumber' | 'cleaning' | 'assigneeId'
    >;
}) {
    const kind = kinds[tile.kind];
    const warnings = tile.warnings ?? [];
    const assigned = access.staff.find(
        (person) => person.value === String(tile.assigneeId),
    )?.label;
    return (
        <article
            aria-label={kind.label + ' · Room ' + tile.room}
            className={cn(
                'grid min-w-0 items-center gap-x-4 gap-y-2 px-4 py-3 text-sm wrap-anywhere transition-colors @3xl:grid-cols-[minmax(0,1fr)_minmax(19rem,40%)]',
                selected ? 'bg-primary/5' : 'hover:bg-muted/25',
            )}
        >
            <div className="flex min-w-0 items-center gap-3">
                {onSelect && (
                    <Checkbox
                        checked={selected}
                        onCheckedChange={onSelect}
                        aria-label={'Select ' + kind.label + ' ' + tile.room}
                    />
                )}
                <div className="grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 @xl:grid-cols-[minmax(9rem,1fr)_4rem_minmax(0,1.4fr)]">
                    <div>
                        <h3 className="text-lg leading-tight font-semibold tracking-tight tabular-nums">
                            {tile.room}
                        </h3>
                        <p className="text-xs text-muted-foreground">
                            {tile.label &&
                                tile.label !== tile.type &&
                                tile.label + ' · '}
                            {tile.type}
                        </p>
                    </div>
                    <span className="flex items-center gap-1.5 tabular-nums">
                        {tile.pax > 0 && (
                            <>
                                <Users
                                    className="size-3.5 text-muted-foreground"
                                    aria-hidden
                                />
                                <span className="sr-only">Guests</span>
                                {tile.pax}
                            </>
                        )}
                    </span>
                    {(warnings.length > 0 ||
                        tile.checkedOut ||
                        tile.kind.startsWith('move') ||
                        tile.flags.length > 0 ||
                        tile.remark ||
                        !tile.roomId) && (
                        <div className="col-span-full flex flex-wrap items-center gap-1.5 @xl:col-span-1">
                            {warnings.includes('dnd') && (
                                <StatusBadge tone="danger">
                                    Do not disturb
                                </StatusBadge>
                            )}
                            {warnings.includes('priority') && (
                                <StatusBadge tone="warning">
                                    Priority
                                </StatusBadge>
                            )}
                            {warnings.includes('maintenance') && (
                                <StatusBadge tone="warning">
                                    Needs maintenance
                                </StatusBadge>
                            )}
                            {tile.checkedOut && (
                                <StatusBadge tone="success">
                                    Checked out
                                </StatusBadge>
                            )}
                            {tile.kind.startsWith('move') && (
                                <StatusBadge tone="blue">
                                    {kind.label}
                                </StatusBadge>
                            )}
                            {!tile.roomId && (
                                <StatusBadge tone="warning">
                                    Room unassigned
                                </StatusBadge>
                            )}
                            {tile.flags.map((flag, index) => (
                                <StatusBadge key={flag + index} tone="warning">
                                    {flag === 'TL' ? 'Tour leader' : flag}
                                </StatusBadge>
                            ))}
                            {tile.remark && (
                                <p className="w-full text-sm whitespace-pre-wrap">
                                    {tile.remark}
                                </p>
                            )}
                        </div>
                    )}
                </div>
            </div>
            {tile.roomId !== null && (
                <div
                    className={cn(
                        'min-w-0 @3xl:border-l @3xl:pl-4',
                        onSelect && 'pl-7 @3xl:pl-4',
                    )}
                >
                    <CleaningCell
                        {...access}
                        summary={
                            tile.kind === 'management' &&
                            !tile.cleaning ? undefined : (
                                <CleaningSummary
                                    tile={tile}
                                    assigned={assigned}
                                />
                            )
                        }
                        roomId={tile.roomId}
                        roomNumber={tile.room}
                        cleaning={tile.cleaning}
                        assigneeId={tile.assigneeId}
                        outOfService={tile.kind === 'management'}
                    />
                </div>
            )}
        </article>
    );
}

export function StatusGroup({
    rooms,
    access,
    selected,
    onSelect,
}: {
    rooms: Tile[];
    access: Omit<
        CleaningRoom,
        'roomId' | 'roomNumber' | 'cleaning' | 'assigneeId'
    >;
    selected: string[];
    onSelect?: (tiles: Tile[]) => void;
}) {
    const { can } = usePermissions();
    const first = rooms[0];
    const canFixBoat =
        first.warning && can('reservations.view') && can('reservations.manage');
    const kind = kinds[first.kind];
    const count = rooms.filter((room) => selected.includes(room.key)).length;
    const title =
        first.groupKey === 'move'
            ? 'Room moves'
            : first.kind === 'occ'
              ? 'Stay-overs'
              : first.kind === 'management'
                ? 'Owner use'
                : first.kind === 'in'
                  ? 'Arrivals'
                  : 'Departures';
    const detail =
        first.kind === 'in' || first.kind === 'out'
            ? first.group
                  .replace(/^(In|Out) · /, '')
                  .replace(/ · (in|out)$/, '')
            : null;
    return (
        <section className="grid grid-cols-1 @5xl:grid-cols-[13rem_minmax(0,1fr)] @7xl:grid-cols-[15rem_minmax(0,1fr)]">
            <div className="border-b bg-muted/50 @5xl:border-r @5xl:border-b-0">
                <div className="flex items-center gap-3 px-4 py-3 @5xl:sticky @5xl:top-0 @5xl:items-start @5xl:py-4">
                    {onSelect && (
                        <Checkbox
                            className="@5xl:mt-0.5"
                            aria-label={
                                'Select group ' + title + ' ' + (detail ?? '')
                            }
                            checked={
                                count === rooms.length
                                    ? true
                                    : count
                                      ? 'indeterminate'
                                      : false
                            }
                            onCheckedChange={() => onSelect(rooms)}
                        />
                    )}
                    <div className="flex flex-1 flex-wrap items-center justify-between gap-x-2 gap-y-1 @5xl:grid">
                        <h2 className="flex items-center gap-2 text-sm font-semibold">
                            <kind.icon className={cn('size-4', kind.tone)} />
                            {title}
                        </h2>
                        <span className="text-xs text-muted-foreground tabular-nums @5xl:order-last">
                            {summary(rooms)}
                        </span>
                        {detail && (
                            <p
                                className={cn(
                                    'flex basis-full items-center gap-1.5 text-sm font-medium tabular-nums',
                                    first.warning &&
                                        'text-amber-700 dark:text-amber-400',
                                )}
                            >
                                {first.warning && (
                                    <TriangleAlert className="size-3.5" />
                                )}
                                {canFixBoat ? (
                                    <Link
                                        className="inline-flex items-center gap-1 underline underline-offset-2"
                                        href={boats.url(access.property, {
                                            query: {
                                                date: access.date,
                                                direction: first.kind,
                                            },
                                        })}
                                        aria-label={
                                            'Review missing boats for ' + title
                                        }
                                    >
                                        {detail}
                                        <ArrowUpRight className="size-3.5" />
                                    </Link>
                                ) : (
                                    detail
                                )}
                            </p>
                        )}
                    </div>
                </div>
            </div>
            <div className="min-w-0 divide-y">
                {rooms.map((tile) => (
                    <StatusTile
                        key={tile.key}
                        tile={tile}
                        access={access}
                        selected={selected.includes(tile.key)}
                        onSelect={onSelect ? () => onSelect([tile]) : undefined}
                    />
                ))}
            </div>
        </section>
    );
}
