import { Head, usePage, usePoll } from '@inertiajs/react';
import { History, Plus, SquareKanban } from 'lucide-react';
import { useState } from 'react';
import { OfficeTabs } from '@/components/app/office-tabs';
import type { EnumOption } from '@/components/app/enum-select';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { OpenRequestForm } from '@/features/guest-requests/open-request-form';
import { RequestActionDialog } from '@/features/guest-requests/request-action-dialog';
import { RequestBoard } from '@/features/guest-requests/request-board';
import {
    RequestMetrics,
    type Metrics,
} from '@/features/guest-requests/request-metrics';
import {
    RequestFilters,
    type RequestFilterProps,
} from '@/features/guest-requests/request-filters';
import {
    RequestTable,
    type GuestRequest,
    type RequestAction,
} from '@/features/guest-requests/request-table';
import { usePermissions } from '@/hooks/use-permissions';
import { index } from '@/routes/guest-requests';

type Props = RequestFilterProps & {
    requests: GuestRequest[];
    sources: EnumOption<Exclude<GuestRequest['source'], 'concierge'>>[];
    rooms: EnumOption[];
    staff: { id: number; name: string }[];
    stays: EnumOption[];
    matchedStays?: EnumOption[];
    canManage: boolean;
    canResolve: boolean;
    metrics?: Metrics;
};
type Dialog =
    | { action: 'open' }
    | { action: RequestAction; request: GuestRequest };

export default function GuestRequests({
    requests,
    sources,
    rooms,
    stays,
    matchedStays,
    staff,
    canManage,
    canResolve,
    filters,
    types,
    counts,
    roomFilters,
    assigneeFilters,
    metrics,
}: Props) {
    const {
        url,
        props: { currentProperty, propertyTimeZone, businessDate },
    } = usePage();
    const { can } = usePermissions();
    const query = new URLSearchParams(url.split('?')[1]);
    const fromChat = query.get('new') ?? undefined;
    const [dialog, setDialog] = useState<Dialog | null>(
        fromChat ? { action: 'open' } : null,
    );
    // Housekeeping and the concierge add requests while this page is open.
    usePoll(30_000, { only: ['requests', 'counts'] });
    if (!currentProperty || !propertyTimeZone) return null;
    const property = currentProperty.code;
    const writable = currentProperty.status !== 'pending_approval';
    const manage = writable && canManage && can('guest-requests.manage');
    const resolve = writable && canResolve && can('guest-requests.resolve');
    const allowed = (action: RequestAction) =>
        action === 'start' || action === 'resolve' ? resolve : manage;
    const history = query.get('view') === 'history' || !!filters.status;
    const act = (request: GuestRequest, action: RequestAction) =>
        setDialog({ request, action });

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Guest requests" />
            <PageHeader
                title="Guest requests"
                description="Track service requests and complaints across this property."
                actions={
                    manage && (
                        <Button onClick={() => setDialog({ action: 'open' })}>
                            <Plus aria-hidden /> New request
                        </Button>
                    )
                }
            />
            {metrics && (
                <RequestMetrics metrics={metrics} requests={requests} />
            )}
            <RequestFilters
                property={property}
                counts={counts}
                filters={filters}
                types={types}
                roomFilters={roomFilters}
                assigneeFilters={assigneeFilters}
                showStatuses={history}
                leading={
                    <OfficeTabs
                        variant="segmented"
                        label="Request views"
                        items={[
                            {
                                label: 'Board',
                                icon: SquareKanban,
                                href: index(property),
                                active: !history,
                                count: counts.active,
                                attention: true,
                            },
                            {
                                label: 'History',
                                icon: History,
                                href: index(property, {
                                    query: { view: 'history' },
                                }),
                                active: history,
                            },
                        ]}
                    />
                }
            />
            {history ? (
                <RequestTable
                    requests={requests}
                    types={types}
                    sources={sources}
                    timeZone={propertyTimeZone}
                    filtered={Object.values(filters).some(Boolean)}
                    allowed={allowed}
                    onAction={act}
                />
            ) : (
                <RequestBoard
                    requests={requests}
                    types={types}
                    businessDate={businessDate}
                    allowed={allowed}
                    onAction={act}
                />
            )}
            {manage && dialog?.action === 'open' && (
                <OpenRequestForm
                    property={property}
                    types={types}
                    sources={sources}
                    rooms={rooms}
                    stays={stays}
                    matchedStays={matchedStays}
                    initialStay={fromChat}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog && dialog.action !== 'open' && allowed(dialog.action) && (
                <RequestActionDialog
                    property={property}
                    action={dialog.action}
                    request={dialog.request}
                    staff={staff}
                    onClose={() => setDialog(null)}
                />
            )}
        </div>
    );
}
