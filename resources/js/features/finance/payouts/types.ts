import type { Pagination } from '@/components/app/page-links';
import type { Option } from '@/lib/options';
type Amounts = {
    value: string;
    commissions: { booking_engine: string; channel_manager: string };
    outstanding: string;
};
type Booking = {
    reservationId: number;
    bookingReference: string;
    sourceName: string;
    guestName: string;
    checkIn: string | null;
    checkOut: string | null;
    amounts: Amounts;
};
export type Payouts = {
    summary: {
        next: { amount: string; due_on: string; status: string };
        last: { amount: string; paid_on: string; reference: string } | null;
    };
    filters: {
        period: string;
        date: string;
        from: string;
        to: string;
        service: string | null;
        search: string | null;
    };
    periods: Option[];
    bookings: Pagination & { data: Booking[] };
    totals: Amounts[];
};
export type Voucher = {
    id: number;
    number: string;
    period_start: string;
    period_end: string;
    due_on: string;
    amount: string;
    status: string;
    paid_on: string | null;
    paid_reference: string | null;
};
export type Detail = Voucher & {
    totals: { type: string; service: string | null; amount: string }[];
};
