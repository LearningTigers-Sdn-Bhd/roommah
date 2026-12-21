import { router, usePage } from '@inertiajs/react';
import { LayoutList, RefreshCw } from 'lucide-react';
import {
    HouseStatusToolbar,
    movementViews,
} from '@/features/housekeeping/house-status-toolbar';
import { Progress } from '@/components/ui/progress';
import { useState } from 'react';
import {
    summary,
    filterStatus,
    cleaningProgress,
} from '@/features/housekeeping/house-status-filters';

import { Hint } from '@/components/app/hint';
import { Checkbox } from '@/components/ui/checkbox';
import { toast } from 'sonner';

import { HouseStatusExport } from '@/features/housekeeping/house-status-export';

import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { OfficePage } from '@/components/app/office-page';
import { Button } from '@/components/ui/button';

import { StatusGroup, type Tile } from '@/features/housekeeping/status-tile';
import { ReportLayout } from '@/features/reports/report-layout';
import type { Report } from '@/features/reports/types';
import { useReportFile } from '@/features/reports/use-report-file';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { show } from '@/routes/reports';

type Props = Report & {
    tiles: Tile[];
    isToday: boolean;
    businessDate: string;
    staff: { id: number; name: string }[];
    canUpdate: boolean;
    canEditTimes: boolean;
};

export default function HouseStatus(props: Props) {
    const { tiles, filters, isToday } = props;
    const { propertyCode: property, editable } = useSetupAccess('reports.view');
    const { url } = usePage();
    const view = new URLSearchParams(url.split('?')[1]).get('view');
    const active = movementViews.find((v) => v.key === view)?.key ?? 'all';
    const [search, setSearch] = useState('');
    const [progress, setProgress] = useState('');
    const [who, setWho] = useState('all');
    const [refreshing, setRefreshing] = useState(false);
    const [keys, setKeys] = useState<string[]>([]);
    const file = useReportFile();
    const args = { property, report: props.report };
    const date = filters.date ?? filters.from;
    const canExport = editable && props.canExport;
    const selected = tiles
        .filter((t) => keys.includes(t.key))
        .map((t) => t.key);
    const query = search.trim();
    const staff = new Map(
        props.staff.map((person) => [person.id, person.name]),
    );
    for (const tile of tiles)
        if (tile.cleaning)
            staff.set(tile.cleaning.housekeeperId, tile.cleaning.housekeeper);
    const matching = filterStatus(tiles, progress, query, who, staff);
    const inView = (key: string) =>
        matching.filter(
            (t) =>
                key === 'all' ||
                t.kind === key ||
                (key === 'move' && t.kind.startsWith('move')),
        );
    const visible = inView(active);
    const filtering =
        !!query || !!progress || active !== 'all' || who !== 'all';
    const visibleSelected = visible.filter((tile) =>
        selected.includes(tile.key),
    ).length;
    const hidden = selected.length - visibleSelected;
    const { cleaned, total } = cleaningProgress(visible);
    const groups = new Map<string, Tile[]>();
    for (const tile of visible) {
        const group = groups.get(tile.groupKey);
        if (group) group.push(tile);
        else groups.set(tile.groupKey, [tile]);
    }
    function select(rooms: Tile[]) {
        const ids = new Set(rooms.map((t) => t.key));
        setKeys((prev) =>
            rooms.every((t) => prev.includes(t.key))
                ? prev.filter((key) => !ids.has(key))
                : [...new Set([...prev, ...ids])],
        );
    }
    function changeView(view: string) {
        router.get(
            show.url(args, { query: { date, view } }),
            {},
            { preserveState: true, preserveScroll: true },
        );
    }
    function reset() {
        setProgress('');
        setSearch('');
        setWho('all');
        if (active !== 'all') changeView('all');
    }
    function refresh() {
        setRefreshing(true);
        router.reload({
            onSuccess: () => {
                toast.success('House status refreshed.');
            },
            onFinish: () => setRefreshing(false),
        });
    }
    const access = {
        property,
        date,
        staff: props.staff.map(({ id, name }) => ({
            value: String(id),
            label: name,
        })),
        canUpdate: editable && props.canUpdate && isToday,
        canEdit: editable && props.canEditTimes,
    };

    return (
        <OfficePage
            title={props.title}
            description="Review room movements and track cleaning for the selected day."
            actions={
                <div className="ml-auto flex flex-wrap items-center justify-end gap-2">
                    <Hint label="Refresh house status">
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Refresh house status"
                            onClick={refresh}
                            disabled={refreshing}
                        >
                            <RefreshCw
                                className={
                                    refreshing
                                        ? 'motion-safe:animate-spin'
                                        : undefined
                                }
                            />
                        </Button>
                    </Hint>
                    {props.canEditLayout && editable && (
                        <ReportLayout
                            columnScope="spreadsheet"
                            key={JSON.stringify(props.layout)}
                            data={props}
                            args={args}
                        />
                    )}
                    {canExport && (
                        <HouseStatusExport
                            args={args}
                            date={date}
                            file={file}
                            selected={selected}
                            tiles={tiles}
                            visible={visible}
                        />
                    )}
                </div>
            }
        >
            <div className="@container grid min-w-0 grid-cols-1 gap-4">
                {file.error && <InputError role="alert" message={file.error} />}
                <div className="grid grid-cols-1 gap-3">
                    <HouseStatusToolbar
                        args={args}
                        date={date}
                        businessDate={props.businessDate}
                        active={active}
                        count={(key) => inView(key).length}
                        changeView={changeView}
                        search={search}
                        setSearch={setSearch}
                        who={who}
                        setWho={setWho}
                        progress={progress}
                        setProgress={setProgress}
                        staff={staff}
                    />
                    {tiles.length > 0 && (
                        <div className="flex min-h-8 flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                            {canExport && visible.length > 0 && (
                                <label className="flex cursor-pointer items-center gap-2 font-medium">
                                    <Checkbox
                                        aria-label="Select all visible entries"
                                        checked={
                                            visibleSelected === visible.length
                                                ? true
                                                : visibleSelected
                                                  ? 'indeterminate'
                                                  : false
                                        }
                                        onCheckedChange={() => select(visible)}
                                    />
                                    Select all {visible.length}
                                </label>
                            )}
                            {selected.length > 0 && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setKeys([])}
                                >
                                    Clear {selected.length} selected
                                </Button>
                            )}
                            {hidden > 0 && (
                                <span
                                    role="status"
                                    className="text-xs text-muted-foreground"
                                >
                                    {hidden} hidden by filters · Review in
                                    Export
                                </span>
                            )}
                            <div className="ml-auto flex flex-wrap items-center justify-end gap-x-3 gap-y-1 text-xs text-muted-foreground tabular-nums @lg:text-sm">
                                <span role="status">
                                    {filtering &&
                                        visible.length +
                                            ' of ' +
                                            tiles.length +
                                            ' entries · '}
                                    {summary(visible)}
                                </span>
                                {total > 0 && (
                                    <span className="inline-flex items-center gap-2">
                                        <Progress
                                            value={(100 * cleaned) / total}
                                            aria-label="Rooms cleaned"
                                            aria-valuenow={cleaned}
                                            aria-valuemax={total}
                                            className="h-1.5 w-14"
                                        />
                                        {cleaned} of {total} cleaned
                                    </span>
                                )}
                                {filtering && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={reset}
                                    >
                                        Reset filters
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </div>
                {!visible.length ? (
                    <EmptyState
                        icon={LayoutList}
                        title={
                            tiles.length
                                ? 'No rooms match'
                                : 'No rooms on this date'
                        }
                        description={
                            tiles.length
                                ? 'Reset filters to see the full day.'
                                : 'Choose another date to see arrivals, departures and stay-overs.'
                        }
                    />
                ) : (
                    <div className="divide-y overflow-clip rounded-xl border bg-card">
                        {Array.from(groups, ([key, rooms]) => (
                            <StatusGroup
                                key={key}
                                rooms={rooms}
                                access={access}
                                selected={selected}
                                onSelect={canExport ? select : undefined}
                            />
                        ))}
                    </div>
                )}
            </div>
        </OfficePage>
    );
}
