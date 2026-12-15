import { usePage } from '@inertiajs/react';
import { AppShell } from '@/components/app/app-shell';
import { guestNav } from '@/layouts/guest/nav';
import type { AppLayoutProps } from '@/types/ui';
export default function GuestLayout(layout: AppLayoutProps) {
    const { props } = usePage<{
        property: { code: string; name: string };
        stay?: unknown;
    }>();
    return (
        <AppShell
            {...layout}
            portal={props.property.name}
            items={guestNav(props.property.code, Boolean(props.stay))}
            guest
        />
    );
}
