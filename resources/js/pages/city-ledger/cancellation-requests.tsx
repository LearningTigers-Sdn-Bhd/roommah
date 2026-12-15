import { LedgerTabs } from '@/features/city-ledger/ledger-tabs';
import { OfficePage } from '@/components/app/office-page';
import {
    RequestsTable,
    type Cancellation,
} from '@/features/city-ledger/requests-table';
export default function Requests({ rows }: { rows: Cancellation[] }) {
    return (
        <OfficePage
            title="Cancellation requests"
            description="Review each booking and respond to the company. Marking a request answered does not cancel the stay."
        >
            <LedgerTabs />
            <RequestsTable rows={rows} />
        </OfficePage>
    );
}
