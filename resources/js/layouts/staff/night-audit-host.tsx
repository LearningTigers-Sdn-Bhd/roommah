import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { NightAuditSheet } from '@/features/night-audit/night-audit-sheet';
import { openNightAuditEvent } from '@/features/night-audit/open-night-audit';

/** Opens over the current page. `?night-audit=1` opens it from a notification or the search. */
export function NightAuditHost({ code }: { code: string }) {
    const { url } = usePage();
    const [path, query] = url.split('?');
    // Holds the page it was opened on, so following a link in the sheet closes it.
    const [openedOn, setOpenedOn] = useState<string>();
    const linked = new URLSearchParams(query).has('night-audit');

    useEffect(() => {
        const open = () => setOpenedOn(window.location.pathname);
        window.addEventListener(openNightAuditEvent, open);
        return () => window.removeEventListener(openNightAuditEvent, open);
    }, []);

    return (
        <NightAuditSheet
            code={code}
            open={linked || openedOn === path}
            onClose={() => {
                setOpenedOn(undefined);
                if (linked) router.replace({ url: path, preserveState: true });
            }}
        />
    );
}
