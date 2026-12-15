import { HttpNetworkError, HttpResponseError } from '@inertiajs/core';
import { http, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    checkIn,
    checkInPreview,
} from '@/actions/App/Http/Controllers/FrontDesk/UnitCheckInController';
import {
    checkOut,
    checkOutPreview,
} from '@/actions/App/Http/Controllers/FrontDesk/UnitCheckOutController';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { FlashToast } from '@/types/ui';

type PreviewBody = {
    refusal?: string | null;
    message?: string | null;
    room_label?: string | null;
    balance?: string | null;
    warnings?: string[];
};

export function UnitActionPreviewDialog({
    property,
    reservationId,
    unitId,
    reference,
    mode,
    onClose,
}: {
    property: string;
    reservationId: number;
    unitId: number;
    reference: string;
    mode: 'check_in' | 'check_out';
    onClose: () => void;
}) {
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [preview, setPreview] = useState<PreviewBody | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [refusal, setRefusal] = useState<string>();

    const params = { property, reservation: reservationId, unit: unitId };

    useEffect(() => {
        const route =
            mode === 'check_in'
                ? checkInPreview(params)
                : checkOutPreview(params);
        void http
            .getClient()
            .request({
                ...route,
                data: {},
                headers: { Accept: 'application/json' },
            })
            .then((res) => {
                setPreview(JSON.parse(res.data) as PreviewBody);
            })
            .catch((err: unknown) => {
                if (err instanceof HttpResponseError) {
                    const body = err.response.headers['content-type']?.includes(
                        'application/json',
                    )
                        ? (JSON.parse(err.response.data) as {
                              message?: string;
                              refusal?: string;
                          })
                        : {};
                    setError(
                        body.refusal ??
                            body.message ??
                            `Preview failed (${err.response.status}).`,
                    );
                } else if (err instanceof HttpNetworkError) {
                    setError('Could not load preview.');
                }
            })
            .finally(() => setLoading(false));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [property, reservationId, unitId, mode]);

    function confirm() {
        if (submitting || loading || error || preview?.refusal) return;
        setSubmitting(true);
        setRefusal(undefined);
        const route = mode === 'check_in' ? checkIn(params) : checkOut(params);
        router.post(
            route.url,
            {},
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    // ActionRefused redirects back with an error toast, not validation errors.
                    const toast = page.flash.toast as FlashToast | undefined;
                    if (toast?.type === 'error') setRefusal(toast.message);
                    else onClose();
                },
                onError: (errors) =>
                    setRefusal(Object.values(errors).join(' ')),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <Dialog open onOpenChange={(open) => !open && !submitting && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {mode === 'check_in' ? 'Check in' : 'Check out'} ·{' '}
                        {reference}
                    </DialogTitle>
                    <DialogDescription>
                        Review the server check before confirming stay #{unitId}
                        .
                    </DialogDescription>
                </DialogHeader>
                <div role="status" className="space-y-2 text-sm">
                    {loading ? (
                        <p className="text-muted-foreground">
                            Checking stay readiness…
                        </p>
                    ) : error ? (
                        <InputError role="alert" message={error} />
                    ) : preview?.refusal ? (
                        <InputError role="alert" message={preview.refusal} />
                    ) : (
                        <div className="space-y-1.5 rounded-lg border bg-muted/40 p-3">
                            <p className="font-medium">
                                Ready to{' '}
                                {mode === 'check_in' ? 'check in' : 'check out'}
                                {preview?.room_label
                                    ? ` (${preview.room_label})`
                                    : ''}
                                .
                            </p>
                            {preview?.warnings?.map((w, i) => (
                                <p
                                    key={i}
                                    className="text-xs text-amber-700 dark:text-amber-300"
                                >
                                    {w}
                                </p>
                            ))}
                        </div>
                    )}
                </div>
                <InputError role="alert" message={refusal} />
                <DialogFooter>
                    <Button
                        variant="outline"
                        disabled={submitting}
                        onClick={onClose}
                    >
                        Cancel
                    </Button>
                    <Button
                        disabled={
                            loading ||
                            submitting ||
                            !!error ||
                            !!preview?.refusal
                        }
                        onClick={confirm}
                    >
                        {submitting
                            ? 'Processing…'
                            : mode === 'check_in'
                              ? 'Confirm check-in'
                              : 'Confirm check-out'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
