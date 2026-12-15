import type { FormDataConvertible } from '@inertiajs/core';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { store } from '@/actions/App/Http/Controllers/FrontDesk/GroupCheckOutController';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { ReservationNav } from '@/components/app/reservation-nav';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { CheckOutResult } from '@/features/reservations/check-out-result';
import { CheckOutRow } from '@/features/reservations/check-out-row';
import type {
    CheckOutPreviewData,
    CheckOutResultData,
    CheckOutRowSelection,
} from '@/features/reservations/check-out-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    checkOut: {
        reservation_id: number;
        reference: string;
        currency: string;
        preview: CheckOutPreviewData;
        result: CheckOutResultData | null;
        reservation_url: string;
    };
    canWaiveFees: boolean;
    canPrintReceipts: boolean;
};

function makeKey(unitId: number): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : `co-${unitId}-${Date.now()}`;
}

export default function CheckOut({ checkOut, canPrintReceipts }: Props) {
    const { currentProperty, supportAccess, currencyDecimals } =
        usePage().props;
    const { can } = usePermissions();
    const { preview } = checkOut;

    const [selections, setSelections] = useState<
        Record<number, CheckOutRowSelection>
    >(() =>
        Object.fromEntries(
            preview.rows.map((row) => [
                row.unit_id,
                {
                    selected: row.ticked && row.selectable,
                    choice: row.default_choice ?? row.choices[0] ?? 'none',
                    paymentMethodId: String(
                        row.default_method_id ??
                            preview.payment_methods[0]?.id ??
                            '',
                    ),
                    reference: '',
                    idempotencyKey: makeKey(row.unit_id),
                },
            ]),
        ),
    );
    const [settleMaster, setSettleMaster] = useState(false);
    const form = useForm({});

    if (
        !currentProperty ||
        currencyDecimals === null ||
        !can('front-desk.check-out')
    ) {
        return null;
    }

    const writable =
        !supportAccess && currentProperty.status !== 'pending_approval';
    const selectedRows = preview.rows.filter(
        (row) => selections[row.unit_id]?.selected,
    );

    function submitCheckOut() {
        if (!writable || form.processing || selectedRows.length === 0) return;
        const rows = selectedRows.map((row) => {
            const sel = selections[row.unit_id];
            const entry: Record<string, FormDataConvertible> = {
                unit_id: row.unit_id,
            };
            if (sel.choice === 'collect' && Number(row.collect_amount) > 0) {
                entry.collect = {
                    payment_method_id: Number(sel.paymentMethodId),
                    amount: row.collect_amount,
                    reference: sel.reference || null,
                    idempotency_key: sel.idempotencyKey,
                };
            } else if (
                sel.choice === 'refund' &&
                Number(row.refund_amount) > 0
            ) {
                entry.refund_amount = row.refund_amount;
                entry.refund_key = sel.idempotencyKey;
            } else if (sel.choice === 'add_to_master') {
                entry.add_to_master = true;
                if (Number(row.refund_on_move) > 0) {
                    entry.move_refund_key = sel.idempotencyKey;
                }
            }
            return entry;
        });

        router.post(
            store.url({
                property: currentProperty!.code,
                reservation: checkOut.reservation_id,
            }),
            { rows, settle_master: settleMaster },
            { preserveScroll: true },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Check-out · ${checkOut.reference}`} />
            <PageHeader
                title="Group check-out"
                description={`Reservation ${checkOut.reference}`}
            />
            <ReservationNav reservation={checkOut.reservation_id} />

            {checkOut.result && (
                <CheckOutResult
                    property={currentProperty.code}
                    reservationId={checkOut.reservation_id}
                    result={checkOut.result}
                    currency={checkOut.currency}
                    decimals={currencyDecimals}
                    canPrintReceipts={canPrintReceipts}
                />
            )}

            {preview.error && (
                <InputError role="alert" message={preview.error} />
            )}

            {preview.rows.length === 0 ? (
                <EmptyState
                    title="No rooms ready for check-out"
                    description="All rooms on this reservation are already checked out, cancelled, or not yet checked in."
                />
            ) : (
                <>
                    <Card className="min-w-0 overflow-hidden p-0">
                        <ul
                            className="divide-y"
                            aria-label="Rooms for check-out"
                        >
                            {preview.rows.map((row) => (
                                <CheckOutRow
                                    key={row.unit_id}
                                    row={row}
                                    selection={selections[row.unit_id]}
                                    methods={preview.payment_methods}
                                    currency={checkOut.currency}
                                    decimals={currencyDecimals}
                                    onePayment={false}
                                    onChange={(next) =>
                                        setSelections((prev) => ({
                                            ...prev,
                                            [row.unit_id]: {
                                                ...prev[row.unit_id],
                                                ...next,
                                            },
                                        }))
                                    }
                                />
                            ))}
                        </ul>
                    </Card>

                    <Card className="min-w-0 gap-4 p-4 text-sm">
                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <div className="space-y-1">
                                <p className="font-semibold">
                                    Summary ({selectedRows.length} selected)
                                </p>
                                <p className="text-muted-foreground">
                                    Collect:{' '}
                                    <MoneyText
                                        amount={preview.summary.collect_total}
                                        currency={checkOut.currency}
                                        decimals={currencyDecimals}
                                    />{' '}
                                    · Refund:{' '}
                                    <MoneyText
                                        amount={preview.summary.refund_total}
                                        currency={checkOut.currency}
                                        decimals={currencyDecimals}
                                    />
                                </p>
                            </div>
                            {preview.master?.can_settle_to_city_ledger && (
                                <Label
                                    htmlFor="settle_master"
                                    className="flex items-center gap-2 font-normal"
                                >
                                    <Checkbox
                                        id="settle_master"
                                        checked={settleMaster}
                                        onCheckedChange={(checked) =>
                                            setSettleMaster(checked === true)
                                        }
                                    />
                                    Settle master folio to city ledger
                                </Label>
                            )}
                            <Button
                                type="button"
                                disabled={
                                    !writable ||
                                    form.processing ||
                                    selectedRows.length === 0
                                }
                                onClick={submitCheckOut}
                            >
                                Check out selected ({selectedRows.length})
                            </Button>
                        </div>
                    </Card>
                </>
            )}
        </div>
    );
}
