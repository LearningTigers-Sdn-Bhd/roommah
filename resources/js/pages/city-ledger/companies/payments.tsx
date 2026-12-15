import { OfficePage } from '@/components/app/office-page';
import { AccountTabs } from '@/features/city-ledger/account-tabs';
import { PaymentList } from '@/features/city-ledger/payment-list';
import { PaymentProofs } from '@/features/city-ledger/payment-proofs';
import { ReceivePayment } from '@/features/city-ledger/receive-payment';
import type { Payments } from '@/features/city-ledger/payment-types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { show } from '@/routes/finance/city-ledger/companies';
export default function CompanyPayments(props: Payments) {
    const { propertyCode: property, editable } = useSetupAccess(
        'city-ledger.payment',
    );
    const { company, methods } = props;
    return (
        <OfficePage
            title={'Payments · ' + company.name}
            parent={{ title: 'Company', href: show([property, company.id]) }}
            description="Receive payments, allocate credit and review bank slips."
            actions={
                editable &&
                (methods.length ? (
                    <ReceivePayment
                        company={company}
                        methods={methods}
                        property={property}
                    />
                ) : (
                    <p>Configure an active payment method first.</p>
                ))
            }
        >
            <AccountTabs company={company.id} />
            <PaymentList {...props} />
            <h2 className="font-semibold">Payment proofs</h2>
            <PaymentProofs slips={props.slips} methods={methods} />
        </OfficePage>
    );
}
