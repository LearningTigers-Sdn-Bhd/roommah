import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { EnumOption } from '@/components/app/enum-select';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { OpenRequestForm } from '@/features/guest-requests/open-request-form';
import { RequestActionDialog } from '@/features/guest-requests/request-action-dialog';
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

type Props = RequestFilterProps & {
    requests: GuestRequest[];
    sources: EnumOption<Exclude<GuestRequest['source'], 'concierge'>>[];
    rooms: EnumOption[];
    staff: { id: number; name: string }[];
    stays: EnumOption[];
    matchedStays?: EnumOption[];
    canManage: boolean;
    canResolve: boolean;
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
}: Props) {
    const { currentProperty, propertyTimeZone, supportAccess } =
        usePage().props;
    const { can } = usePermissions();
    const [dialog, setDialog] = useState<Dialog | null>(null);
    if (!currentProperty || !propertyTimeZone) return null;
    const property = currentProperty.code;
    const writable =
        !supportAccess && currentProperty.status !== 'pending_approval';
    const manage = writable && canManage && can('guest-requests.manage');
    const resolve = writable && canResolve && can('guest-requests.resolve');
    const allowed = (action: RequestAction) =>
        action === 'start' || action === 'resolve' ? resolve : manage;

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
            <RequestFilters
                property={property}
                counts={counts}
                filters={filters}
                types={types}
                roomFilters={roomFilters}
                assigneeFilters={assigneeFilters}
            />
            <RequestTable
                requests={requests}
                types={types}
                sources={sources}
                timeZone={propertyTimeZone}
                filtered={Object.values(filters).some(Boolean)}
                allowed={allowed}
                onAction={(request, action) => setDialog({ request, action })}
            />
            {manage && dialog?.action === 'open' && (
                <OpenRequestForm
                    property={property}
                    types={types}
                    sources={sources}
                    rooms={rooms}
                    stays={stays}
                    matchedStays={matchedStays}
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
