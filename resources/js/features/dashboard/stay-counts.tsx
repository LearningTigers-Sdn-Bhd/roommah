import { BedDouble, LogIn, LogOut } from 'lucide-react';

type Movement = { remaining: number; total: number };
export type Stays = {
    arrivals: Movement;
    departures: Movement;
    in_house: number;
};
export function StayCounts({ arrivals, departures, in_house }: Stays) {
    const counts = [
        {
            label: 'Arrivals',
            value: arrivals.total,
            hint: arrivals.remaining + ' to check in',
            icon: LogIn,
        },
        {
            label: 'Departures',
            value: departures.total,
            hint: departures.remaining + ' to check out',
            icon: LogOut,
        },
        {
            label: 'In house',
            value: in_house,
            hint: 'Checked-in stays',
            icon: BedDouble,
        },
    ];
    return (
        <dl className="grid divide-y rounded-xl border bg-card shadow-xs sm:grid-cols-3 sm:divide-x sm:divide-y-0">
            {counts.map(({ label, value, hint, icon: Icon }) => (
                <div
                    key={label}
                    className="grid grid-cols-[1fr_auto] items-center gap-x-2 gap-y-1 p-5 sm:block sm:space-y-2"
                >
                    <dt className="flex items-center gap-2 text-sm font-medium">
                        <Icon
                            aria-hidden
                            className="size-4 text-muted-foreground"
                        />
                        {label}
                    </dt>
                    <dd className="row-span-2 text-3xl font-semibold tracking-tight tabular-nums">
                        {value}
                    </dd>
                    <dd className="text-sm text-muted-foreground">{hint}</dd>
                </div>
            ))}
        </dl>
    );
}
