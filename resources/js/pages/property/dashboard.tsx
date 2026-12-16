import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Can } from '@/components/app/can';
import { DateText } from '@/components/app/date-text';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { StayCounts, type Stays } from '@/features/dashboard/stay-counts';
import { usePermissions } from '@/hooks/use-permissions';
import { staffNav } from '@/layouts/staff/nav';
import { dashboard } from '@/routes/front-desk';

export default function Dashboard({
    property,
    stays,
}: {
    property: App.Data.Property.CurrentPropertyData;
    stays: Stays | null;
}) {
    const { businessDate, propertyTimeZone, supportAccess, propertyFeatures } =
        usePage().props;
    const { can } = usePermissions();
    const links = staffNav(property.code, Boolean(supportAccess)).filter(
        (item) =>
            item.permission &&
            [
                'reservations.view',
                'guests.view',
                'housekeeping.view',
                'guest-requests.view',
                'rooms.view',
                'rooms.block',
            ].includes(item.permission) &&
            can(item.permission) &&
            (!item.feature || propertyFeatures?.[item.feature]),
    );
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 wrap-anywhere sm:p-8">
            <Head title={property.name} />
            <PageHeader
                title={property.name}
                description={
                    <>
                        {businessDate && (
                            <>
                                Business date <DateText value={businessDate} />{' '}
                                ·{' '}
                            </>
                        )}
                        {propertyTimeZone}
                    </>
                }
                actions={
                    !supportAccess ? (
                        <Can permission="front-desk.view">
                            <Button asChild>
                                <Link
                                    href={dashboard(property.code, {
                                        query: { tab: 'today' },
                                    })}
                                >
                                    Open front desk
                                    <ChevronRight />
                                </Link>
                            </Button>
                        </Can>
                    ) : null
                }
            />
            {stays && <StayCounts {...stays} />}
            {links.length > 0 && (
                <section className="grid gap-3">
                    <h2 className="font-semibold tracking-tight">
                        Daily operations
                    </h2>
                    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {links.map(({ title, icon: Icon, href }) => (
                            <li key={title}>
                                <Link
                                    href={href}
                                    className="flex items-center gap-3 rounded-xl border bg-card p-4 text-sm font-medium transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    {Icon && (
                                        <Icon
                                            aria-hidden
                                            className="size-5 text-muted-foreground"
                                        />
                                    )}
                                    {title}
                                    <ChevronRight
                                        aria-hidden
                                        className="ml-auto size-4 text-muted-foreground"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
}
