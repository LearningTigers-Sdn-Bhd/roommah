import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { SubmitEInvoice } from '@/components/app/submit-e-invoice';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { ReservationNav } from '@/components/app/reservation-nav';
import { ApplyDiscountDialog } from '@/features/folio/apply-discount-dialog';
import {
    FolioLinesTable,
    type FolioRowAction,
} from '@/features/folio/folio-lines-table';
import { FolioRail } from '@/features/folio/folio-rail';
import {
    FolioSummary,
    type FolioToolbarAction,
} from '@/features/folio/folio-summary';
import { MoveChargesDialog } from '@/features/folio/move-charges-dialog';
import { PostChargeDialog } from '@/features/folio/post-charge-dialog';
import { RecordPaymentDialog } from '@/features/folio/record-payment-dialog';
import { RefundDialog } from '@/features/folio/refund-dialog';
import { SplitLineDialog } from '@/features/folio/split-line-dialog';
import { VoidPaymentDialog } from '@/features/folio/void-payment-dialog';
import { usePermissions } from '@/hooks/use-permissions';

type DialogState = { mode: FolioToolbarAction } | FolioRowAction;

export default function Folio({
    reservationId,
    reservationReference,
    currency,
    folios,
    folio,
    chargeItems,
    discounts,
    canManageRouting,
    paymentMethods,
    paymentPurposes,
}: App.Data.Folio.FolioTabData) {
    const {
        currentProperty,
        supportAccess,
        businessDate,
        currencyDecimals,
        errors,
    } = usePage().props;
    const { can } = usePermissions();
    const [dialog, setDialog] = useState<DialogState | null>(null);
    const close = () => setDialog(null);

    if (
        !currentProperty ||
        !businessDate ||
        currencyDecimals === null ||
        !can('reservations.view')
    ) {
        return null;
    }

    const property = currentProperty.code;
    const writable =
        !supportAccess && currentProperty.status !== 'pending_approval';
    const numericFolioId =
        folio && Number.isInteger(Number(folio.key)) && Number(folio.key) > 0
            ? Number(folio.key)
            : null;
    const pageErrors = Object.values(
        (errors as Record<string, string | undefined>) ?? {},
    ).filter((v): v is string => typeof v === 'string');

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Folio · ${reservationReference}`} />
            <PageHeader
                title="Guest folio"
                description={`Reservation ${reservationReference}`}
            />
            <ReservationNav reservation={reservationId} />

            {pageErrors.length > 0 && (
                <div className="space-y-1">
                    {pageErrors.map((msg, idx) => (
                        <InputError key={idx} role="alert" message={msg} />
                    ))}
                </div>
            )}

            <FolioRail
                property={property}
                reservationId={reservationId}
                folios={folios}
                activeKey={folio?.key ?? null}
                currency={currency}
                decimals={currencyDecimals}
            />

            {!folio ? (
                <EmptyState
                    title="No folio yet"
                    description="A folio is created automatically when a charge or payment is posted."
                />
            ) : (
                <>
                    <FolioSummary
                        property={property}
                        reservationId={reservationId}
                        folio={folio}
                        currency={currency}
                        decimals={currencyDecimals}
                        writable={writable}
                        canRecordPayment={can('payment.record')}
                        canRefund={can('payment.refund')}
                        onAction={(mode) => setDialog({ mode })}
                    />
                    {numericFolioId &&
                        folio.status === 'closed' &&
                        folio.payerCompanyName && (
                            <SubmitEInvoice
                                folio={numericFolioId}
                                number={folio.invoiceNumber ?? folio.name}
                            />
                        )}
                    <FolioLinesTable
                        property={property}
                        reservationId={reservationId}
                        folioId={numericFolioId}
                        rows={folio.rows}
                        currency={currency}
                        decimals={currencyDecimals}
                        writable={writable}
                        canTransfer={canManageRouting && can('folio.transfer')}
                        onRowAction={setDialog}
                    />
                </>
            )}

            {writable && folio && dialog?.mode === 'charge' && (
                <PostChargeDialog
                    property={property}
                    reservationId={reservationId}
                    folio={folio}
                    chargeItems={chargeItems}
                    currency={currency}
                    decimals={currencyDecimals}
                    businessDate={businessDate}
                    onClose={close}
                />
            )}
            {writable && folio && dialog?.mode === 'payment' && (
                <RecordPaymentDialog
                    property={property}
                    reservationId={reservationId}
                    folio={folio}
                    paymentMethods={paymentMethods}
                    paymentPurposes={paymentPurposes}
                    currency={currency}
                    decimals={currencyDecimals}
                    businessDate={businessDate}
                    onClose={close}
                />
            )}
            {writable &&
                folio &&
                numericFolioId !== null &&
                dialog?.mode === 'discount' && (
                    <ApplyDiscountDialog
                        property={property}
                        reservationId={reservationId}
                        folioId={numericFolioId}
                        discounts={discounts}
                        currency={currency}
                        decimals={currencyDecimals}
                        onClose={close}
                    />
                )}
            {writable &&
                folio &&
                numericFolioId !== null &&
                dialog?.mode === 'move' && (
                    <MoveChargesDialog
                        property={property}
                        reservationId={reservationId}
                        currentFolioId={numericFolioId}
                        rows={folio.rows}
                        folios={folios}
                        currency={currency}
                        decimals={currencyDecimals}
                        onClose={close}
                    />
                )}
            {writable &&
                folio &&
                numericFolioId !== null &&
                dialog?.mode === 'split' && (
                    <SplitLineDialog
                        property={property}
                        reservationId={reservationId}
                        folioId={numericFolioId}
                        row={dialog.row}
                        folios={folios}
                        currency={currency}
                        decimals={currencyDecimals}
                        onClose={close}
                    />
                )}
            {writable &&
                folio &&
                numericFolioId !== null &&
                (dialog?.mode === 'refund' ||
                    dialog?.mode === 'refund_credit') && (
                    <RefundDialog
                        property={property}
                        reservationId={reservationId}
                        folioId={numericFolioId}
                        paymentRow={
                            dialog.mode === 'refund' ? dialog.row : undefined
                        }
                        creditAmount={
                            dialog.mode === 'refund_credit'
                                ? (folio.balance ?? undefined)
                                : undefined
                        }
                        paymentMethods={paymentMethods}
                        currency={currency}
                        decimals={currencyDecimals}
                        onClose={close}
                    />
                )}
            {writable &&
                folio &&
                numericFolioId !== null &&
                dialog?.mode === 'void' && (
                    <VoidPaymentDialog
                        property={property}
                        reservationId={reservationId}
                        folioId={numericFolioId}
                        paymentRow={dialog.row}
                        onClose={close}
                    />
                )}
        </div>
    );
}
