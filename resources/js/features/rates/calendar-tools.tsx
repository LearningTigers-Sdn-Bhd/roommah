import { usePage, Link, router } from '@inertiajs/react';
import {
    TriangleAlert,
    ChevronDown,
    BedDouble,
    CalendarX2,
    Tags,
    Info,
    Expand,
    Shrink,
    PackageOpen,
    ArrowUpRight,
} from 'lucide-react';
import { edit } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import { extend } from '@/actions/App/Http/Controllers/Rates/RateCalendarController';
import { usePermissions } from '@/hooks/use-permissions';
import { Button } from '@/components/ui/button';
import { ConfirmButton } from '@/components/app/confirm-button';
import { Hint } from '@/components/app/hint';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
export type Inclusion = { name: string; unit: string; quantity: number };
export type Ending = {
    ratePlanId: number;
    ratePlanName: string;
    roomTypeNames: string[];
};
export function CalendarTools({
    expanded,
    toggle,
}: {
    expanded: boolean;
    toggle: () => void;
}) {
    const label = expanded ? 'Exit fullscreen' : 'Fullscreen';
    return (
        <div className="flex items-center gap-2">
            <Popover>
                <PopoverTrigger asChild>
                    <Button
                        size="icon"
                        variant="outline"
                        aria-label="Calendar legend"
                    >
                        <Info />
                    </Button>
                </PopoverTrigger>
                <PopoverContent
                    align="end"
                    className="max-h-[min(80dvh,var(--radix-popover-content-available-height))] w-[min(24rem,calc(100vw-2rem))] overflow-y-auto rounded-xl p-0"
                >
                    <h2 className="border-b px-4 py-3 text-sm font-semibold">
                        Calendar guide
                    </h2>
                    {[
                        {
                            icon: BedDouble,
                            title: 'Availability',
                            rows: [
                                [
                                    'Open',
                                    'Units left after bookings, holds and blocks.',
                                ],
                                [
                                    'Occupancy',
                                    'Sold units as a share of sellable units.',
                                ],
                            ],
                        },
                        {
                            icon: CalendarX2,
                            title: 'Stay restrictions',
                            rows: [
                                ['Stop sell', 'No new bookings for this date.'],
                                ['No arrivals', 'Guests can’t check in.'],
                                ['No departures', 'Guests can’t check out.'],
                                [
                                    'Min / Max',
                                    'Shortest and longest stays in nights.',
                                ],
                            ],
                        },
                        {
                            icon: Tags,
                            title: 'Pricing',
                            rows: [
                                [
                                    'From',
                                    'Lowest day-use price. Select it for hourly options.',
                                ],
                                [
                                    'Package',
                                    'Full stay price on the arrival date.',
                                ],
                                [
                                    'Follows',
                                    'Price linked to another rate plan.',
                                ],
                                ['By adults', 'Prices vary by adult count.'],
                            ],
                        },
                    ].map(({ icon: Icon, title, rows }) => (
                        <section
                            key={title}
                            className="space-y-2 border-b px-4 py-3 last:border-0"
                        >
                            <h3 className="flex items-center gap-2 text-sm font-medium">
                                <Icon className="size-4 text-primary" />
                                {title}
                            </h3>
                            <dl className="grid gap-2 text-xs leading-5">
                                {rows.map(([term, meaning]) => (
                                    <div
                                        key={term}
                                        className="grid grid-cols-[6rem_1fr] gap-2"
                                    >
                                        <dt
                                            className={
                                                term === 'Stop sell'
                                                    ? 'font-medium text-destructive'
                                                    : 'font-medium'
                                            }
                                        >
                                            {term}
                                        </dt>
                                        <dd className="text-muted-foreground">
                                            {meaning}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </section>
                    ))}
                </PopoverContent>
            </Popover>
            <Hint label={label}>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label={label}
                    onClick={toggle}
                >
                    {expanded ? <Shrink /> : <Expand />}
                </Button>
            </Hint>
        </div>
    );
}
export function Inclusions({
    id,
    name,
    items,
}: {
    id: number;
    name: string;
    items: Inclusion[];
}) {
    const { currentProperty, propertyFeatures } = usePage().props;
    const { can } = usePermissions();
    if (!items?.length) return null;
    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button
                    size="icon"
                    variant="ghost"
                    aria-label={`Inclusions of ${name}`}
                    className="size-6 shrink-0 items-center justify-center border bg-muted p-0 text-primary"
                >
                    <PackageOpen />
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-72 space-y-3 text-sm">
                <h3 className="font-semibold">{name} includes</h3>
                {items.map((item, i) => (
                    <div key={i} className="flex justify-between gap-2">
                        <span>{item.name}</span>
                        <span className="shrink-0 text-muted-foreground">
                            {item.quantity} × {item.unit.toLowerCase()}
                        </span>
                    </div>
                ))}
                {can('settings.manage') &&
                    propertyFeatures?.packages &&
                    currentProperty &&
                    currentProperty.status !== 'pending_approval' && (
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="w-full"
                        >
                            <Link
                                href={
                                    edit.url({
                                        property: currentProperty.code,
                                        ratePlan: id,
                                    }) + '#inclusions'
                                }
                            >
                                Manage inclusions
                                <ArrowUpRight />
                            </Link>
                        </Button>
                    )}
            </PopoverContent>
        </Popover>
    );
}
export function EndingNotice({
    items,
    property,
    editable,
}: {
    items: Ending[];
    property: string;
    editable: boolean;
}) {
    if (!items.length) return null;
    return (
        <details
            open
            className="group/notice max-h-[30dvh] shrink-0 overflow-y-auto rounded-xl border border-amber-500/30 bg-amber-500/5 px-4 py-3 text-sm"
        >
            <summary className="flex cursor-pointer list-none items-center gap-2 font-semibold [&::-webkit-details-marker]:hidden">
                <TriangleAlert className="size-4 text-amber-700 dark:text-amber-400" />
                Prices are running out
                <ChevronDown className="ml-auto size-4 text-muted-foreground group-open/notice:rotate-180" />
            </summary>
            <p className="mt-1 text-xs leading-5 text-muted-foreground sm:pl-6">
                These rates end within 60 days or have no prices yet. Extending
                repeats the last week for 12 months without copying stop sell or
                arrival and departure restrictions.
            </p>
            {items.map((item) => (
                <div
                    key={item.ratePlanId}
                    className="mt-2 flex flex-wrap items-center gap-3 sm:pl-6"
                >
                    <div>
                        <span className="font-medium">{item.ratePlanName}</span>
                        <span className="ml-2 text-muted-foreground">
                            {item.roomTypeNames.join(', ')}
                        </span>
                    </div>
                    {editable && (
                        <ConfirmButton
                            variant="outline"
                            size="sm"
                            title={`Extend ${item.ratePlanName} for 12 months?`}
                            description="This repeats the last seven priced days for every linked active room type with prices. Review the plan before extending it."
                            confirmLabel="Extend prices"
                            onConfirm={() =>
                                router.post(
                                    extend.url({
                                        property,
                                        ratePlan: item.ratePlanId,
                                    }),
                                    {},
                                    {
                                        preserveScroll: true,
                                        onSuccess: () =>
                                            router.flushByCacheTags(['rates']),
                                    },
                                )
                            }
                        >
                            Extend 12 months
                        </ConfirmButton>
                    )}
                </div>
            ))}
        </details>
    );
}
