import { Link, usePage } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { PrintButton } from '@/components/app/print-button';
import { ForecastMonths } from '@/features/finance/owner-statements/forecast-months';
import type { Month } from '@/features/finance/owner-statements/types';
import { index } from '@/routes/finance/owner-statements';
export default function Forecast({
    ownerName,
    months,
}: {
    ownerName: string;
    months: Month[];
}) {
    const href = index(usePage().props.currentProperty!.code);
    return (
        <OfficePage
            title={'Forecast · ' + ownerName}
            description="Based on bookings and costs recorded so far. Not an issued statement."
            parent={{ title: 'Statements', href }}
            actions={<PrintButton />}
        >
            <Link className="text-sm underline" href={href}>
                Owner statements
            </Link>
            <ForecastMonths months={months} />
        </OfficePage>
    );
}
