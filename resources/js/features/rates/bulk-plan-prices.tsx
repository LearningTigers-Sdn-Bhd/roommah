import { MoneyInput } from '@/components/app/money-input';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Label } from '@/components/ui/label';

export type BulkPlan = {
    id: number;
    name: string;
    pricingBasis: string;
    derived: boolean;
    roomTypes: { id: number; name: string }[];
};

type Props = {
    plans: BulkPlan[];
    currency: string;
    currencyDecimals: number;
    selectedPlanIds: number[];
    amounts: Record<string, string>;
    onSelectedChange: (ids: number[]) => void;
    onAmountsChange: (amounts: Record<string, string>) => void;
};

/** One price per room type for each selected plan. Derived plans take restrictions only. */
export function BulkPlanPrices({
    plans,
    currency,
    currencyDecimals,
    selectedPlanIds,
    amounts,
    onSelectedChange,
    onAmountsChange,
}: Props) {
    return (
        <Card className="min-w-0 divide-y p-0 text-sm">
            {plans.map((plan) => {
                const selected = selectedPlanIds.includes(plan.id);
                return (
                    <div key={plan.id} className="space-y-3 p-4">
                        <Label
                            htmlFor={`bulk-plan-${plan.id}`}
                            className="flex items-center gap-2 font-semibold"
                        >
                            <Checkbox
                                id={`bulk-plan-${plan.id}`}
                                checked={selected}
                                onCheckedChange={(on) =>
                                    onSelectedChange(
                                        on === true
                                            ? [...selectedPlanIds, plan.id]
                                            : selectedPlanIds.filter(
                                                  (id) => id !== plan.id,
                                              ),
                                    )
                                }
                            />
                            {plan.name}
                            {plan.derived && (
                                <span className="text-xs font-normal text-muted-foreground">
                                    (derived · restrictions only)
                                </span>
                            )}
                        </Label>
                        {selected && !plan.derived && (
                            <div className="grid gap-3 pl-6 sm:grid-cols-2">
                                {plan.roomTypes.map((rt) => {
                                    const key = `${plan.id}:${rt.id}`;
                                    return (
                                        <Field key={key}>
                                            <FieldLabel
                                                htmlFor={`bulk-amt-${key}`}
                                            >
                                                {rt.name}
                                            </FieldLabel>
                                            <MoneyInput
                                                id={`bulk-amt-${key}`}
                                                currency={currency}
                                                decimals={currencyDecimals}
                                                value={amounts[key] ?? ''}
                                                onValueChange={(val) =>
                                                    onAmountsChange({
                                                        ...amounts,
                                                        [key]: val,
                                                    })
                                                }
                                            />
                                        </Field>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                );
            })}
        </Card>
    );
}
