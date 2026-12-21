import {
    SlidersHorizontal,
    Layers,
    BedDouble,
    List,
    ArrowUpDown,
    Users,
    StickyNote,
    RotateCcw,
} from 'lucide-react';
import { EnumSelect } from '@/components/app/enum-select';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    Popover,
    PopoverTrigger,
    PopoverContent,
} from '@/components/ui/popover';
import type { Grouping, Sort } from './room-filters';

export function BoardView({
    group,
    setGroup,
    sort,
    setSort,
    showGuest,
    setGuest,
    showNotes,
    setNotes,
}: {
    group: Grouping;
    setGroup: (group: Grouping) => void;
    sort: Sort;
    setSort: (sort: Sort) => void;
    showGuest: boolean;
    setGuest: (v: boolean) => void;
    showNotes: boolean;
    setNotes: (v: boolean) => void;
}) {
    const changed =
        group !== 'group' || sort !== 'number' || showGuest || !showNotes;
    function reset() {
        setGroup('group');
        setSort('number');
        setGuest(false);
        setNotes(true);
    }
    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button
                    variant="outline"
                    className="data-[state=open]:bg-muted"
                >
                    <SlidersHorizontal />
                    View
                    {changed && (
                        <span className="size-1.5 rounded-full bg-primary">
                            <span className="sr-only">Customized</span>
                        </span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent
                aria-label="View options"
                align="end"
                sideOffset={8}
                collisionPadding={12}
                className="max-h-[var(--radix-popover-content-available-height)] w-80 max-w-[calc(100vw-1.5rem)] overflow-y-auto rounded-2xl border-foreground/10 p-0 text-sm shadow-lg"
            >
                <div className="flex items-center justify-between px-4 pt-3 pb-2">
                    <h2 className="font-semibold tracking-tight">
                        View options
                    </h2>
                    <Button
                        variant="ghost"
                        size="sm"
                        disabled={!changed}
                        onClick={reset}
                        className="-mr-2 gap-1.5 text-xs text-muted-foreground"
                    >
                        <RotateCcw className="size-3.5" />
                        Reset
                    </Button>
                </div>
                <div className="grid gap-2 px-4 pb-3">
                    <span className="text-xs font-medium text-muted-foreground">
                        Group by
                    </span>
                    <ToggleGroup
                        aria-label="Group by"
                        type="single"
                        value={group}
                        onValueChange={(value) => {
                            if (
                                value === 'group' ||
                                value === 'type' ||
                                value === 'none'
                            )
                                setGroup(value);
                        }}
                        className="grid grid-cols-3 gap-1 rounded-xl bg-foreground/5 p-1"
                    >
                        {(
                            [
                                {
                                    value: 'group',
                                    label: 'Room group',
                                    icon: Layers,
                                },
                                {
                                    value: 'type',
                                    label: 'Room type',
                                    icon: BedDouble,
                                },
                                { value: 'none', label: 'None', icon: List },
                            ] as const
                        ).map(({ value, label, icon: Icon }) => (
                            <ToggleGroupItem
                                key={value}
                                value={value}
                                className="h-auto min-h-15 flex-col gap-1.5 rounded-lg px-1 py-2 text-center text-xs text-muted-foreground first:rounded-l-lg last:rounded-r-lg hover:text-foreground data-[state=on]:bg-background data-[state=on]:text-primary data-[state=on]:shadow-sm"
                            >
                                <Icon className="size-4.5" />
                                {label}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    <div className="flex items-center justify-between gap-2 pt-1">
                        <span className="flex items-center gap-2.5">
                            <ArrowUpDown className="size-4 text-muted-foreground" />
                            Sort by
                        </span>
                        <EnumSelect<Sort>
                            className="-mr-2 w-auto border-transparent bg-transparent px-2 text-muted-foreground shadow-none hover:bg-muted dark:bg-transparent"
                            aria-label="Sort by"
                            value={sort}
                            onValueChange={setSort}
                            options={[
                                { value: 'number', label: 'Room number' },
                                { value: 'priority', label: 'Priority first' },
                                { value: 'assigned', label: 'Housekeeper' },
                                { value: 'arrival', label: 'Arrival time' },
                                { value: 'departure', label: 'Departure time' },
                            ]}
                        />
                    </div>
                </div>
                <div className="grid gap-1 border-t border-foreground/10 px-3 py-2.5">
                    {[
                        {
                            label: 'Guest names',
                            icon: Users,
                            checked: showGuest,
                            set: setGuest,
                        },
                        {
                            label: 'Notes',
                            icon: StickyNote,
                            checked: showNotes,
                            set: setNotes,
                        },
                    ].map(({ label, icon: Icon, checked, set }) => (
                        <label
                            key={label}
                            className="flex min-h-10 cursor-pointer items-center gap-2.5 rounded-lg px-1 hover:bg-muted/60"
                        >
                            <Icon className="size-4 text-muted-foreground" />
                            {label}
                            <Switch
                                aria-label={label}
                                className="ml-auto data-[state=unchecked]:bg-foreground/20"
                                checked={checked}
                                onCheckedChange={set}
                            />
                        </label>
                    ))}
                </div>
            </PopoverContent>
        </Popover>
    );
}
