import { router } from '@inertiajs/react';
import {
    ArrowLeftRight,
    CreditCard,
    FileText,
    Lock,
    Percent,
    Plus,
    RotateCcw,
    Unlock,
} from 'lucide-react';
import {
    close,
    invoice,
    reopen,
} from '@/actions/App/Http/Controllers/Reservations/ReservationFolioLifecycleController';
import { retryOnlineRefund } from '@/actions/App/Http/Controllers/Reservations/ReservationPaymentController';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';

export type FolioToolbarAction =
    | 'charge'
    | 'payment'
    | 'discount'
    | 'move'
    | 'refund_credit';

export function FolioSummary({
    property,
    reservationId,
    folio,
    currency,
    decimals,
    writable,
    canRecordPayment,
    canRefund,
    onAction,
}: {
    property: string;
    reservationId: number;
    folio: App.Data.Folio.FolioData;
    currency: string;
    decimals: number;
    writable: boolean;
    canRecordPayment: boolean;
    canRefund: boolean;
    onAction: (action: FolioToolbarAction) => void;
}) {
    const folioId = Number(folio.key);
    const hasNumericId = Number.isInteger(folioId) && folioId > 0;
    const isOpen = folio.status === 'open';
    const hasCredit = folio.balance !== null && folio.balance.startsWith('-');
    const params = { property, reservation: reservationId, folio: folioId };

    return (
        <Card className="min-w-0 gap-4 p-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="text-base font-semibold">
                            {folio.name}
                            {folio.number && ` · ${folio.number}`}
                        </h2>
                        {folio.statusLabel && (
                            <StatusBadge
                                tone={
                                    isOpen
                                        ? 'success'
                                        : folio.status === 'void'
                                          ? 'danger'
                                          : 'neutral'
                                }
                            >
                                {folio.statusLabel}
                            </StatusBadge>
                        )}
                        {folio.invoiceNumber && (
                            <span className="rounded bg-muted px-2 py-0.5 text-xs font-medium">
                                Invoice {folio.invoiceNumber}
                            </span>
                        )}
                    </div>
                    {folio.payerCompanyName && (
                        <p className="text-muted-foreground">
                            Payer: {folio.payerCompanyName}
                        </p>
                    )}
                </div>

                <dl className="flex flex-wrap gap-6 text-right">
                    {folio.balance !== null && (
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Posted balance
                            </dt>
                            <dd className="text-lg font-semibold">
                                <MoneyText
                                    amount={folio.balance}
                                    currency={currency}
                                    decimals={decimals}
                                />
                            </dd>
                        </div>
                    )}
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Scheduled
                        </dt>
                        <dd className="font-medium">
                            <MoneyText
                                amount={folio.scheduledTotal}
                                currency={currency}
                                decimals={decimals}
                            />
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Projected total
                        </dt>
                        <dd className="font-medium">
                            <MoneyText
                                amount={folio.projectedTotal}
                                currency={currency}
                                decimals={decimals}
                            />
                        </dd>
                    </div>
                </dl>
            </div>

            {folio.projectionIncomplete && (
                <div
                    role="status"
                    className="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-xs"
                >
                    <p className="font-semibold">Projection incomplete</p>
                    {folio.projectionProblems.map((p, i) => (
                        <p key={i}>{p.message}</p>
                    ))}
                </div>
            )}

            {folio.collectedTaxNote && (
                <p role="status" className="text-xs text-muted-foreground">
                    {folio.collectedTaxNote.message}
                </p>
            )}

            {folio.onlineRefunds.length > 0 && (
                <div className="space-y-2 rounded-lg border p-3">
                    <p className="text-xs font-semibold">Online refunds</p>
                    {folio.onlineRefunds.map((refund) => (
                        <div
                            key={refund.id}
                            className="flex flex-wrap items-center justify-between gap-2 text-xs"
                        >
                            <span>
                                <MoneyText
                                    amount={refund.amount}
                                    currency={currency}
                                    decimals={decimals}
                                />{' '}
                                · {refund.statusLabel}
                                {refund.reason && ` (${refund.reason})`}
                            </span>
                            {writable && refund.canRetry && hasNumericId && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            retryOnlineRefund.url({
                                                ...params,
                                                gatewayRefund: refund.id,
                                            }),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <RotateCcw />
                                    Retry refund
                                </Button>
                            )}
                        </div>
                    ))}
                </div>
            )}

            <div className="flex flex-wrap gap-2 border-t pt-3">
                {writable && folio.canPostCharge && (
                    <Button size="sm" onClick={() => onAction('charge')}>
                        <Plus />
                        Post charge
                    </Button>
                )}
                {writable &&
                    canRecordPayment &&
                    (isOpen || folio.paymentUnitId !== null) && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => onAction('payment')}
                        >
                            <CreditCard />
                            Record payment
                        </Button>
                    )}
                {writable && folio.canApplyDiscount && hasNumericId && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => onAction('discount')}
                    >
                        <Percent />
                        Apply discount
                    </Button>
                )}
                {writable && folio.canMoveCharges && hasNumericId && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => onAction('move')}
                    >
                        <ArrowLeftRight />
                        Move charges
                    </Button>
                )}
                {writable &&
                    canRefund &&
                    isOpen &&
                    hasCredit &&
                    hasNumericId && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => onAction('refund_credit')}
                        >
                            Refund credit
                        </Button>
                    )}
                {writable && folio.canClose && hasNumericId && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            router.post(
                                close.url(params),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <Lock />
                        Close folio
                    </Button>
                )}
                {writable && folio.canReopen && hasNumericId && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            router.post(
                                reopen.url(params),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <Unlock />
                        Reopen folio
                    </Button>
                )}
                {folio.canPrintInvoice && hasNumericId && (
                    <Button asChild size="sm" variant="outline">
                        <a
                            href={invoice.url(params)}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <FileText />
                            Invoice PDF
                        </a>
                    </Button>
                )}
            </div>
        </Card>
    );
}
