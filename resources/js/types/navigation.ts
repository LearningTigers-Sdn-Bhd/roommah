import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    group?: string;
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Also highlighted on the pages under this URL. */
    matchChildren?: boolean;
    /** A page outside the app, such as Horizon: a normal link that opens in a new tab. */
    external?: boolean;
    /** Work waiting on that page. Hidden at zero. */
    badge?: number;
};
