import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

const INTERVAL = 60_000;

/**
 * A scheduled audit can close the date while a tab is open. Once the date is behind the property's clock, ask for
 * it again each minute. When it moves on the same page, reload the page: the audit also posted charges.
 */
export function useBusinessDateRefresh() {
    const {
        url,
        props: { businessDate, propertyTimeZone },
    } = usePage();
    const seen = useRef({ url, businessDate });

    useEffect(() => {
        if (!businessDate || !propertyTimeZone) return;
        const timer = window.setInterval(() => {
            const today = new Intl.DateTimeFormat('en-CA', {
                timeZone: propertyTimeZone,
            }).format(new Date());
            if (businessDate < today) router.reload({ only: ['businessDate'] });
        }, INTERVAL);

        return () => window.clearInterval(timer);
    }, [businessDate, propertyTimeZone]);

    useEffect(() => {
        const moved =
            seen.current.url === url &&
            !!seen.current.businessDate &&
            seen.current.businessDate !== businessDate;
        seen.current = { url, businessDate };
        if (moved) router.reload();
    }, [url, businessDate]);
}
