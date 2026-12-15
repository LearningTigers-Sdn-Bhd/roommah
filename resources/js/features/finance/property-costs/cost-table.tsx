import { ActionDialog } from '@/components/app/action-dialog';
import { Records } from '@/components/app/records';
import { PropertyMoney } from '@/components/app/property-money';
import { CostDialog } from '@/features/finance/property-costs/cost-dialog';
import type { Costs } from '@/features/finance/property-costs/types';
import { options } from '@/lib/options';
import { stop, destroy } from '@/routes/finance/property-costs';
export function CostTable({
    data,
    property,
    manage,
}: {
    data: Costs;
    property: string;
    manage: boolean;
}) {
    const { rooms, recurrences, scopes, month } = data;
    // Page props are a new object on every visit. Passing them whole would remount the cells and drop a refused form.
    const choices = {
        rooms,
        recurrences,
        scopes,
        month,
        categories: data.categories,
        allocations: data.allocations,
    };
    const categories = options(data.categories),
        allocations = options(data.allocations);
    return (
        <Records
            title="Property costs"
            rows={data.costs}
            identify={(r) => r.id}
            columns={{
                Cost: (r) => (
                    <>
                        {r.name}
                        <p className="text-xs text-muted-foreground">
                            {categories[r.category]}
                        </p>
                    </>
                ),
                Amount: (r) => <PropertyMoney amount={r.amount} />,
                Frequency: (r) => r.recurrence,
                Months: (r) =>
                    r.startsOn.slice(0, 7) +
                    (r.recurrence === 'monthly'
                        ? ' – ' + (r.endsOn?.slice(0, 7) ?? 'Ongoing')
                        : ''),
                Allocation: (r) => allocations[r.allocation],
                Units: (r) =>
                    r.scope === 'all_units'
                        ? 'All units'
                        : r.roomNumbers.join(', '),
                Notes: (r) => r.notes,
                Actions: (r) =>
                    r.archived ? (
                        'Archived'
                    ) : manage ? (
                        <div className="flex gap-2">
                            <CostDialog
                                key={JSON.stringify(r)}
                                data={choices}
                                property={property}
                                cost={r}
                            />
                            {r.recurrence === 'monthly' && (
                                <ActionDialog
                                    title="Stop repeating"
                                    description={
                                        'Choose the last month for ' +
                                        r.name +
                                        '.'
                                    }
                                    fields={[
                                        {
                                            name: 'month',
                                            label: 'Last month',
                                            type: 'month',
                                            required: true,
                                        },
                                    ]}
                                    route={stop([property, r.id])}
                                />
                            )}
                            <ActionDialog
                                title="Archive"
                                description={
                                    'Remove ' +
                                    r.name +
                                    ' from all monthly calculations? Issued statements stay frozen.'
                                }
                                route={destroy([property, r.id])}
                            />
                        </div>
                    ) : (
                        'Active'
                    ),
            }}
        />
    );
}
