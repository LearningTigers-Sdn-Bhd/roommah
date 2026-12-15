import { Link } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { RecordDetails } from '@/components/app/record-details';
import { PropertyMoney } from '@/components/app/property-money';
import { CompanyActions } from '@/features/city-ledger/company-actions';
import { AccountTabs } from '@/features/city-ledger/account-tabs';
import { CompanyRates } from '@/features/city-ledger/company-rates';
import type { CompanyDetail } from '@/features/city-ledger/company-types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { index } from '@/routes/finance/city-ledger/companies';
export default function Show(props: CompanyDetail) {
    const { company: c, exposure: e } = props;
    const { propertyCode: property } = useSetupAccess('company.view');
    return (
        <OfficePage
            title={c.name}
            description={[c.statusLabel, c.typeLabel, c.marketLabel]
                .filter(Boolean)
                .join(' · ')}
            parent={{ title: 'Companies', href: index(property) }}
            actions={
                <CompanyActions
                    key={JSON.stringify(c)}
                    choices={props}
                    company={c}
                    expired={props.invitationExpired}
                />
            }
        >
            <Link className="text-sm underline" href={index(property)}>
                All companies
            </Link>
            <AccountTabs company={c.id} />
            <RecordDetails
                items={{
                    'Open receivables': <PropertyMoney amount={e.openAr} />,
                    'Open folios': <PropertyMoney amount={e.openFolios} />,
                    Exposure: <PropertyMoney amount={e.exposure} />,
                    'Credit limit': e.limit ? (
                        <PropertyMoney amount={e.limit} />
                    ) : (
                        'No limit'
                    ),
                    Headroom: <PropertyMoney amount={e.headroom} />,
                    'Payment terms (days)': c.paymentTermsDays ?? 'Default',
                    'Direct billing': c.directBillEnabled ? 'Enabled' : 'Off',
                    'Pays collected taxes': c.paysCollectedTaxes ? 'Yes' : 'No',
                    'Payment reminders': c.paymentScheduleEnabled
                        ? 'Enabled'
                        : 'Off',
                    'Deposit (%)': c.agentDepositPercent ?? 'Default',
                    'Deposit hours': c.agentDepositHours ?? 'Default',
                    'Full payment (days before arrival)':
                        c.agentFullPaymentDays ?? 'Default',
                }}
            />
            <h2 className="font-semibold">Contacts and billing</h2>
            <RecordDetails
                items={{
                    Email: c.contactEmail,
                    Phone: c.contactPhone,
                    'Portal login': c.portalEmail,
                    Invitation: props.invitationExpired
                        ? 'Expired'
                        : props.portalStatus,
                    'Cancellation cutoff (days)': c.portalCancelCutoffDays,
                    BRN: c.brn,
                    TIN: c.tin,
                    SST: c.sstRegistrationNumber,
                    Address:
                        [
                            c.billingAddressLine1,
                            c.billingAddressLine2,
                            c.billingCity,
                            c.billingStateCode,
                            c.billingPostalCode,
                            c.billingCountryCode,
                        ]
                            .filter(Boolean)
                            .join(', ') || null,
                    'Billing managed by': c.profileManagedByCompany
                        ? 'Company'
                        : 'Property',
                }}
            />
            <CompanyRates company={c.id} rates={props.rates} />
        </OfficePage>
    );
}
