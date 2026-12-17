import { toUrl } from '@/lib/utils';
import type { StaffItem } from './nav';

/**
 * The page that owns a URL: an exact match, else the longest path above it, so a record's page
 * keeps its list highlighted. The property home sits above every page, so it only matches itself.
 */
export function currentItem(
    items: StaffItem[],
    path: string,
    home: string,
): StaffItem | undefined {
    let best: StaffItem | undefined;
    let length = 0;
    for (const item of items) {
        for (const base of [toUrl(item.href), ...(item.activePaths ?? [])]) {
            const owns =
                path === base || (base !== home && path.startsWith(`${base}/`));
            if (owns && base.length > length) {
                best = item;
                length = base.length;
            }
        }
    }
    return best;
}
