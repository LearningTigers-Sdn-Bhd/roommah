import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { rooms as roomsRoute } from '@/actions/App/Http/Controllers/FrontDesk/StayViewController';
import { show as folioShow } from '@/actions/App/Http/Controllers/Reservations/ReservationFolioController';
import { show as reservationShow } from '@/actions/App/Http/Controllers/Reservations/ReservationPageController';
import { DatePicker } from '@/components/app/date-picker';
import { EmptyState } from '@/components/app/empty-state';
import { EnumSelect } from '@/components/app/enum-select';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { FrontDeskNav } from '@/features/front-desk/front-desk-nav';
import type {
    StayViewRoom,
    StayViewStay,
    StayViewWindow,
} from '@/features/front-desk/front-desk-types';
import { UnitActionPreviewDialog } from '@/features/front-desk/unit-action-preview-dialog';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    window: StayViewWindow;
    rooms: StayViewRoom[];
    stays: StayViewStay[];
    statusOptions: { value: string; label: string }[];
    permissions: {
        can_view_reservations: boolean;
        can_view_folio: boolean;
    };
};

type ActionTarget = {
    reservationId: number;
    unitId: number;
    reference: string;
    mode: 'check_in' | 'check_out';
};

export default function FrontDeskRooms({
    window: viewWindow,
    rooms,
    stays,
    statusOptions,
    permissions,
}: Props) {
    const { currentProperty, supportAccess, businessDate } = usePage().props;
    const { can } = usePermissions();
    const [statusFilter, setStatusFilter] = useState('all');
    const [actionTarget, setActionTarget] = useState<ActionTarget | null>(null);

    if (!currentProperty || !can('front-desk.view')) return null;

    const property = currentProperty.code;
    const writable =
        !supportAccess && currentProperty.status !== 'pending_approval';
    const canCheckIn = writable && can('front-desk.check-in');
    const canCheckOut = writable && can('front-desk.check-out');

    const stayByRow = new Map<string, StayViewStay>();
    for (const stay of stays) {
        for (const seg of stay.segments) {
            stayByRow.set(seg.row_key, stay);
        }
    }

    const filtered = rooms.filter(
        (r) => statusFilter === 'all' || r.housekeeping_status === statusFilter,
    );

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Room board · Front desk" />
            <PageHeader
                title="Room board"
                description="Live room status and current stays."
            />
            <FrontDeskNav property={property} />

            <div className="flex flex-wrap items-center gap-3">
                <DatePicker
                    label="Board date"
                    businessDate={businessDate ?? viewWindow.business_date}
                    value={viewWindow.from}
                    onValueChange={(date) => {
                        if (date) {
                            router.get(
                                roomsRoute.url(property, { query: { date } }),
                                {},
                                { preserveState: true },
                            );
                        }
                    }}
                />
                <EnumSelect
                    aria-label="Housekeeping status filter"
                    value={statusFilter}
                    options={[
                        { value: 'all', label: 'All statuses' },
                        ...statusOptions,
                    ]}
                    onValueChange={setStatusFilter}
                />
            </div>

            {filtered.length === 0 ? (
                <EmptyState
                    title="No matching rooms"
                    description="Adjust the housekeeping status filter or add rooms."
                />
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    {filtered.map((room) => {
                        const stay = stayByRow.get(room.row_key);
                        const label = room.bed_label
                            ? `${room.number} · ${room.bed_label}`
                            : room.number;
                        return (
                            <Card
                                key={room.row_key}
                                className="min-w-0 justify-between gap-3 p-4 text-sm"
                            >
                                <div className="space-y-1.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <h2 className="font-semibold">
                                            {label}
                                        </h2>
                                        <StatusBadge
                                            tone={
                                                room.housekeeping_status ===
                                                'clean'
                                                    ? 'success'
                                                    : room.housekeeping_status ===
                                                        'dirty'
                                                      ? 'warning'
                                                      : 'neutral'
                                            }
                                        >
                                            {room.housekeeping_status.replaceAll(
                                                '_',
                                                ' ',
                                            )}
                                        </StatusBadge>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {room.room_type_name}
                                        {room.do_not_disturb && ' · DND'}
                                    </p>
                                    {stay ? (
                                        <div className="mt-2 space-y-1 rounded-lg bg-muted/50 p-2.5 text-xs">
                                            <p className="font-medium">
                                                {stay.guest_name ??
                                                    stay.reference}
                                            </p>
                                            <p className="text-muted-foreground tabular-nums">
                                                {stay.arrival_date} →{' '}
                                                {stay.departure_date}
                                            </p>
                                            {stay.balance_due && (
                                                <StatusBadge tone="warning">
                                                    Balance due
                                                </StatusBadge>
                                            )}
                                        </div>
                                    ) : (
                                        <p className="text-xs text-muted-foreground">
                                            Vacant
                                        </p>
                                    )}
                                </div>

                                {stay && (
                                    <div className="flex flex-wrap gap-1.5 border-t pt-2.5">
                                        {permissions.can_view_reservations && (
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link
                                                    href={reservationShow({
                                                        property,
                                                        reservation:
                                                            stay.reservation_id,
                                                    })}
                                                >
                                                    Stay
                                                </Link>
                                            </Button>
                                        )}
                                        {permissions.can_view_folio && (
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link
                                                    href={folioShow({
                                                        property,
                                                        reservation:
                                                            stay.reservation_id,
                                                    })}
                                                >
                                                    Folio
                                                </Link>
                                            </Button>
                                        )}
                                        {canCheckIn &&
                                            stay.status === 'confirmed' && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setActionTarget({
                                                            reservationId:
                                                                stay.reservation_id,
                                                            unitId: stay.unit_id,
                                                            reference:
                                                                stay.reference,
                                                            mode: 'check_in',
                                                        })
                                                    }
                                                >
                                                    Check in
                                                </Button>
                                            )}
                                        {canCheckOut &&
                                            stay.status === 'checked_in' && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setActionTarget({
                                                            reservationId:
                                                                stay.reservation_id,
                                                            unitId: stay.unit_id,
                                                            reference:
                                                                stay.reference,
                                                            mode: 'check_out',
                                                        })
                                                    }
                                                >
                                                    Check out
                                                </Button>
                                            )}
                                    </div>
                                )}
                            </Card>
                        );
                    })}
                </div>
            )}

            {actionTarget && (
                <UnitActionPreviewDialog
                    property={property}
                    reservationId={actionTarget.reservationId}
                    unitId={actionTarget.unitId}
                    reference={actionTarget.reference}
                    mode={actionTarget.mode}
                    onClose={() => setActionTarget(null)}
                />
            )}
        </div>
    );
}
