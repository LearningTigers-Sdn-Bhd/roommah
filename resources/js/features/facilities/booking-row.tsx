import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';

export type Booking = {
    id: number;
    facilityId: number;
    facilityName: string;
    folioId: number;
    unitId: number | null;
    date: string;
    startsAt: string;
    endsAt: string;
    bookedBy: App.Enums.Facilities.FacilityBookedBy;
    quantity: number;
    children: number;
    private: boolean;
    status: App.Enums.Facilities.FacilityBookingStatus;
    unitAmount: string | null;
    amount: string | null;
    posted: boolean;
    includedInPackage: boolean;
    tour: boolean;
    notes: string | null;
};
export type MoneyFormat = { currency: string; decimals: number };

const statuses = {
    confirmed: { label: 'Confirmed', tone: 'success' },
    tentative: { label: 'Tentative', tone: 'warning' },
    cancelled: { label: 'Cancelled', tone: 'neutral' },
} as const;

export function BookingRow({
    booking,
    money,
    folioNumber,
    editable,
    canEdit,
    canPost,
    onAction,
}: {
    booking: Booking;
    money: MoneyFormat;
    folioNumber?: string;
    editable: boolean;
    canEdit: boolean;
    canPost: boolean;
    onAction: (action: 'edit' | 'cancel' | 'post') => void;
}) {
    const status = statuses[booking.status];
    const cancelled = booking.status === 'cancelled';
    const postable =
        !booking.posted &&
        booking.status === 'confirmed' &&
        !booking.includedInPackage &&
        booking.unitAmount !== null;
    const people = booking.bookedBy === 'person';
    return (
        <li className="grid min-w-0 gap-3 p-4 text-sm lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] lg:items-center lg:gap-6">
            <div className="grid min-w-0 gap-1 wrap-anywhere">
                <div className="flex flex-wrap items-center gap-2">
                    <h2 className="font-semibold">{booking.facilityName}</h2>
                    <StatusBadge tone={status.tone}>{status.label}</StatusBadge>
                    {booking.tour && <StatusBadge>Day tour</StatusBadge>}
                </div>
                <p className="tabular-nums">
                    <DateText value={booking.date} /> · {booking.startsAt}–
                    {booking.endsAt}
                </p>
                <p className="text-muted-foreground">
                    {booking.private && 'Private · '}
                    {people ? 'Guests' : 'Items'}: {booking.quantity}
                    {booking.children > 0 && ` · Children: ${booking.children}`}
                    {booking.unitId !== null && ` · Stay #${booking.unitId}`}
                </p>
                {booking.notes && (
                    <p className="whitespace-pre-wrap">{booking.notes}</p>
                )}
            </div>
            <div className="grid min-w-0 gap-1 wrap-anywhere">
                {booking.includedInPackage ? (
                    'Included in package'
                ) : booking.amount === null ? (
                    'Manual charge'
                ) : (
                    <p className="font-medium">
                        <MoneyText amount={booking.amount} {...money} />
                        {booking.tour && ' per party'}
                    </p>
                )}
                <p className="text-muted-foreground">
                    Folio {folioNumber ?? `#${booking.folioId} (not open)`}
                    {booking.posted &&
                        (cancelled ? ' · Reversed' : ' · Posted')}
                    {postable && ' · Not posted'}
                </p>
            </div>
            {editable && !cancelled && (
                <div
                    className="flex flex-wrap items-center gap-2"
                    role="group"
                    aria-label={`Actions for ${booking.facilityName}`}
                >
                    {canEdit && (
                        <Button
                            variant="outline"
                            onClick={() => onAction('edit')}
                        >
                            Edit
                        </Button>
                    )}
                    {canPost && postable && (
                        <Button onClick={() => onAction('post')}>
                            Post to folio
                        </Button>
                    )}
                    <Button variant="ghost" onClick={() => onAction('cancel')}>
                        Cancel booking
                    </Button>
                </div>
            )}
        </li>
    );
}
