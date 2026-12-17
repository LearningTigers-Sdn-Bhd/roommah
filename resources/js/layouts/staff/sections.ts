import {
    Banknote,
    BedDouble,
    ChartColumn,
    ConciergeBell,
    Settings,
    Sparkles,
    type LucideIcon,
} from 'lucide-react';

export type StaffSection = {
    key:
        | 'front-desk'
        | 'rooms'
        | 'services'
        | 'finance'
        | 'reports'
        | 'settings';
    title: string;
    /** Fits under the icon in the rail. */
    label: string;
    icon: LucideIcon;
};

/** The rail, top to bottom. A page joins one by its `section` in `staffNav`. */
export const staffSections: StaffSection[] = [
    {
        key: 'front-desk',
        title: 'Front desk',
        label: 'Desk',

        icon: ConciergeBell,
    },
    { key: 'rooms', title: 'Rooms', label: 'Rooms', icon: BedDouble },
    { key: 'services', title: 'Services', label: 'Services', icon: Sparkles },
    { key: 'finance', title: 'Finance', label: 'Finance', icon: Banknote },
    { key: 'reports', title: 'Reports', label: 'Reports', icon: ChartColumn },
    { key: 'settings', title: 'Settings', label: 'Settings', icon: Settings },
];
