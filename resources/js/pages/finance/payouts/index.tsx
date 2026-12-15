import { Link, usePage } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { RecordDetails } from '@/components/app/record-details';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { BookingCommissions } from '@/features/finance/payouts/booking-commissions';
import type { Payouts } from '@/features/finance/payouts/types';
import { vouchers } from '@/routes/finance/payouts';
export default function Index(props: Payouts) {
    const property = usePage().props.currentProperty!.code;
    const { next, last } = props.summary;
    return (
        <OfficePage
            title="Payouts"
            description="Platform collections, commissions and payment vouchers."
            actions={
                <Link className="underline" href={vouchers(property)}>
                    Payment vouchers
                </Link>
            }
        >
            <RecordDetails
                items={{
                    'Next payout': <PropertyMoney amount={next.amount} />,
                    Due: <DateText value={next.due_on} />,
                    Status: next.status,
                    'Last paid': last && <PropertyMoney amount={last.amount} />,
                    'Paid on': last && <DateText value={last.paid_on} />,
                    Reference: last?.reference,
                }}
            />
            <BookingCommissions {...props} property={property} />
        </OfficePage>
    );
}
