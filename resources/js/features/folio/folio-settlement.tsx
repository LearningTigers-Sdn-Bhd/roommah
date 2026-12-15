import { Link } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { PropertyMoney } from '@/components/app/property-money';
import { SubmitEInvoice } from '@/components/app/submit-e-invoice';
import { usePermissions } from '@/hooks/use-permissions';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { show } from '@/routes/finance/city-ledger/invoices';
import { cityLedger } from '@/routes/reservations/folios';
export function FolioSettlement({
    property,
    reservation,
    folio,
    id,
}: {
    property: string;
    reservation: number;
    folio: App.Data.Folio.FolioData;
    id: number;
}) {
    const { can } = usePermissions();
    const { editable } = useSetupAccess('city-ledger.invoice');
    if (folio.arInvoiceId && can('company.view'))
        return (
            <Link
                className="text-sm underline"
                href={show([property, folio.arInvoiceId])}
            >
                City ledger invoice {folio.invoiceNumber}
            </Link>
        );
    if (folio.status === 'closed' && folio.payerCompanyName)
        return (
            <div>
                <SubmitEInvoice
                    number={folio.invoiceNumber ?? folio.name}
                    folio={id}
                />
            </div>
        );
    if (!editable || !folio.canSettle) return null;
    return (
        <section className="flex flex-wrap items-center gap-3 rounded-xl border p-4 text-sm">
            <span>Direct bill · {folio.payerCompanyName}</span>
            <PropertyMoney amount={folio.balance} />
            {folio.creditWarning && <p role="status">{folio.creditWarning}</p>}
            <ActionDialog
                key={id}
                title="Issue city ledger invoice"
                description={
                    'Close ' +
                    folio.name +
                    ' and post the outstanding balance to ' +
                    folio.payerCompanyName +
                    '? ' +
                    (folio.creditWarning ?? '')
                }
                route={cityLedger([property, reservation, id])}
                confirm="Close and issue"
            >
                <PropertyMoney amount={folio.balance} />
            </ActionDialog>
        </section>
    );
}
