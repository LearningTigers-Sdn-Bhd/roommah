import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import { RoomBlockTable } from '@/features/rooms/room-block-table';
import type { BlockOptions } from '@/features/rooms/room-block-form';
import { index } from '@/routes/rooms/room-blocks';

export type HistoryFilters = { search: string; reason: string; group: string };

/** Past blocks. The server searches and pages them, so filter changes reload this list. */
export function BlockHistory({
    property,
    blocks,
    pagination,
    applied,
    filters,
    reasons,
    empty,
}: {
    property: string;
    blocks: App.Data.Rooms.RoomBlockData[];
    pagination: { current_page: number; last_page: number };
    applied: HistoryFilters;
    filters: HistoryFilters;
    reasons: BlockOptions['reasons'];
    empty?: ReactNode;
}) {
    const { search, reason, group } = filters;
    const stale =
        search.trim() !== applied.search ||
        reason !== applied.reason ||
        group !== applied.group;

    useEffect(() => {
        if (!stale) return;
        const timer = setTimeout(
            () =>
                router.reload({
                    data: { search: search.trim(), reason, group, page: 1 },
                    only: ['pastBlocks', 'pastPagination', 'historyFilters'],
                }),
            300,
        );
        return () => clearTimeout(timer);
    }, [stale, search, reason, group]);

    return (
        <div aria-busy={stale}>
            <RoomBlockTable
                blocks={blocks}
                reasons={reasons}
                empty={empty}
                server={{
                    route: (options) => index(property, options),
                    only: ['pastBlocks', 'pastPagination'],
                    pagination,
                }}
            />
        </div>
    );
}
