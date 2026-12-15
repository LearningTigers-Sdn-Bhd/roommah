import { Head, Link, router, usePage } from '@inertiajs/react';
import { Archive, Plus, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { edit } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import {
    archive,
    restore,
} from '@/actions/App/Http/Controllers/Rates/RatePlanStatusController';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { CreateRatePlanDialog } from '@/features/rates/create-rate-plan-dialog';
import type {
    EnumChoice,
    RatePlanItem,
} from '@/features/rates/rate-plan-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    ratePlans: RatePlanItem[];
    pricingBases: EnumChoice[];
    roomTypes: { id: number; name: string; sellUnit: string }[];
};

export default function RatePlansIndex({
    ratePlans,
    pricingBases,
    roomTypes,
}: Props) {
    const { currentProperty, supportAccess } = usePage().props;
    const { can } = usePermissions();
    const [creating, setCreating] = useState(false);

    if (!currentProperty || !can('settings.manage')) return null;

    const property = currentProperty.code;
    const editable =
        !supportAccess && currentProperty.status !== 'pending_approval';

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Rate plans" />
            <PageHeader
                title="Rate plans"
                description="Manage pricing plans, room-type assignments, child prices, and long-stay discounts."
                actions={
                    editable && (
                        <Button onClick={() => setCreating(true)}>
                            <Plus />
                            Create rate plan
                        </Button>
                    )
                }
            />

            {ratePlans.length === 0 ? (
                <EmptyState
                    title="No rate plans yet"
                    description="Create your first rate plan to start setting room prices."
                />
            ) : (
                <Card className="min-w-0 overflow-hidden p-0">
                    <ul className="divide-y" aria-label="Rate plans">
                        {ratePlans.map((plan) => (
                            <li
                                key={plan.id}
                                className="flex flex-wrap items-center justify-between gap-4 p-4 text-sm"
                            >
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link
                                            href={edit({
                                                property,
                                                ratePlan: plan.id,
                                            })}
                                            className="font-semibold underline underline-offset-4 focus-visible:ring-2"
                                        >
                                            {plan.name}
                                        </Link>
                                        <StatusBadge
                                            tone={
                                                plan.archived
                                                    ? 'neutral'
                                                    : 'success'
                                            }
                                        >
                                            {plan.archived
                                                ? 'Archived'
                                                : 'Active'}
                                        </StatusBadge>
                                        {plan.isDerived && (
                                            <StatusBadge>Derived</StatusBadge>
                                        )}
                                    </div>
                                    <p className="text-muted-foreground">
                                        {plan.pricingLabel} ·{' '}
                                        {plan.roomTypeNames.length > 0
                                            ? plan.roomTypeNames.join(', ')
                                            : 'No room types assigned'}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            href={edit({
                                                property,
                                                ratePlan: plan.id,
                                            })}
                                        >
                                            Configure
                                        </Link>
                                    </Button>
                                    {editable &&
                                        (plan.archived ? (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.post(
                                                        restore.url({
                                                            property,
                                                            ratePlan: plan.id,
                                                        }),
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <RotateCcw />
                                                Restore
                                            </Button>
                                        ) : (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.post(
                                                        archive.url({
                                                            property,
                                                            ratePlan: plan.id,
                                                        }),
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <Archive />
                                                Archive
                                            </Button>
                                        ))}
                                </div>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {editable && creating && (
                <CreateRatePlanDialog
                    property={property}
                    pricingBases={pricingBases}
                    roomTypes={roomTypes}
                    onClose={() => setCreating(false)}
                />
            )}
        </div>
    );
}
