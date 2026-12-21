import { useState, type ReactNode } from 'react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { Progress } from '@/components/ui/progress';
import { cn } from '@/lib/utils';
export type Inventory = Record<
    string,
    Record<
        string,
        { units: number; sold: number; open: number; percent: number }
    >
>;
export function InventoryRow({
    dates,
    nights,
    room,
    planCount,
    children,
    today,
}: {
    dates: string[];
    nights: Inventory[string];
    room?: string;
    planCount?: number;
    children?: ReactNode;
    today: string;
}) {
    const [collapsed, setCollapsed] = useState(false);
    const Section = room ? 'tbody' : 'tfoot';
    const Icon = collapsed ? ChevronRight : ChevronDown;
    return (
        <Section
            className={
                !room
                    ? 'sticky bottom-0 z-20 bg-card shadow-[0_-1px_var(--border)]'
                    : undefined
            }
        >
            <tr className={room ? 'bg-muted/60' : 'bg-card'}>
                <th
                    scope="rowgroup"
                    className={cn(
                        'sticky left-0 z-10 border-r bg-card px-3 text-left font-semibold',
                        room && 'bg-muted',
                    )}
                >
                    {room ? (
                        <button
                            type="button"
                            aria-expanded={!collapsed}
                            onClick={() => setCollapsed(!collapsed)}
                            className="flex min-h-10 w-full items-center gap-2 py-2 text-left wrap-anywhere"
                        >
                            <Icon className="size-4 shrink-0" />
                            {room}{' '}
                            {collapsed && (
                                <span className="text-xs text-muted-foreground">
                                    {planCount}{' '}
                                    {planCount === 1 ? 'plan' : 'plans'}
                                </span>
                            )}
                        </button>
                    ) : (
                        <>
                            Occupancy
                            <span className="block font-normal text-muted-foreground">
                                Sold / sellable
                            </span>
                        </>
                    )}
                </th>
                {dates.map((date) => {
                    const night = nights?.[date];
                    if (!night)
                        return (
                            <td key={date} className="text-center">
                                —
                            </td>
                        );
                    const { sold, units, open, percent } = night;
                    const label = `${sold} sold, ${units} sellable, ${open} open`;
                    return (
                        <td
                            key={date}
                            title={label}
                            className={cn(
                                'border-r py-2 text-center font-medium tabular-nums last:border-r-0',
                                date === today && 'bg-primary/5',
                            )}
                        >
                            {room ? (
                                <>
                                    <Progress
                                        value={Math.min(100, percent)}
                                        aria-label={label}
                                        className="mx-auto mb-1 h-1 w-10 bg-background"
                                    />
                                    <span
                                        className={cn(
                                            !open && 'text-destructive',
                                        )}
                                    >
                                        {open} open
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            {sold} sold
                                        </span>
                                    </span>
                                </>
                            ) : (
                                <>
                                    <Progress
                                        value={Math.min(100, percent)}
                                        aria-label={label}
                                        className="mx-auto mb-1 h-1 w-12 bg-muted"
                                    />
                                    {units ? percent + '%' : '—'}
                                    <span className="block text-[11px] text-muted-foreground">
                                        {sold} / {units}
                                    </span>
                                </>
                            )}
                        </td>
                    );
                })}
            </tr>
            {!collapsed && children}
        </Section>
    );
}
