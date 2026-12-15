import { Link } from '@inertiajs/react';
import { ActionDialog } from '@/components/app/action-dialog';
import { Records } from '@/components/app/records';
import type { CompanyDetail } from '@/features/city-ledger/company-types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { index } from '@/routes/settings/rate-plans';
import { show, switchMethod } from '@/routes/settings/rate-plans/companies';
export function CompanyRates({
    company,
    rates,
}: {
    company: number;
    rates: CompanyDetail['rates'];
}) {
    const {
        propertyCode: property,
        editable,
        hasPermission,
    } = useSetupAccess('settings.manage');
    return (
        <>
            <h2 className="font-semibold">Company rates</h2>
            {hasPermission && (
                <Link className="text-sm underline" href={index(property)}>
                    Manage rate plans
                </Link>
            )}
            <Records
                title="Company rates"
                rows={rates}
                identify={(r) => r.id}
                columns={{
                    Plan: (r) =>
                        hasPermission ? (
                            <Link
                                className="underline"
                                href={show([property, r.id])}
                            >
                                {r.name}
                            </Link>
                        ) : (
                            r.name
                        ),
                    Access: (r) => r.access,
                    Market: (r) => r.market,
                    'Room types': (r) => r.roomTypes.join(', '),
                    'At desk': (r) => (r.at_desk ? 'Yes' : 'No'),
                    Portal: (r) => (r.in_portal ? 'Yes' : 'No'),
                    Availability: (r) =>
                        editable && r.access === 'selected' ? (
                            <ActionDialog
                                key={String(r.at_desk) + r.in_portal}
                                title="Change access"
                                description={
                                    'Keep at least one channel enabled for ' +
                                    r.name +
                                    '.'
                                }
                                fields={[
                                    {
                                        name: 'at_desk',
                                        type: 'checkbox',
                                        label: 'Front desk',
                                    },
                                    {
                                        name: 'in_portal',
                                        type: 'checkbox',
                                        label: 'Company portal',
                                    },
                                ]}
                                values={{
                                    at_desk: r.at_desk,
                                    in_portal: r.in_portal,
                                }}
                                route={switchMethod([property, r.id, company])}
                            />
                        ) : (
                            'Plan settings'
                        ),
                }}
            />
        </>
    );
}
