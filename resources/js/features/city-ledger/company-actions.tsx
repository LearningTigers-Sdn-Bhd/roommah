import { ActionDialog } from '@/components/app/action-dialog';
import {
    companyFields,
    scheduleFields,
    valuesFor,
    portalFields,
    billingFields,
} from '@/features/city-ledger/company-fields';
import type {
    CompanyOptions,
    Company,
} from '@/features/city-ledger/company-types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import {
    store,
    update,
    suspend,
    reactivate,
} from '@/routes/finance/city-ledger/companies';
import { update as billing } from '@/routes/finance/city-ledger/companies/billing';
import { update as login } from '@/routes/finance/city-ledger/companies/portal';
export function CompanyActions({
    choices,
    company: c,
    expired,
}: {
    choices: CompanyOptions;
    company?: Company;
    expired?: boolean;
}) {
    const { propertyCode: property, editable } =
        useSetupAccess('company.manage');
    if (!editable) return null;
    const fields = [
        ...companyFields(choices),
        ...scheduleFields,
        ...(c ? [] : portalFields),
    ];
    if (!c)
        return (
            <ActionDialog
                title="New company"
                description="Set credit terms and contacts. Enter a portal email to send an invitation."
                fields={fields}
                route={store(property)}
                confirm="Create company"
            />
        );
    const args = { property, company: c.id };
    const active = c.status === 'active';
    return (
        <div className="flex flex-wrap gap-2">
            <ActionDialog
                title="Edit company"
                description="Update contacts, billing terms and payment schedule."
                route={update(args)}
                fields={fields}
                values={{
                    ...valuesFor(fields, c),
                    portal_cancel_cutoff_days: c.portalCancelCutoffDays ?? '',
                }}
                confirm="Save company"
            />
            {!c.profileManagedByCompany && (
                <ActionDialog
                    title="Edit billing"
                    description="Update billing and tax information for future documents."
                    fields={billingFields}
                    values={valuesFor(billingFields, c)}
                    route={billing(args)}
                    confirm="Save billing"
                />
            )}
            {(active || c.portalEmail) && (
                <ActionDialog
                    title={
                        expired && active ? 'Renew invitation' : 'Portal login'
                    }
                    description="A new address replaces the existing login and sends an invitation. Clear the email to revoke access. Save the same address to renew an expired invitation."
                    fields={portalFields}
                    values={valuesFor(portalFields, c)}
                    route={login(args)}
                    confirm="Confirm login changes"
                />
            )}
            <ActionDialog
                title={active ? 'Suspend' : 'Reactivate'}
                description={
                    active
                        ? 'Stop new bookings for ' +
                          c.name +
                          '? Existing records and balances remain.'
                        : 'Allow new bookings for ' + c.name + '?'
                }
                route={active ? suspend(args) : reactivate(args)}
            />
        </div>
    );
}
