import { useEffect, useState } from 'react';
import { ArrowLeftRight, ArrowUpRight, ReceiptText } from 'lucide-react';
import { StayFacts } from './stay-summary';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { folio as peek } from '@/routes/front-desk/stays';
import { Link } from '@inertiajs/react';

import { type Move } from '@/features/front-desk/move-stay';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetDescription,
} from '@/components/ui/sheet';
import { show, folio } from '@/routes/reservations';
import type { StayViewStay } from '@/features/front-desk/front-desk-types';
import { type BoardProps } from '@/features/front-desk/board';
export function StaySheet({
    stay,
    setStay,
    props,
    property,
    canPlan,
    setMove,
}: {
    stay: StayViewStay | null;
    setStay: (s: StayViewStay | null) => void;
    props: BoardProps & { currency?: string };
    property: string;
    canPlan: boolean;
    setMove: (m: Move) => void;
}) {
    const perm = props.permissions;
    const room =
        stay &&
        (props.rooms.find((r) => r.row_key === stay.segments[0]?.row_key) ??
            props.rooms.find((r) => r.room_type_id === stay.room_type_id));
    const movableRoom =
        canPlan &&
        perm.can_manage_reservations &&
        stay?.status === 'confirmed' &&
        stay.can_drag
            ? room
            : null;
    return (
        <Sheet
            open={!!stay}
            onOpenChange={(v) => {
                if (!v) setStay(null);
            }}
        >
            <SheetContent className="flex w-full flex-col gap-0 sm:max-w-md">
                {stay && (
                    <>
                        <SheetHeader className="border-b bg-muted/30 px-5 py-5 pr-12">
                            <SheetTitle className="text-xl tracking-tight wrap-anywhere">
                                {stay.guest_name ?? 'Reservation'}
                            </SheetTitle>
                            <SheetDescription>
                                {stay.reference}
                                {stay.unit_count > 1
                                    ? ' · ' + stay.unit_count + ' units'
                                    : ''}
                            </SheetDescription>
                        </SheetHeader>
                        <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-5">
                            <StayFacts stay={stay} rooms={props.rooms} />
                            {perm.can_view_folio && (
                                <FolioSummary
                                    key={stay.reservation_id}
                                    property={property}
                                    id={stay.reservation_id}
                                    currency={props.currency}
                                />
                            )}
                        </div>
                        {(perm.can_view_reservations ||
                            perm.can_view_folio ||
                            movableRoom) && (
                            <div className="grid gap-2 border-t p-4">
                                <div className="flex gap-2 empty:hidden">
                                    {movableRoom && (
                                        <Button
                                            className="flex-1"
                                            variant="outline"
                                            onClick={() => {
                                                setStay(null);
                                                setMove({
                                                    stay,
                                                    room: movableRoom,
                                                    arrival: stay.arrival_date,
                                                });
                                            }}
                                        >
                                            <ArrowLeftRight />
                                            Move stay
                                        </Button>
                                    )}
                                    {perm.can_view_folio && (
                                        <Button
                                            className="flex-1"
                                            asChild
                                            variant="outline"
                                        >
                                            <Link
                                                href={folio([
                                                    property,
                                                    stay.reservation_id,
                                                ])}
                                            >
                                                <ReceiptText />
                                                View folio
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                                {perm.can_view_reservations && (
                                    <Button asChild>
                                        <Link
                                            href={show([
                                                property,
                                                stay.reservation_id,
                                            ])}
                                        >
                                            Open reservation
                                            <ArrowUpRight />
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        )}
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
type Money = {
    room_total: string;
    paid: string;
    billed: string;
    balance: string;
    projected_total: string;
    projection_incomplete: boolean;
};
function FolioSummary({
    property,
    id,
    currency,
}: {
    property: string;
    id: number;
    currency?: string;
}) {
    const { send, message } = useGuestRequest();
    const [money, setMoney] = useState<Money>();
    useEffect(() => {
        void send<Money>(peek([property, id])).then((data) => {
            if (data) setMoney(data);
        });
    }, [property, id, send]);
    return (
        <section className="mt-auto rounded-lg bg-muted/60 p-4 text-sm">
            <h3 className="mb-3 flex items-center justify-between font-semibold">
                Reservation folio
                <span className="text-xs font-normal text-muted-foreground">
                    {currency}
                </span>
            </h3>
            {money ? (
                <dl className="grid grid-cols-[1fr_auto] gap-y-2 tabular-nums [&>dd]:text-right">
                    {!money.projection_incomplete && (
                        <>
                            <dt>Projected total</dt>
                            <dd>{money.projected_total}</dd>
                        </>
                    )}
                    <dt>Room total</dt>
                    <dd>{money.room_total}</dd>
                    <dt>Paid</dt>
                    <dd>{money.paid}</dd>
                    {money.billed !== '0.00' && (
                        <>
                            <dt>Billed to company</dt>
                            <dd>{money.billed}</dd>
                        </>
                    )}
                    <dt className="border-t pt-2 font-semibold">
                        Current balance
                    </dt>
                    <dd className="border-t pt-2 font-semibold">
                        {money.balance}
                    </dd>
                </dl>
            ) : (
                <p role="status">{message || 'Loading folio…'}</p>
            )}
        </section>
    );
}
