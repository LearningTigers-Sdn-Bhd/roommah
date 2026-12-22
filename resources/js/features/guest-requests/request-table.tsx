import type { ColumnDef } from '@tanstack/react-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import type { EnumOption } from '@/components/app/enum-select';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { KindIcon } from '@/features/guest-requests/kind-icon';
import { RequestMenu } from '@/features/guest-requests/request-menu';
import { statusLabels } from '@/features/guest-requests/request-filters';
import { usePermissions } from '@/hooks/use-permissions';

export const actionLabels = {
    start: 'Start',
    resolve: 'Resolve',
    assign: 'Assign',
    cancel: 'Cancel',
    reopen: 'Reopen',
};
export type RequestAction = keyof typeof actionLabels;
export type GuestRequest = {
    id: number;
    type: App.Enums.GuestRequests.GuestRequestType;
    source: App.Enums.GuestRequests.GuestRequestSource;
    status: App.Enums.GuestRequests.GuestRequestStatus;
    details: string;
    room_number: string | null;
    guest_name: string | null;
    assigned_to: number | null;
    assignee_name: string | null;
    opened_at: string;
    opened_by_name: string | null;
    assigned_at: string | null;
    started_at: string | null;
    resolved_at: string | null;
    resolved_by_name: string | null;
    cancelled_at: string | null;
    resolution_note: string | null;
    available_actions: RequestAction[];
};
const tones = {
    open: 'warning',
    in_progress: 'neutral',
    resolved: 'success',
    cancelled: 'danger',
} as const;

export function RequestTable({
    requests,
    types,
    sources,
    timeZone,
    filtered,
    allowed,
    onAction,
}: {
    requests: GuestRequest[];
    types: EnumOption<GuestRequest['type']>[];
    sources: EnumOption<GuestRequest['source']>[];
    timeZone: string;
    filtered: boolean;
    allowed: (action: RequestAction) => boolean;
    onAction: (request: GuestRequest, action: RequestAction) => void;
}) {
    const { can } = usePermissions();
    const showNames = can('guests.view');
    const columns: ColumnDef<GuestRequest>[] = [
        {
            accessorKey: 'details',
            header: 'Request',
            cell: ({ row: { original: request } }) => (
                <div className="flex min-w-0 items-start gap-3">
                    <KindIcon type={request.type} />
                    <div className="grid min-w-0 gap-1.5 wrap-anywhere whitespace-normal xl:max-w-md">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-semibold">
                                {request.room_number
                                    ? 'Room ' + request.room_number
                                    : 'Stay'}
                            </span>
                            <span className="text-muted-foreground">
                                {
                                    types.find(
                                        ({ value }) => value === request.type,
                                    )?.label
                                }
                            </span>
                            {showNames && request.guest_name && (
                                <span>{request.guest_name}</span>
                            )}
                        </div>
                        <p className="whitespace-pre-wrap">{request.details}</p>
                        <p className="text-xs text-muted-foreground">
                            {request.source === 'concierge'
                                ? 'Concierge'
                                : sources.find(
                                      ({ value }) => value === request.source,
                                  )?.label}
                            {' · '}
                            <DateText
                                value={request.opened_at}
                                timeZone={timeZone}
                            />
                            {request.opened_by_name &&
                                ' · ' + request.opened_by_name}
                        </p>
                        {request.resolution_note && (
                            <p className="border-l-2 pl-3 whitespace-pre-wrap text-muted-foreground">
                                {request.cancelled_at
                                    ? 'Reason: '
                                    : 'Resolution: '}
                                {request.resolution_note}
                            </p>
                        )}
                    </div>
                </div>
            ),
        },
        {
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row: { original: request } }) => {
                const changed =
                    request.resolved_at ??
                    request.cancelled_at ??
                    request.started_at;
                return (
                    <div className="space-y-1 wrap-anywhere whitespace-normal xl:max-w-44">
                        <StatusBadge tone={tones[request.status]}>
                            {statusLabels[request.status]}
                        </StatusBadge>
                        {changed && request.status !== 'open' && (
                            <p className="text-xs text-muted-foreground">
                                <DateText value={changed} timeZone={timeZone} />
                                {request.resolved_by_name &&
                                    ' · ' + request.resolved_by_name}
                            </p>
                        )}
                    </div>
                );
            },
        },
        {
            accessorKey: 'assignee_name',
            header: 'Assignee',
            cell: ({ row: { original: request } }) => (
                <div className="space-y-1 wrap-anywhere whitespace-normal xl:max-w-44">
                    <span className="text-xs text-muted-foreground xl:hidden">
                        Assignee
                    </span>
                    <p>{request.assignee_name ?? 'Unassigned'}</p>
                    {request.assigned_at && (
                        <p className="text-xs text-muted-foreground">
                            <DateText
                                value={request.assigned_at}
                                timeZone={timeZone}
                            />
                        </p>
                    )}
                </div>
            ),
        },
    ];
    if (requests.some((request) => request.available_actions.some(allowed))) {
        columns.push({
            id: 'actions',
            header: () => <span className="block text-right">Actions</span>,
            cell: ({ row: { original: request } }) => {
                const actions = request.available_actions.filter(allowed);
                const primary = actions.find(
                    (action) =>
                        action ===
                        (request.status === 'open' ? 'start' : 'resolve'),
                );
                const where = request.room_number
                    ? 'room ' + request.room_number
                    : 'this stay';
                return (
                    <div className="flex items-center gap-1 sm:justify-end">
                        {primary && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="max-sm:min-h-11"
                                onClick={() => onAction(request, primary)}
                            >
                                {actionLabels[primary]}
                                <span className="sr-only"> for {where}</span>
                            </Button>
                        )}
                        <RequestMenu
                            request={request}
                            actions={actions.filter(
                                (action) => action !== primary,
                            )}
                            where={where}
                            onAction={onAction}
                        />
                    </div>
                );
            },
        });
    }
    return (
        <div className="min-w-0 max-xl:[&_tbody_tr]:grid max-xl:[&_tbody_tr]:grid-cols-2 max-xl:[&_tbody_tr]:py-2 max-xl:[&_td]:min-w-0 max-xl:[&_td]:py-2 max-xl:[&_td:first-child]:col-span-2 max-xl:[&_td:has(>div:empty)]:hidden max-xl:[&_td:nth-child(4)]:col-span-2 max-xl:[&_thead]:sr-only">
            <DataTable
                label="Guest requests"
                data={requests}
                columns={columns}
                getRowId={(request) => String(request.id)}
                empty={
                    filtered ? (
                        <EmptyState
                            title="No matching requests"
                            description="Try another status or clear the filters."
                        />
                    ) : (
                        <EmptyState
                            title="No guest requests yet"
                            description="New requests for this property will appear here."
                        />
                    )
                }
            />
        </div>
    );
}
