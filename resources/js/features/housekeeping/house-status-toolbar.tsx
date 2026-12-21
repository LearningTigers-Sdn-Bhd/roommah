import { router } from '@inertiajs/react';
import { addDays, format, parseISO } from 'date-fns';
import {
    ChevronLeft,
    ChevronRight,
    Search,
    LayoutList,
    ArrowUpRight,
    ArrowDownLeft,
    Moon,
    ArrowRightLeft,
    KeyRound,
} from 'lucide-react';
import { OfficeTabs } from '@/components/app/office-tabs';
import { EnumSelect } from '@/components/app/enum-select';
import { DatePicker } from '@/components/app/date-picker';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { show } from '@/routes/reports';
export const movementViews = [
    { key: 'all', label: 'All entries', icon: LayoutList },
    { key: 'out', label: 'Departures', icon: ArrowUpRight },
    { key: 'in', label: 'Arrivals', icon: ArrowDownLeft },
    { key: 'occ', label: 'Stay-overs', icon: Moon },
    { key: 'move', label: 'Moves', icon: ArrowRightLeft },
    { key: 'management', label: 'Owner use', icon: KeyRound },
];

export function HouseStatusToolbar({
    args,
    date,
    businessDate,
    active,
    count,
    changeView,
    search,
    setSearch,
    who,
    setWho,
    progress,
    setProgress,
    staff,
}: {
    args: { property: string; report: string };
    date: string;
    businessDate: string;
    active: string;
    count: (key: string) => number;
    changeView: (key: string) => void;
    search: string;
    setSearch: (value: string) => void;
    who: string;
    setWho: (value: string) => void;
    progress: string;
    setProgress: (value: string) => void;
    staff: Map<number, string>;
}) {
    const shortcuts = ['Yesterday', 'Today', 'Tomorrow'].map(
        (label, index) => ({
            label,
            value: format(
                addDays(parseISO(businessDate), index - 1),
                'yyyy-MM-dd',
            ),
        }),
    );

    function go(value: string | null) {
        if (value) {
            router.get(
                show.url(args, { query: { date: value, view: active } }),
                {},
                { preserveScroll: true },
            );
        }
    }
    const shift = (days: number) =>
        go(format(addDays(parseISO(date), days), 'yyyy-MM-dd'));

    return (
        <>
            <div className="hidden @4xl:block">
                <OfficeTabs
                    label="Room movements"
                    className="flex"
                    itemClassName="justify-start @4xl:px-2"
                    variant="segmented"
                    items={movementViews.map(({ key, label, icon }) => ({
                        label,
                        icon,
                        count: count(key),
                        active: active === key,
                        href: show.url(args, {
                            query: { date, view: key },
                        }),
                        preserveState: true,
                        preserveScroll: true,
                    }))}
                />
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <div className="flex items-center -space-x-px @max-2xl:flex-1">
                    <Button
                        className="rounded-r-none"
                        variant="outline"
                        size="icon"
                        aria-label="Previous day"
                        onClick={() => shift(-1)}
                    >
                        <ChevronLeft />
                    </Button>
                    <DatePicker
                        className="rounded-none @max-2xl:flex-1 @max-sm:px-2"
                        label="Date"
                        value={date}
                        businessDate={businessDate}
                        onValueChange={go}
                    />
                    <Button
                        className="rounded-l-none"
                        variant="outline"
                        size="icon"
                        aria-label="Next day"
                        onClick={() => shift(1)}
                    >
                        <ChevronRight />
                    </Button>
                </div>

                <ToggleGroup
                    type="single"
                    variant="outline"
                    aria-label="Business date shortcuts"
                    value={date}
                    onValueChange={(value) => {
                        if (value) go(value);
                    }}
                    className="grid grid-cols-3 @max-2xl:order-first @max-2xl:w-full"
                >
                    {shortcuts.map(({ label, value }) => (
                        <ToggleGroupItem
                            key={value}
                            value={value}
                            className="cursor-pointer px-2 whitespace-nowrap data-[state=on]:bg-primary/10 data-[state=on]:text-primary @2xl:px-4"
                        >
                            {label}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <div className="grid min-w-0 basis-full grid-cols-2 gap-2 @2xl:flex @5xl:flex-1">
                    <div className="relative min-w-0 flex-1">
                        <Search
                            aria-hidden
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            type="search"
                            className="pl-9"
                            aria-label="Search room, type, cleaner or note"
                            placeholder="Room or staff"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </div>
                    <div className="min-w-0 @2xl:w-40 @4xl:hidden">
                        <EnumSelect
                            aria-label="Room movements"
                            value={active}
                            options={movementViews.map((v) => ({
                                value: v.key,
                                label: v.label + ' (' + count(v.key) + ')',
                            }))}
                            onValueChange={changeView}
                        />
                    </div>
                    <EnumSelect
                        aria-label="Filter by housekeeper"
                        className="w-full min-w-0 @lg:w-36"
                        value={who}
                        options={[
                            { value: 'all', label: 'All staff' },
                            {
                                value: 'unassigned',
                                label: 'Unassigned',
                            },
                            ...Array.from(staff, ([id, label]) => ({
                                value: String(id),
                                label,
                            })),
                        ]}
                        onValueChange={setWho}
                    />
                    <EnumSelect
                        aria-label="Cleaning progress"
                        className="w-full min-w-0 @lg:w-36"
                        value={progress || 'all'}
                        onValueChange={(value) =>
                            setProgress(value === 'all' ? '' : value)
                        }
                        options={[
                            { value: 'all', label: 'All statuses' },
                            { value: 'todo', label: 'Unfinished' },
                            { value: 'waiting', label: 'Not started' },
                            { value: 'started', label: 'In progress' },
                            { value: 'done', label: 'Cleaned' },
                        ]}
                    />
                </div>
            </div>
        </>
    );
}
