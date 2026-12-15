import { usePage } from '@inertiajs/react';
import { formatDate } from '@/lib/format-date';

export function DateText({
    value,
    timeZone,
}: {
    value: string;
    timeZone?: string;
}) {
    const { propertyTimeZone } = usePage().props;

    return (
        <time dateTime={value} suppressHydrationWarning>
            {formatDate(
                value,
                timeZone ??
                    propertyTimeZone ??
                    // Account pages have no property, so they use the reader's own time zone.
                    Intl.DateTimeFormat().resolvedOptions().timeZone,
            )}
        </time>
    );
}
