import type { ReactNode } from 'react';
import { PropertyHeader } from './property-header';
export function PropertyShell({
    tab,
    children,
    logo,
}: {
    tab: string;
    children: ReactNode;
    logo?: { url: string } | null;
}) {
    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-4 py-4">
            <PropertyHeader tab={tab} logo={logo} />
            {children}
        </div>
    );
}
