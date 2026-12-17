import { router } from '@inertiajs/react';
import { Copy, RotateCcw } from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { DeliveryStatusBadge } from '@/features/admin/delivery-status';
import type { DeliveryStatus } from '@/features/admin/delivery-status';
import { useClipboard } from '@/hooks/use-clipboard';
import { retry } from '@/routes/admin/webhooks/deliveries';

export type DeliveryDetail = {
    id: number;
    event: string;
    eventId: string;
    isTest: boolean;
    status: DeliveryStatus;
    url: string;
    endpointName: string;
    createdAt: string | null;
    error: string | null;
    payload: Record<string, unknown>;
    tries: {
        attempt: number;
        responseStatus: number | null;
        error: string | null;
        durationMs: number;
        attemptedAt: string;
    }[];
};

export function WebhookDeliveryDialog({
    delivery,
    locked,
    onClose,
}: {
    delivery: DeliveryDetail | null;
    locked: boolean;
    onClose: () => void;
}) {
    const [copied, copy] = useClipboard();
    const json = JSON.stringify(delivery?.payload, null, 2);

    return (
        <Dialog
            open={delivery !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
                {delivery && (
                    <>
                        <DialogHeader>
                            <DialogTitle className="flex flex-wrap items-center gap-2 pr-6">
                                {delivery.event}
                                <DeliveryStatusBadge status={delivery.status} />
                            </DialogTitle>
                            <DialogDescription>
                                {delivery.endpointName}
                                {delivery.isTest && ' · Test event'}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid min-w-0 gap-5 text-sm">
                            <dl className="grid grid-cols-[7rem_1fr] gap-2">
                                <dt className="text-muted-foreground">
                                    Event id
                                </dt>
                                <dd className="min-w-0 font-mono text-xs break-all">
                                    {delivery.eventId}
                                </dd>
                                <dt className="text-muted-foreground">URL</dt>
                                <dd className="min-w-0 font-mono text-xs break-all">
                                    {delivery.url}
                                </dd>
                                <dt className="text-muted-foreground">
                                    Created
                                </dt>
                                <dd>
                                    {delivery.createdAt && (
                                        <DateText value={delivery.createdAt} />
                                    )}
                                </dd>
                                {delivery.error && (
                                    <>
                                        <dt className="text-muted-foreground">
                                            Last error
                                        </dt>
                                        <dd className="text-destructive">
                                            {delivery.error}
                                        </dd>
                                    </>
                                )}
                            </dl>
                            <section className="grid gap-2">
                                <h3 className="font-medium">
                                    Tries ({delivery.tries.length})
                                </h3>
                                {delivery.tries.length === 0 ? (
                                    <p className="text-muted-foreground">
                                        Not tried yet.
                                    </p>
                                ) : (
                                    <ul className="divide-y rounded-lg border">
                                        {delivery.tries.map((attempt) => (
                                            <li
                                                key={attempt.attempt}
                                                className="flex flex-wrap justify-between gap-2 px-3 py-2"
                                            >
                                                <span>
                                                    #{attempt.attempt}
                                                    {attempt.responseStatus !==
                                                        null &&
                                                        ` · HTTP ${attempt.responseStatus}`}
                                                    {` · ${attempt.durationMs} ms`}
                                                </span>
                                                <DateText
                                                    value={attempt.attemptedAt}
                                                />
                                                {attempt.error && (
                                                    <p className="w-full text-xs text-destructive">
                                                        {attempt.error}
                                                    </p>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                            <section className="grid min-w-0 gap-2">
                                <div className="flex items-center justify-between gap-2">
                                    <h3 className="font-medium">Payload</h3>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => void copy(json)}
                                    >
                                        <Copy />
                                        {copied === json
                                            ? 'Copied'
                                            : 'Copy JSON'}
                                    </Button>
                                </div>
                                <pre className="overflow-auto rounded-lg border bg-muted/40 p-3 text-xs">
                                    {json}
                                </pre>
                            </section>
                        </div>
                        {!locked &&
                            (delivery.status === 'failed' ||
                                delivery.status === 'refused') && (
                                <DialogFooter>
                                    <Button
                                        onClick={() =>
                                            router.post(
                                                retry.url(delivery.id),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <RotateCcw />
                                        Retry now
                                    </Button>
                                </DialogFooter>
                            )}
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
