import type { EnumOption } from '@/components/app/enum-select';
import {
    RequestCard,
    type CardProps,
} from '@/features/guest-requests/request-card';
import type { GuestRequest } from '@/features/guest-requests/request-table';
import { cn } from '@/lib/utils';

const columns = [
    {
        status: 'open',
        title: 'New',
        dot: 'bg-amber-500',
        empty: 'Nothing is waiting to be picked up.',
    },
    {
        status: 'in_progress',
        title: 'In progress',
        dot: 'bg-primary',
        empty: 'Nothing is being worked on.',
    },
    {
        status: 'resolved',
        title: 'Done today',
        dot: 'bg-emerald-500',
        empty: 'Finished requests show here until the day closes.',
    },
] as const;

export function RequestBoard({
    requests,
    types,
    businessDate,
    ...card
}: Omit<CardProps, 'request' | 'typeLabel'> & {
    requests: (GuestRequest & { resolved_business_date?: string | null })[];
    types: EnumOption<GuestRequest['type']>[];
    businessDate: string | null;
}) {
    return (
        <div className="grid min-w-0 items-start gap-3 lg:grid-cols-3">
            {columns.map((column) => {
                let items = requests.filter(
                    ({ status }) => status === column.status,
                );
                // Longest wait first. The server sends newest first.
                if (column.status === 'resolved')
                    items = items.filter(
                        (item) => item.resolved_business_date === businessDate,
                    );
                else items = items.toReversed();
                return (
                    <section
                        key={column.status}
                        aria-label={column.title}
                        className="grid min-w-0 content-start gap-2 rounded-2xl bg-muted/50 p-2"
                    >
                        <h2 className="flex items-center gap-2 px-1 py-1 text-sm font-semibold">
                            <span
                                aria-hidden
                                className={cn(
                                    'size-2 rounded-full',
                                    column.dot,
                                )}
                            />
                            {column.title}
                            <span className="ml-auto rounded-full bg-background px-2 text-xs leading-5 tabular-nums">
                                {items.length}
                            </span>
                        </h2>
                        {items.length === 0 ? (
                            <p className="rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                                {column.empty}
                            </p>
                        ) : (
                            <ul className="grid min-w-0 gap-3">
                                {items.map((request) => (
                                    <RequestCard
                                        key={request.id}
                                        request={request}
                                        typeLabel={
                                            types.find(
                                                ({ value }) =>
                                                    value === request.type,
                                            )?.label ?? request.type
                                        }
                                        {...card}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                );
            })}
        </div>
    );
}
