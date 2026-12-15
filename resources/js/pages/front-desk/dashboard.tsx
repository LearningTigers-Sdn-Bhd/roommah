import { Head, Link, router, usePage } from '@inertiajs/react';
import { show as dashboardShow } from '@/actions/App/Http/Controllers/FrontDesk/DashboardController';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { FrontDeskNav } from '@/features/front-desk/front-desk-nav';
import type { DashboardTodoItem } from '@/features/front-desk/front-desk-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    tab: 'today' | 'performance';
    canViewPerformance: boolean;
    tiles?: {
        date: string;
        arrivals: { remaining: number; total: number } | null;
        departures: { remaining: number; total: number } | null;
        in_house: number | null;
        tonight?: {
            rooms_free?: number;
            beds_free?: number | null;
        } | null;
    };
    todo?: {
        total: number;
        items: DashboardTodoItem[];
    };
    performance?: {
        period?: { label?: string };
        kpis?: { label: string; value: string }[];
    };
};

export default function FrontDeskDashboard({
    tab,
    canViewPerformance,
    tiles,
    todo,
}: Props) {
    const { currentProperty, businessDate } = usePage().props;
    const { can } = usePermissions();

    if (!currentProperty || !can('front-desk.view')) return null;

    const property = currentProperty.code;

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Front desk" />
            <PageHeader
                title="Front desk"
                description={
                    businessDate ? (
                        <>
                            Business date <DateText value={businessDate} />
                        </>
                    ) : undefined
                }
                actions={
                    canViewPerformance && (
                        <div className="flex gap-2">
                            <Button
                                size="sm"
                                variant={
                                    tab === 'today' ? 'default' : 'outline'
                                }
                                onClick={() =>
                                    router.get(
                                        dashboardShow.url(property, {
                                            query: { tab: 'today' },
                                        }),
                                    )
                                }
                            >
                                Today
                            </Button>
                            <Button
                                size="sm"
                                variant={
                                    tab === 'performance'
                                        ? 'default'
                                        : 'outline'
                                }
                                onClick={() =>
                                    router.get(
                                        dashboardShow.url(property, {
                                            query: { tab: 'performance' },
                                        }),
                                    )
                                }
                            >
                                Performance
                            </Button>
                        </div>
                    )
                }
            />
            <FrontDeskNav property={property} />

            {tiles && (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="p-4">
                        <p className="text-xs text-muted-foreground">
                            Arrivals
                        </p>
                        <p className="mt-1 text-2xl font-semibold tabular-nums">
                            {tiles.arrivals
                                ? `${tiles.arrivals.remaining} / ${tiles.arrivals.total}`
                                : '—'}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            remaining / total
                        </p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-xs text-muted-foreground">
                            Departures
                        </p>
                        <p className="mt-1 text-2xl font-semibold tabular-nums">
                            {tiles.departures
                                ? `${tiles.departures.remaining} / ${tiles.departures.total}`
                                : '—'}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            remaining / total
                        </p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-xs text-muted-foreground">
                            In house
                        </p>
                        <p className="mt-1 text-2xl font-semibold tabular-nums">
                            {tiles.in_house ?? '—'}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            checked-in units
                        </p>
                    </Card>
                    <Card className="p-4">
                        <p className="text-xs text-muted-foreground">
                            Tonight free
                        </p>
                        <p className="mt-1 text-2xl font-semibold tabular-nums">
                            {tiles.tonight?.rooms_free ?? '—'}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            available rooms
                        </p>
                    </Card>
                </div>
            )}

            {todo && (
                <section className="grid min-w-0 gap-3">
                    <h2 className="text-base font-semibold">
                        Today&apos;s actions ({todo.total})
                    </h2>
                    {todo.items.length === 0 ? (
                        <EmptyState
                            title="All caught up"
                            description="No pending arrivals, departures, or open guest requests for today."
                        />
                    ) : (
                        <Card className="min-w-0 overflow-hidden p-0">
                            <ul className="divide-y text-sm">
                                {todo.items.map((item, idx) => (
                                    <li
                                        key={`${item.kind}-${item.reservation_id ?? idx}`}
                                        className="flex flex-wrap items-center justify-between gap-3 p-4"
                                    >
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <StatusBadge
                                                    tone={
                                                        item.kind === 'overdue'
                                                            ? 'danger'
                                                            : item.kind ===
                                                                'arrival'
                                                              ? 'success'
                                                              : 'warning'
                                                    }
                                                >
                                                    {item.kind.replaceAll(
                                                        '_',
                                                        ' ',
                                                    )}
                                                </StatusBadge>
                                                <span className="font-semibold">
                                                    {item.reference ??
                                                        `${item.active_count ?? 0} active guest requests`}
                                                </span>
                                                {item.guest_name && (
                                                    <span>
                                                        · {item.guest_name}
                                                    </span>
                                                )}
                                            </div>
                                            {item.room_type_name && (
                                                <p className="text-xs text-muted-foreground">
                                                    {item.room_type_name}
                                                </p>
                                            )}
                                        </div>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link href={item.url}>
                                                {item.action.replaceAll(
                                                    '_',
                                                    ' ',
                                                )}
                                            </Link>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </section>
            )}
        </div>
    );
}
