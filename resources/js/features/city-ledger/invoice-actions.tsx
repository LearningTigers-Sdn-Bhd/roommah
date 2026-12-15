import { usePage } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { SubmitEInvoice } from '@/components/app/submit-e-invoice';
import { Button } from '@/components/ui/button';
import type { InvoiceProps } from '@/features/city-ledger/invoice-types';
import { usePermissions } from '@/hooks/use-permissions';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { voidInvoiceAndReopen } from '@/routes/events/folios';
import {
    pdf,
    voidMethod,
    voidAndReopen,
} from '@/routes/finance/city-ledger/invoices';
import { store } from '@/routes/finance/city-ledger/invoices/credit-notes';
export function InvoiceActions({
    invoice: i,
    canVoidInvoice,
    canVoidCreditNote,
    canCreditNote,
    openCreditDialog,
}: InvoiceProps) {
    const { editable, propertyCode: property } = useSetupAccess('company.view');
    const { can } = usePermissions();
    const { propertyFeatures } = usePage().props;
    const args = { property, invoice: i.id };
    const isInvoice = i.type === 'invoice';
    const reopen =
        i.eventId && i.folioId
            ? propertyFeatures?.facilities && can('folio.reopen')
                ? voidInvoiceAndReopen([property, i.eventId, i.folioId])
                : null
            : voidAndReopen(args);
    return (
        <div className="flex flex-wrap gap-2">
            <Button asChild size="sm" variant="outline">
                <a href={pdf.url(args)}>Download PDF</a>
            </Button>
            {editable && canCreditNote && i.canCreditNote && (
                <ActionDialog
                    title="Issue credit note"
                    description={
                        'Reduce the outstanding amount on ' +
                        i.number +
                        ' with a linked credit note. The folio stays closed.'
                    }
                    route={store(args)}
                    initiallyOpen={openCreditDialog}
                    fields={[
                        {
                            name: 'amount',
                            type: 'money',
                            label: 'Credit amount',
                            required: true,
                        },
                        {
                            name: 'reason',
                            label: 'Reason',
                            type: 'textarea',
                            maxLength: 500,
                            required: true,
                        },
                    ]}
                />
            )}{' '}
            {editable &&
                i.canVoid &&
                (isInvoice ? canVoidInvoice : canVoidCreditNote) && (
                    <ActionDialog
                        title="Void document"
                        description={
                            'Void ' +
                            i.number +
                            '? This does not reopen a folio.'
                        }
                        route={voidMethod(args)}
                    />
                )}
            {editable && canVoidInvoice && i.canReopen && reopen && (
                <ActionDialog
                    title="Void and reopen"
                    description={
                        'Void ' +
                        i.number +
                        ', reverse its settlement and reopen the folio?'
                    }
                    route={reopen}
                />
            )}
            {isInvoice && i.status !== 'void' && i.folioId && (
                <SubmitEInvoice number={i.number} arInvoice={i.id} />
            )}
        </div>
    );
}
