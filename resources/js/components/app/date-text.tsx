import { usePage } from '@inertiajs/react';
import { formatDate, malaysiaTimeZone } from '@/lib/format-date';

export function DateText({
    value,
    timeZone,
}: {
    value: string;
    timeZone?: string;
}) {
    const {
        component,
        props: { propertyTimeZone },
    } = usePage();

    return (
        <time dateTime={value} suppressHydrationWarning>
            {formatDate(
                value,
                timeZone ??
                    propertyTimeZone ??
                    (component.startsWith('admin/')
                        ? malaysiaTimeZone
                        : Intl.DateTimeFormat().resolvedOptions().timeZone),
            )}
        </time>
    );
}
