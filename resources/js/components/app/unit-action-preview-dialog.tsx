import { router } from '@inertiajs/react';
import { requestDetailPreview } from '@/hooks/use-detail-preview';
import { useEffect, useState } from 'react';
import {
    checkIn,
    checkInPreview,
} from '@/actions/App/Http/Controllers/FrontDesk/UnitCheckInController';
import {
    checkOut,
    checkOutPreview,
} from '@/actions/App/Http/Controllers/FrontDesk/UnitCheckOutController';
import { Spinner } from '@/components/ui/spinner';
import InputError from '@/components/app/input-error';
import { OfficeField } from '@/components/app/office-field';
import { PropertyMoney } from '@/components/app/property-money';
import { options, type Option } from '@/lib/options';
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

import { LogIn, LogOut } from 'lucide-react';
import {
    RoomCheckSummary,
    type CheckSummary,
    type RoomCheck,
} from '@/features/front-desk/room-check-summary';

type PreviewBody = CheckSummary & {
    refusal?: string | null;
    message?: string | null;
    room?: string | null;
    error?: string | null;
    creditExceeded?: boolean;
    canOverrideCredit?: boolean;
    cardsMissing?: number;
    canCheckInWithoutCard?: boolean;
    needsNationality?: boolean;
    countries?: Option[];
    endedStay?: { arrivingTodayBlocked: string | null } | null;
    fingerprint?: string;
    warnings?: string[];
};

function StayLoading({ arrival }: { arrival: boolean }) {
    return (
        <div className="flex min-h-48 flex-col items-center justify-center gap-3 px-4 text-center">
            <Spinner
                aria-hidden="true"
                className="size-7 text-primary motion-reduce:animate-none"
            />
            <p className="text-sm text-muted-foreground">
                {arrival
                    ? 'Getting everything ready to welcome your guest…'
                    : 'Just a moment while we review the final bill…'}
            </p>
        </div>
    );
}

export function UnitActionPreviewDialog({
    property,
    reservationId,
    unitId,
    reference,
    mode,
    roomContext,
    onClose,
}: {
    property: string;
    reservationId: number;
    unitId: number;
    reference: string;
    mode: 'check_in' | 'check_out';
    roomContext?: RoomCheck;
    onClose: () => void;
}) {
    const [loading, setLoading] = useState(true);
    const [slow, setSlow] = useState(false);
    useEffect(() => {
        if (!loading) return;
        const timer = window.setTimeout(() => setSlow(true), 250);
        return () => window.clearTimeout(timer);
    }, [loading]);
    const [submitting, setSubmitting] = useState(false);
    const [preview, setPreview] = useState<PreviewBody | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [refusal, setRefusal] = useState<string>();
    const [fields, setFields] = useState<Record<string, string | boolean>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const blocked = preview?.creditExceeded && !preview.canOverrideCredit;
    const fieldProps = (name: string) => ({
        value: fields[name] ?? '',
        error: errors[name],
        change: (value: string | boolean) =>
            setFields({ ...fields, [name]: value }),
    });

    const params = { property, reservation: reservationId, unit: unitId };

    useEffect(() => {
        let active = true;
        const args = { property, reservation: reservationId, unit: unitId };
        const route =
            mode === 'check_in' ? checkInPreview(args) : checkOutPreview(args);
        // Skip effects cleaned up immediately by React's development replay.
        queueMicrotask(async () => {
            if (!active) return;
            const { result, errors } = await requestDetailPreview<PreviewBody>(
                route,
                {},
            );
            if (!active) return;
            setPreview(result ?? null);
            setError(result?.error ?? Object.values(errors).join(' '));
            setLoading(false);
        });
        return () => {
            active = false;
        };
    }, [property, reservationId, unitId, mode]);

    function confirm() {
        if (
            submitting ||
            loading ||
            error ||
            !preview ||
            blocked ||
            preview.refusal
        )
            return;
        setSubmitting(true);
        setRefusal(undefined);
        const route = mode === 'check_in' ? checkIn(params) : checkOut(params);
        router.post(
            route.url,
            mode === 'check_in'
                ? fields
                : { expected_fingerprint: preview.fingerprint },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    // ActionRefused redirects back with an error toast, not validation errors.
                    const toast = page.flash.toast as FlashToast | undefined;
                    if (toast?.type === 'error') setRefusal(toast.message);
                    else onClose();
                },
                onError: (errors) => {
                    setErrors(errors);
                    setRefusal(Object.values(errors).join(' '));
                },
                onFinish: () => setSubmitting(false),
            },
        );
    }

    if (loading && !slow) return null;
    return (
        <Dialog open onOpenChange={(open) => !open && !submitting && onClose()}>
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-md">
                {roomContext ? (
                    <DialogHeader
                        icon={mode === 'check_in' ? <LogIn /> : <LogOut />}
                    >
                        <DialogTitle>
                            {mode === 'check_in' ? 'Check in' : 'Check out'} ·
                            Room {preview?.room || roomContext.room}
                        </DialogTitle>
                        <DialogDescription className="flex flex-col gap-x-2 sm:flex-row sm:flex-wrap sm:items-center">
                            <span>{roomContext.type}</span>
                            <span className="tabular-nums sm:border-l sm:border-foreground/20 sm:pl-2">
                                {reference}
                            </span>
                        </DialogDescription>
                    </DialogHeader>
                ) : (
                    <DialogHeader>
                        <DialogTitle>
                            {mode === 'check_in' ? 'Check in' : 'Check out'} ·{' '}
                            {reference}
                        </DialogTitle>
                        <DialogDescription>
                            Review the server check before confirming stay #
                            {unitId}.
                        </DialogDescription>
                    </DialogHeader>
                )}
                <div role="status" className="space-y-2 text-sm">
                    {loading ? (
                        <StayLoading arrival={mode === 'check_in'} />
                    ) : error ? (
                        <InputError role="alert" message={error} />
                    ) : preview?.refusal ? (
                        <InputError role="alert" message={preview.refusal} />
                    ) : roomContext && preview ? (
                        <>
                            <RoomCheckSummary
                                context={roomContext}
                                preview={preview}
                                property={property}
                                arrival={mode === 'check_in'}
                            />
                            {preview.warnings?.map((w, i) => (
                                <p
                                    key={i}
                                    className="text-sm text-amber-700 dark:text-amber-300"
                                >
                                    {w}
                                </p>
                            ))}
                        </>
                    ) : (
                        <div className="space-y-1.5 rounded-lg border bg-muted/40 p-3">
                            <p className="font-medium">
                                {mode === 'check_in' ? 'Check-in' : 'Check-out'}{' '}
                                details
                                {preview?.room ? ' · ' + preview.room : ''}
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
                {!roomContext && preview?.balance && (
                    <p>
                        Balance <PropertyMoney amount={preview.balance} />
                    </p>
                )}
                {preview?.needsNationality && (
                    <OfficeField
                        field={{
                            name: 'nationality_code',
                            label: 'Nationality',
                            options: {
                                '': 'Choose nationality',
                                ...options(preview.countries ?? []),
                            },
                        }}
                        {...fieldProps('nationality_code')}
                    />
                )}
                {!!preview?.cardsMissing &&
                    (preview.canCheckInWithoutCard ? (
                        <OfficeField
                            field={{
                                name: 'without_card',
                                type: 'checkbox',
                                label: 'Check in without missing registration cards',
                            }}
                            {...fieldProps('without_card')}
                        />
                    ) : (
                        <p>
                            Complete the missing registration cards before
                            check-in.
                        </p>
                    ))}
                {preview?.endedStay && (
                    <OfficeField
                        field={{
                            name: 'ended_stay_choice',
                            label: 'Ended stay',
                            options: {
                                '': 'Choose arrival',
                                arrived_last_night: 'Arrived last night',
                                ...(preview.endedStay.arrivingTodayBlocked
                                    ? {}
                                    : { arriving_today: 'Move to today' }),
                            },
                        }}
                        {...fieldProps('ended_stay_choice')}
                    />
                )}
                {fields.ended_stay_choice === 'arrived_last_night' && (
                    <label className="grid gap-2 text-sm">
                        Arrival time
                        <input
                            className="rounded border p-2"
                            type="time"
                            value={String(fields.arrived_at ?? '')}
                            onChange={(e) =>
                                setFields({
                                    ...fields,
                                    arrived_at: e.target.value,
                                })
                            }
                        />
                        <InputError message={errors.arrived_at} />
                    </label>
                )}
                {blocked ? (
                    <p role="alert">
                        Credit limit exceeded. Settle upfront or ask an
                        authorized manager.
                    </p>
                ) : (
                    preview?.creditExceeded && (
                        <OfficeField
                            field={{
                                name: 'credit_override_reason',
                                label: 'Credit limit exceeded · override reason',
                                type: 'textarea',
                                required: true,
                                maxLength: 500,
                            }}
                            {...fieldProps('credit_override_reason')}
                        />
                    )
                )}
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
                            !preview ||
                            !!preview.refusal ||
                            !!blocked ||
                            (!!preview.cardsMissing && !fields.without_card) ||
                            (!!preview.needsNationality &&
                                !fields.nationality_code) ||
                            (!!preview.endedStay &&
                                !fields.ended_stay_choice) ||
                            (fields.ended_stay_choice ===
                                'arrived_last_night' &&
                                !fields.arrived_at) ||
                            !!(
                                preview.creditExceeded &&
                                !String(
                                    fields.credit_override_reason ?? '',
                                ).trim()
                            )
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
