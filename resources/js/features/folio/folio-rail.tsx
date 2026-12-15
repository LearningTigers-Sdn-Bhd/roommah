import { Link } from '@inertiajs/react';
import { show } from '@/actions/App/Http/Controllers/Reservations/ReservationFolioController';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { cn } from '@/lib/utils';

export function FolioRail({
    property,
    reservationId,
    folios,
    activeKey,
    currency,
    decimals,
}: {
    property: string;
    reservationId: number;
    folios: App.Data.Folio.FolioRailItemData[];
    activeKey: string | null;
    currency: string;
    decimals: number;
}) {
    if (folios.length === 0) return null;

    return (
        <nav aria-label="Reservation folios" className="overflow-x-auto">
            <ul className="flex min-w-max gap-2">
                {folios.map((item) => {
                    const active = item.key === activeKey;
                    const tone =
                        item.status === 'open'
                            ? 'success'
                            : item.status === 'closed'
                              ? 'neutral'
                              : item.status === 'void'
                                ? 'danger'
                                : 'warning';
                    return (
                        <li key={item.key}>
                            <Link
                                href={show.url(
                                    { property, reservation: reservationId },
                                    { query: { folio: item.key } },
                                )}
                                preserveScroll
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex flex-col gap-1 rounded-xl border px-3.5 py-2.5 text-sm transition-colors focus-visible:ring-2 focus-visible:outline-none',
                                    active
                                        ? 'border-primary bg-accent/60 text-foreground'
                                        : 'bg-card text-muted-foreground hover:bg-muted/50 hover:text-foreground',
                                )}
                            >
                                <div className="flex items-center gap-2">
                                    <span className="font-medium text-foreground">
                                        {item.name}
                                    </span>
                                    {item.statusLabel && (
                                        <StatusBadge tone={tone}>
                                            {item.statusLabel}
                                        </StatusBadge>
                                    )}
                                </div>
                                <div className="flex items-center justify-between gap-4 text-xs">
                                    <span className="truncate">
                                        {item.subtitle ?? item.kind}
                                    </span>
                                    {item.balance !== null && (
                                        <span className="font-semibold text-foreground tabular-nums">
                                            <MoneyText
                                                amount={item.balance}
                                                currency={currency}
                                                decimals={decimals}
                                            />
                                        </span>
                                    )}
                                </div>
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
