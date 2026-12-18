import { usePage } from '@inertiajs/react';
import { useState, useSyncExternalStore } from 'react';
import type { EnumOption } from '@/components/app/enum-select';
import { type DayUse } from '@/features/front-desk/timeline-row';
import { type BoardProps } from '@/features/front-desk/board';
type Metrics = {
    date: string;
    inventory: number;
    free: number;
    occupancy_percent: number | null;
    sold: number;
    blocked: number;
};
export type Props = BoardProps & {
    dayUses: DayUse[];
    rates: {
        room_type_id: number;
        room_type_name: string;
        rate_plan_id: number;
        rate_plan_name: string;
        days: { date: string; amount: string | null; stop_sell: boolean }[];
    }[];
    currency: string;
    timelineSettings: {
        occupancy_position: string;
        occupancy_rows: string;
        default_rate_plan_id: number | null;
    };
    occupancyPositionOptions: EnumOption[];
    occupancyRowsOptions: EnumOption[];
    occupancy: {
        total: Metrics[];
        private_rooms: Metrics[];
        shared_dorms: Metrics[];
    };
};
type Display = {
    compact: boolean;
    status: boolean;
    facilities: boolean;
    rates: boolean;
    folds: string[];
    cell: string;
    filtersOpen: boolean;
};
const initial: Display = {
    compact: false,
    status: true,
    facilities: true,
    rates: false,
    folds: [],
    cell: 'name',
    filtersOpen: false,
};
// Match the server markup before applying this browser's saved layout.
const subscribe = () => () => {};
function readDisplay(key: string): Display {
    if (typeof window === 'undefined') return initial;
    try {
        const raw = JSON.parse(localStorage.getItem(key) ?? 'null');
        if (!raw) return initial;
        return {
            compact: raw.compact === true,
            status: raw.status !== false,
            facilities: raw.facilities !== false,
            rates: raw.rates === true,
            folds: Array.isArray(raw.folds)
                ? raw.folds.filter((v: unknown) => typeof v === 'string')
                : [],
            cell: ['name', 'reference', 'guests'].includes(raw.cell)
                ? raw.cell
                : 'name',
            filtersOpen: raw.filtersOpen === true,
        };
    } catch {
        return initial;
    }
}
export function useTimelineView(data: Props) {
    const { auth, currentProperty } = usePage().props;
    const key =
        'roommah:timeline:' + auth.user?.id + ':' + currentProperty?.code;
    const hydrated = useSyncExternalStore(
        subscribe,
        () => true,
        () => false,
    );
    const [saved, setSaved] = useState(() => ({
        key,
        value: readDisplay(key),
    }));
    const display = !hydrated
        ? initial
        : saved.key === key
          ? saved.value
          : readDisplay(key);
    function change<K extends keyof Display>(field: K) {
        return (value: Display[K]) => {
            const next = { ...display, [field]: value };
            setSaved({ key, value: next });
            try {
                localStorage.setItem(key, JSON.stringify(next));
            } catch {
                // Keep controls usable when browser storage is blocked.
            }
        };
    }
    const [selected, setSelected] = useState<number[] | null>(null);

    const plans = Array.from(
        new Map(data.rates.map((r) => [r.rate_plan_id, r.rate_plan_name])),
        ([id, name]) => ({ id, name }),
    );
    const ids = plans.map((p) => p.id);
    const primary = data.timelineSettings.default_rate_plan_id;
    const fallback = primary && ids.includes(primary) ? [primary] : ids;
    const active = selected?.filter((id) => ids.includes(id));
    const visible = active?.length ? active : fallback;
    return {
        ...display,
        setCompact: change('compact'),
        setStatus: change('status'),
        setFacilities: change('facilities'),
        setRates: change('rates'),
        setCell: change('cell'),
        setFiltersOpen: change('filtersOpen'),
        plans,
        visible,
        setSelected,
        setFolds: change('folds'),
    };
}
export type TimelineView = ReturnType<typeof useTimelineView>;
