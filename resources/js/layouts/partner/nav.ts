import { Building2 } from 'lucide-react';
import { index } from '@/routes/partner';
import type { NavItem } from '@/types/navigation';
export const partnerNav: NavItem[] = [
    { title: 'Properties', href: index(), icon: Building2 },
];
