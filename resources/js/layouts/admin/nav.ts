import {
    Building2,
    Handshake,
    LayoutDashboard,
    Network,
    ShieldCheck,
} from 'lucide-react';
import { dashboard } from '@/routes/admin';
import { index as admins } from '@/routes/admin/admins';
import { index as channels } from '@/routes/admin/channels';
import { index as partners } from '@/routes/admin/partners';
import { index as properties } from '@/routes/admin/properties';
import type { NavItem } from '@/types/navigation';
export const adminNav: NavItem[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutDashboard },
    { title: 'Properties', href: properties(), icon: Building2 },
    { title: 'Channels', href: channels(), icon: Network },
    { title: 'Partners', href: partners(), icon: Handshake },
    { title: 'Administrators', href: admins(), icon: ShieldCheck },
];
