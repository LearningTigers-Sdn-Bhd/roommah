import type { Option } from '@/lib/options';
export type Cost = {
    id: number;
    name: string;
    category: string;
    amount: string;
    recurrence: string;
    startsOn: string;
    endsOn: string | null;
    scope: string;
    roomIds: number[];
    roomNumbers: string[];
    allocation: string;
    notes: string | null;
    archived: boolean;
};
export type Costs = {
    costs: Cost[];
    rooms: { id: number; number: string; roomTypeName: string }[];
    categories: Option[];
    recurrences: Option[];
    scopes: Option[];
    allocations: Option[];
    month: string | null;
    canManage: boolean;
};
