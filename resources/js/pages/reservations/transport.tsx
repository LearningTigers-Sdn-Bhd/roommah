import { index as setup } from '@/routes/settings/transportation/routes';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { clear } from '@/actions/App/Http/Controllers/Transportation/ReservationTransportController';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { ReservationNav } from '@/components/app/reservation-nav';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    TransportLegDialog,
    type TransportDepartureOption,
} from '@/features/transportation/transport-leg-dialog';
import { usePermissions } from '@/hooks/use-permissions';

type UnitSummary = {
    id: number;
    roomType: string;
    arrival: string;
    departure: string;
    status: string;
};

type Props = {
    reservationId: number;
    reference: string;
    units: UnitSummary[];
    rows: App.Data.Transportation.TransportLegRowData[];
    routes: App.Data.Transportation.TransportRouteData[];
    departures: TransportDepartureOption[];
    sailings: {
        id: number;
        departureId: number | null;
        date: string;
        direction: string;
        boat: string | null;
        time: string | null;
    }[];
    modes: App.Enums.Transportation.TransportMode[];
    chargeTypes: Record<
        App.Enums.Transportation.TransportMode,
        { value: string; label: string }[]
    >;
};

export default function Transport({
    reservationId,
    reference,
    units,
    rows,
    routes,
    departures,
    sailings,
    chargeTypes,
}: Props) {
    const { currentProperty, supportAccess } = usePage().props;
    const { can } = usePermissions();
    const [removing, setRemoving] = useState(false);
    const [editing, setEditing] =
        useState<App.Data.Transportation.TransportLegRowData | null>(null);

    if (!currentProperty || !can('reservations.view')) return null;

    const editable =
        !supportAccess &&
        currentProperty.status !== 'pending_approval' &&
        can('reservations.manage');
    const unitMap = new Map(units.map((u) => [u.id, u]));

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Transport · ${reference}`} />
            <PageHeader
                title="Transportation"
                actions={
                    !supportAccess && can('settings.manage') ? (
                        <Button asChild variant="outline">
                            <Link href={setup(currentProperty.code)}>
                                Transport setup
                            </Link>
                        </Button>
                    ) : undefined
                }
                description={`Reservation ${reference}`}
            />
            <ReservationNav reservation={reservationId} />

            {rows.length === 0 ? (
                <EmptyState
                    title="No transport legs"
                    description="No transport modes apply to the stays on this reservation."
                />
            ) : (
                <Card className="min-w-0 overflow-hidden p-0">
                    <ul className="divide-y" aria-label="Transport legs">
                        {rows.map((row) => {
                            const unit = unitMap.get(row.unitId);
                            const modeOptions = chargeTypes[row.mode] ?? [];
                            const chargeLabel = modeOptions.find(
                                (o) => o.value === row.chargeType,
                            )?.label;
                            return (
                                <li
                                    key={`${row.unitId}-${row.mode}-${row.direction}-${row.part}`}
                                    className="flex flex-wrap items-start justify-between gap-4 p-4 text-sm"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold capitalize">
                                                {row.mode}{' '}
                                                {row.mode === 'road' &&
                                                    'leg ' + row.part}{' '}
                                                ·{' '}
                                                {row.direction === 'in'
                                                    ? 'Arrival'
                                                    : 'Departure'}
                                            </span>
                                            <StatusBadge
                                                tone={
                                                    row.legId
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {row.legId
                                                    ? (chargeLabel ??
                                                      row.chargeType)
                                                    : 'Not set'}
                                            </StatusBadge>
                                        </div>
                                        {unit && (
                                            <p className="text-muted-foreground">
                                                Stay #{unit.id} ·{' '}
                                                {unit.roomType} (
                                                <DateText
                                                    value={unit.arrival}
                                                />{' '}
                                                –{' '}
                                                <DateText
                                                    value={unit.departure}
                                                />
                                                )
                                            </p>
                                        )}
                                        {row.legId && (
                                            <p className="text-muted-foreground">
                                                {[
                                                    row.routeName,
                                                    row.time,
                                                    row.flightNumber &&
                                                        `Flight ${row.flightNumber}`,
                                                    row.bags !== null &&
                                                        `${row.bags} bags`,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        )}
                                        {row.note && (
                                            <p className="whitespace-pre-wrap">
                                                {row.note}
                                            </p>
                                        )}
                                    </div>
                                    {editable && row.canChange && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            {row.mode === 'road' &&
                                                row.legId &&
                                                row.part < 5 &&
                                                !rows.some(
                                                    (other) =>
                                                        other.unitId ===
                                                            row.unitId &&
                                                        other.mode ===
                                                            row.mode &&
                                                        other.direction ===
                                                            row.direction &&
                                                        other.part > row.part,
                                                ) && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setEditing({
                                                                ...row,
                                                                legId: null,
                                                                part:
                                                                    row.part +
                                                                    1,
                                                                routeId: null,
                                                                routeName: null,
                                                                chargeType:
                                                                    null,
                                                                time: null,
                                                                note: null,
                                                                handoverNote:
                                                                    null,
                                                                flightNumber:
                                                                    null,
                                                                bags: null,
                                                            })
                                                        }
                                                    >
                                                        Add next leg
                                                    </Button>
                                                )}
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => setEditing(row)}
                                            >
                                                {row.legId ? 'Edit' : 'Set'}
                                            </Button>
                                            {row.legId && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={`Remove ${row.mode} ${row.direction} transport`}
                                                    disabled={removing}
                                                    onClick={() =>
                                                        window.confirm(
                                                            'Remove this transport leg and its unposted charges?',
                                                        ) &&
                                                        router.delete(
                                                            clear.url(
                                                                {
                                                                    property:
                                                                        currentProperty.code,
                                                                    reservation:
                                                                        reservationId,
                                                                    unit: row.unitId,
                                                                    mode: row.mode,
                                                                    direction:
                                                                        row.direction,
                                                                },
                                                                {
                                                                    query: {
                                                                        part: row.part,
                                                                    },
                                                                },
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                                onStart: () =>
                                                                    setRemoving(
                                                                        true,
                                                                    ),
                                                                onFinish: () =>
                                                                    setRemoving(
                                                                        false,
                                                                    ),
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </Card>
            )}

            {editing && (
                <TransportLegDialog
                    property={currentProperty.code}
                    reservationId={reservationId}
                    row={editing}
                    sailings={sailings.filter(
                        (s) =>
                            s.direction === editing.direction &&
                            s.date ===
                                (editing.direction === 'in'
                                    ? unitMap.get(editing.unitId)?.arrival
                                    : unitMap.get(editing.unitId)?.departure),
                    )}
                    routes={routes}
                    departures={departures}
                    chargeTypes={chargeTypes[editing.mode] ?? []}
                    onClose={() => setEditing(null)}
                />
            )}
        </div>
    );
}
