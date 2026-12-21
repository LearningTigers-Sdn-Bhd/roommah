import type { Tile } from './status-tile';

export function filterStatus(
    tiles: Tile[],
    progress: string,
    search: string,
    who = 'all',
    staff = new Map<number, string>(),
) {
    const query = search.trim().toLowerCase();
    return tiles.filter((t) => {
        const cleaner = t.cleaning?.housekeeperId ?? t.assigneeId;
        if (
            who !== 'all' &&
            (who === 'unassigned' ? cleaner != null : String(cleaner) !== who)
        )
            return false;
        const state = t.cleaning?.outTime
            ? 'done'
            : t.cleaning
              ? 'started'
              : t.kind === 'management' || !t.roomId
                ? 'none'
                : 'waiting';
        return (
            (!progress ||
                state === progress ||
                (progress === 'todo' &&
                    (state === 'waiting' || state === 'started'))) &&
            (!query ||
                [
                    t.room,
                    t.label,
                    t.type,
                    t.cleaning?.housekeeper ??
                        (cleaner != null ? staff.get(cleaner) : undefined),
                    t.remark,
                    ...t.flags.map((flag) =>
                        flag === 'TL' ? 'TL Tour leader' : flag,
                    ),
                ].some((value) => value?.toLowerCase().includes(query)))
        );
    });
}
export function summary(rooms: Tile[]) {
    const stays = rooms.filter((t) => t.kind !== 'move_out');
    const guests = stays.reduce((sum, t) => sum + t.pax, 0);
    const count = new Set(
        rooms.map((t) => t.roomId).filter((id) => id !== null),
    ).size;
    const unassigned = rooms.filter((t) => t.roomId === null).length;
    return (
        count +
        (count === 1 ? ' room' : ' rooms') +
        (unassigned ? ' · ' + unassigned + ' unassigned' : '') +
        (guests ? ' · ' + guests + (guests === 1 ? ' guest' : ' guests') : '')
    );
}

export function cleaningProgress(tiles: Tile[]) {
    const rooms = new Set<number>();
    const cleaned = new Set<number>();
    for (const tile of tiles) {
        if (tile.roomId === null || tile.kind === 'management') continue;
        rooms.add(tile.roomId);
        if (tile.cleaning?.outTime) cleaned.add(tile.roomId);
    }
    return { total: rooms.size, cleaned: cleaned.size };
}

export function exportKeys(
    scope: string,
    visible: string[],
    selected: string[],
) {
    if (scope === 'all') return [];
    const keys = scope === 'selected' ? selected : visible;
    // An empty list tells the server to export the full date.
    return keys.length && keys.length <= 500 ? keys : null;
}
