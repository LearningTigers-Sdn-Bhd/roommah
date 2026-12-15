import { Link } from '@inertiajs/react';
import { LedgerTabs } from '@/features/city-ledger/ledger-tabs';
import { OfficePage } from '@/components/app/office-page';
import { DueBookings, type Due } from '@/features/city-ledger/due-bookings';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { edit } from '@/actions/App/Http/Controllers/Property/AgentPaymentSettingsController';
export default function PaymentsDue({ rows }: { rows: Due[] }) {
    const { propertyCode: property, hasPermission } =
        useSetupAccess('settings.manage');
    return (
        <OfficePage
            title="Payments due"
            description="Scheduled notices go to eligible agents automatically. Review overdue balances first."
            actions={
                hasPermission && (
                    <Link href={edit(property)} className="underline">
                        Reminder terms
                    </Link>
                )
            }
        >
            <LedgerTabs />
            <DueBookings rows={rows} property={property} />
        </OfficePage>
    );
}
