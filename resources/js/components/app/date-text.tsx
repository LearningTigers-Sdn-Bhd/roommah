import { formatDate } from '@/lib/format-date';
export function DateText({
    value,
    timeZone,
}: {
    value: string;
    timeZone?: string;
}) {
    return <time dateTime={value}>{formatDate(value, timeZone)}</time>;
}
