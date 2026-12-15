import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { index as calendarIndex } from '@/actions/App/Http/Controllers/Rates/RateCalendarController';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import type { BulkPlan } from '@/features/rates/bulk-plan-prices';
import { BulkRateForm } from '@/features/rates/bulk-rate-form';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    plans: BulkPlan[];
    currency: string;
    today: string;
    from: string;
    to: string;
};

export default function RateBulk({ plans, currency, today, from, to }: Props) {
    const { currentProperty, supportAccess, currencyDecimals } =
        usePage().props;
    const { can } = usePermissions();

    if (!currentProperty || currencyDecimals === null || !can('rates.manage')) {
        return null;
    }

    const property = currentProperty.code;

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Bulk edit rates" />
            <PageHeader
                title="Bulk edit rates"
                description="Apply prices and restrictions across multiple rate plans and weekdays."
                actions={
                    <Button asChild size="sm" variant="outline">
                        <Link href={calendarIndex(property)}>
                            <ArrowLeft />
                            Rate calendar
                        </Link>
                    </Button>
                }
            />
            <BulkRateForm
                property={property}
                editable={
                    !supportAccess &&
                    currentProperty.status !== 'pending_approval'
                }
                plans={plans.filter((p) => p.pricingBasis !== 'day_use')}
                currency={currency}
                currencyDecimals={currencyDecimals}
                today={today}
                from={from}
                to={to}
            />
        </div>
    );
}
