import { usePage } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { PropertyMoney } from '@/components/app/property-money';
import { QueryForm } from '@/components/app/query-form';
import { RecordDetails } from '@/components/app/record-details';
import { Button } from '@/components/ui/button';
import { AccountTabs } from '@/features/city-ledger/account-tabs';
import { AgingTable } from '@/features/city-ledger/aging-table';
import { StatementLines } from '@/features/city-ledger/statement-lines';
import type { Account, Statement } from '@/features/city-ledger/payment-types';
import {
    show,
    statement as account,
} from '@/routes/finance/city-ledger/companies';
import { pdf } from '@/routes/finance/city-ledger/companies/statement';
export default function StatementPage({
    company,
    statement: s,
}: {
    company: Account;
    statement: Statement;
}) {
    const args = {
        property: usePage().props.currentProperty!.code,
        company: company.id,
    };
    const query = { from: s.from, to: s.to };
    return (
        <OfficePage
            title={'Statement · ' + company.name}
            parent={{ title: 'Company', href: show(args) }}
            actions={
                <Button asChild variant="outline">
                    <a href={pdf.url(args, { query })}>Download PDF</a>
                </Button>
            }
        >
            <AccountTabs company={company.id} />
            <QueryForm
                url={account.url(args)}
                values={query}
                fields={[
                    { name: 'from', label: 'From', type: 'date' },
                    { name: 'to', label: 'Through', type: 'date' },
                ]}
            />
            <RecordDetails
                items={{
                    Opening: <PropertyMoney amount={s.openingBalance} />,
                    Closing: <PropertyMoney amount={s.closingBalance} />,
                }}
            />
            <StatementLines lines={s.lines} />
            <h2 className="font-semibold">Closing balance by age</h2>
            <AgingTable rows={[s.aging]} asAt={s.to} />
        </OfficePage>
    );
}
