import { ActionDialog } from '@/components/app/action-dialog';
import { SubmitEInvoice } from '@/components/app/submit-e-invoice';
import type { Detail } from '@/features/finance/e-invoices/types';
import { cancel, refresh } from '@/routes/finance/e-invoices';
import { store } from '@/routes/finance/e-invoices/credit-notes';
export function SubmissionActions({
    submission: s,
    property,
}: {
    submission: Detail;
    property: string;
}) {
    const args = { property, submission: s.id };
    if (s.status === 'pending' || s.status === 'submitted')
        return (
            <div>
                <ActionDialog
                    title="Check status"
                    description="Reconcile this document with LHDN without resending it."
                    route={refresh(args)}
                />
            </div>
        );
    if (s.status === 'invalid')
        return (
            <div className="grid justify-items-start gap-3">
                <p>
                    Correct the reported problem before retrying. Review any
                    newer submissions first.
                </p>
                {s.scope === 'folio' && s.folio_id && (
                    <SubmitEInvoice
                        number={s.document_number}
                        folio={s.folio_id}
                        retry
                    />
                )}
                {s.scope === 'city_ledger' && s.ar_invoice_id && (
                    <SubmitEInvoice
                        number={s.document_number}
                        arInvoice={s.ar_invoice_id}
                        retry
                    />
                )}
                {s.scope === 'monthly' && (
                    <p>
                        Choose the same month under Monthly summary on the
                        submissions page.
                    </p>
                )}
            </div>
        );
    if (s.status !== 'valid') return null;
    return (
        <div className="flex flex-wrap gap-2">
            <ActionDialog
                title="Cancel e-invoice"
                description={
                    'Cancel ' +
                    s.document_number +
                    ' with LHDN? Only available within 72 hours of validation, with no live credit notes.'
                }
                route={cancel(args)}
                fields={[
                    {
                        name: 'reason',
                        label: 'Cancellation reason',
                        required: true,
                        maxLength: 300,
                        type: 'textarea',
                    },
                ]}
            />
            {s.scope === 'folio' && (
                <ActionDialog
                    title="Issue credit or refund note"
                    description={
                        'Report a reduction against ' +
                        s.document_number +
                        ' to LHDN. This does not pay a refund.'
                    }
                    route={store(args)}
                    fields={[
                        {
                            name: 'amount',
                            label: 'Amount',
                            type: 'money',
                            required: true,
                        },
                        {
                            name: 'refund',
                            type: 'checkbox',
                            label: 'Refund note instead of a credit note',
                        },
                    ]}
                    confirm="Issue note"
                />
            )}
        </div>
    );
}
