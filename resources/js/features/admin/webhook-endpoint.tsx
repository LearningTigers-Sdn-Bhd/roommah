import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Switch } from '@/components/ui/switch';
import { destroy } from '@/routes/admin/webhooks';
import { update } from '@/routes/admin/webhooks/active';

export type Endpoint = {
    id: number;
    name: string;
    url: string;
    isActive: boolean;
    disabledReason: string | null;
    failingSince: string | null;
    propertyName: string;
    events: string[];
};

export const endpointWarning = (endpoint: Endpoint) =>
    endpoint.disabledReason ??
    (endpoint.failingSince ? 'Recent deliveries are failing.' : null);

export function EndpointSwitch({
    endpoint,
    locked,
}: {
    endpoint: Endpoint;
    locked: boolean;
}) {
    const [busy, setBusy] = useState(false);

    return (
        <Switch
            checked={endpoint.isActive}
            disabled={busy || locked}
            aria-label={`Send events to ${endpoint.name}`}
            onCheckedChange={(active) =>
                router.put(
                    update.url(endpoint.id),
                    { is_active: active },
                    {
                        preserveScroll: true,
                        onStart: () => setBusy(true),
                        onFinish: () => setBusy(false),
                    },
                )
            }
        />
    );
}

export function DeleteEndpointDialog({
    endpoint,
    onClose,
}: {
    endpoint: Endpoint | null;
    onClose: () => void;
}) {
    return (
        <AlertDialog
            open={endpoint !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Delete {endpoint?.name}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        Events stop going to this URL. This cannot be undone.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction
                        variant="destructive"
                        onClick={() =>
                            endpoint &&
                            router.delete(destroy.url(endpoint.id), {
                                preserveScroll: true,
                            })
                        }
                    >
                        Delete endpoint
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
