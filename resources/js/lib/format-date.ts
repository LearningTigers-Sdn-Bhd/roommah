import { format, parseISO } from 'date-fns';

export function formatDate(value: string, timeZone?: string) {
    if (/^\d{4}-\d{2}-\d{2}$/.test(value))
        return format(parseISO(value), 'd MMM yyyy');
    if (!timeZone || !/(Z|[+-]\d{2}:?\d{2})$/.test(value)) {
        throw new RangeError(
            'A timestamp needs an offset and the property time zone.',
        );
    }
    return new Intl.DateTimeFormat('en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone,
    }).format(parseISO(value));
}

/** Today for commissions and payouts, which the server counts in Malaysian time (PayoutCycle::TIME_ZONE). */
export const payoutToday = () =>
    new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Kuala_Lumpur',
    }).format(new Date());
