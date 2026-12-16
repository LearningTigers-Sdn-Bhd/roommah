import {
    Activity,
    History,
    MapPin,
    Webhook,
    Hotel,
    Layers,
    Mail,
    Settings,
    Wallet,
    FileCheck,
    Percent,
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
import { index as amenities } from '@/routes/admin/amenities';
import { index as nearbyPlaces } from '@/routes/admin/nearby-places';
import { index as signInLog } from '@/routes/admin/sign-in-log';
import { index as webhooks } from '@/routes/admin/webhooks';
import { index as groups } from '@/routes/admin/property-groups';
import { index as mail } from '@/routes/admin/mail-log';
import { edit, commissions as rates } from '@/routes/admin/settings';
import { index as commissions } from '@/routes/admin/commissions';
import { index as vouchers } from '@/routes/admin/commissions/vouchers';
export const adminNav: NavItem[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutDashboard },
    { title: 'Properties', href: properties(), icon: Building2 },
    { title: 'Channels', href: channels(), icon: Network },
    { title: 'Webhooks', href: webhooks(), icon: Webhook },
    { title: 'Partners', href: partners(), icon: Handshake },
    { title: 'Property groups', href: groups(), icon: Layers },
    { title: 'Amenities', href: amenities(), icon: Hotel },
    { title: 'Nearby places', href: nearbyPlaces(), icon: MapPin },
    {
        title: 'Commissions',
        href: commissions(),
        icon: Wallet,
        group: 'Finance',
    },
    { title: 'Vouchers', href: vouchers(), icon: FileCheck, group: 'Finance' },
    {
        title: 'Commission rates',
        href: rates(),
        icon: Percent,
        group: 'Finance',
    },
    { title: 'Mail log', href: mail(), icon: Mail, group: 'Platform' },
    {
        title: 'Sign-in log',
        href: signInLog(),
        icon: History,
        group: 'Platform',
    },
    {
        title: 'Queues',
        href: '/horizon',
        icon: Activity,
        group: 'Platform',
        external: true,
    },
    {
        title: 'Administrators',
        href: admins(),
        icon: ShieldCheck,
        group: 'Platform',
    },
    { title: 'Settings', href: edit(), icon: Settings, group: 'Platform' },
];
