import { Link } from '@inertiajs/react';
import { show } from '@/actions/App/Http/Controllers/Reservations/ReservationPageController';
import { StatusBadge } from '@/components/app/status-badge';
import { usePermissions } from '@/hooks/use-permissions';

export type ArrivalResult = {
    created_count: number;
    skipped_count: number;
    already_imported_count: number;
    reservation_ids: number[];
    references: string[];
};

export function ImportResult({
    property,
    result,
}: {
    property: string;
    result: ArrivalResult;
}) {
    const { can } = usePermissions();
    const canView = can('reservations.view');
    return (
        <section
            aria-labelledby="import-result"
            className="min-w-0 space-y-3 rounded-xl border bg-card p-4 text-sm"
        >
            <div role="status" className="space-y-2">
                <h2 id="import-result">
                    <StatusBadge tone="success">Import complete</StatusBadge>
                </h2>
                <p>
                    Reservations created: {result.created_count} · Rows skipped:{' '}
                    {result.skipped_count} · Already imported:{' '}
                    {result.already_imported_count}
                </p>
            </div>
            {result.references.length > 0 && (
                <ul
                    aria-label="Created reservations"
                    className="flex flex-wrap gap-x-5 gap-y-2"
                >
                    {result.references.map((reference, index) => {
                        const reservation = result.reservation_ids[index];
                        return (
                            <li key={reservation} className="wrap-anywhere">
                                {canView ? (
                                    <Link
                                        href={show({ property, reservation })}
                                        className="inline-block py-1 font-medium underline underline-offset-4 focus-visible:ring-2"
                                    >
                                        {reference}
                                    </Link>
                                ) : (
                                    reference
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}
