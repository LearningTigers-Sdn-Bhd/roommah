import { BedDouble, KeyRound } from 'lucide-react';
import { entry, stay } from '@/routes/self-check-in';
import type { NavItem } from '@/types/navigation';
export function guestNav(code: string, hasStay: boolean): NavItem[] {
    return hasStay
        ? [{ title: 'My stay', href: stay(code), icon: BedDouble }]
        : [{ title: 'Self check-in', href: entry(code), icon: KeyRound }];
}
