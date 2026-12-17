import { usePage } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { usePermissions } from '@/hooks/use-permissions';
import { store as sendFolio } from '@/routes/finance/e-invoices/folios';
import { store as sendInvoice } from '@/routes/finance/e-invoices/city-ledger';
export function SubmitEInvoice({
    number,
    folio,
    arInvoice,
    retry = false,
}: { number: string; retry?: boolean } & (
    | { folio: number; arInvoice?: never }
    | { arInvoice: number; folio?: never }
)) {
    const { propertyCode: property, editable } =
        useSetupAccess('einvoice.manage');
    const { can } = usePermissions();
    const { propertyFeatures } = usePage().props;
    if (!propertyFeatures?.eInvoicing || !editable || !can('einvoice.view'))
        return null;
    return (
        <ActionDialog
            title={retry ? 'Retry invalid submission' : 'Submit e-invoice'}
            description={
                'Send ' +
                number +
                ' to the configured LHDN environment? Check the buyer and supplier details first. If a previous answer is uncertain, reconcile it instead.'
            }
            confirm="Send to LHDN"
            route={
                folio !== undefined
                    ? sendFolio({ property, folio })
                    : sendInvoice({ property, arInvoice })
            }
        />
    );
}
