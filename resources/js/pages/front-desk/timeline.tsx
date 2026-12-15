import { Head, router, usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import { timeline } from '@/actions/App/Http/Controllers/FrontDesk/StayViewController';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { Card } from '@/components/ui/card';
import { FrontDeskNav } from '@/features/front-desk/front-desk-nav';
import type {
    StayViewBlock,
    StayViewRoom,
    StayViewStay,
    StayViewWindow,
} from '@/features/front-desk/front-desk-types';
import { TimelineRow } from '@/features/front-desk/timeline-row';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    window: StayViewWindow;
    rooms: StayViewRoom[];
    stays: StayViewStay[];
    blocks: StayViewBlock[];
    permissions: {
        can_view_reservations: boolean;
    };
};

export default function FrontDeskTimeline({
    window: viewWindow,
    rooms,
    stays,
    blocks,
    permissions,
}: Props) {
    const { currentProperty, businessDate } = usePage().props;
    const { can } = usePermissions();
    const today = businessDate ?? viewWindow.business_date;

    const staysByRow = useMemo(() => {
        const map = new Map<string, StayViewStay[]>();
        for (const stay of stays) {
            for (const seg of stay.segments) {
                const list = map.get(seg.row_key) ?? [];
                if (!list.includes(stay)) list.push(stay);
                map.set(seg.row_key, list);
            }
        }
        return map;
    }, [stays]);

    if (!currentProperty || !can('front-desk.view')) return null;

    const property = currentProperty.code;

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Timeline · Front desk" />
            <PageHeader
                title="Stay timeline"
                description="Rooms and stays across the selected date window."
            />
            <FrontDeskNav property={property} />

            <div className="flex flex-wrap items-center gap-3">
                <DateRangePicker
                    label="Timeline window"
                    businessDate={today}
                    value={{ from: viewWindow.from, to: viewWindow.to }}
                    onValueChange={(range) => {
                        if (range?.from && range?.to) {
                            router.get(
                                timeline.url(property, {
                                    query: {
                                        from: range.from,
                                        to: range.to,
                                    },
                                }),
                                {},
                                { preserveState: true, preserveScroll: true },
                            );
                        }
                    }}
                />
            </div>

            {rooms.length === 0 ? (
                <EmptyState
                    title="No rooms to display"
                    description="Add rooms to view them on the stay timeline."
                />
            ) : (
                <Card className="min-w-0 overflow-hidden p-0">
                    <div className="max-h-[72dvh] overflow-auto">
                        <table className="w-full border-collapse text-xs">
                            <thead className="sticky top-0 z-20 border-b bg-muted text-muted-foreground">
                                <tr>
                                    <th className="sticky left-0 z-30 min-w-40 border-r bg-muted px-3 py-2 text-left font-medium">
                                        Room / Bed
                                    </th>
                                    {viewWindow.dates.map((date) => (
                                        <th
                                            key={date}
                                            className={`min-w-20 border-r px-2 py-2 text-center font-medium whitespace-nowrap tabular-nums last:border-r-0 ${date === today ? 'bg-primary/15 text-foreground' : ''}`}
                                        >
                                            {date.slice(5)}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rooms.map((room) => (
                                    <TimelineRow
                                        key={room.row_key}
                                        property={property}
                                        room={room}
                                        dates={viewWindow.dates}
                                        stays={
                                            staysByRow.get(room.row_key) ?? []
                                        }
                                        blocks={blocks}
                                        canViewReservations={
                                            permissions.can_view_reservations
                                        }
                                    />
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}
        </div>
    );
}
