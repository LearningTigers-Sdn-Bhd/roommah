import { PropertyMoney } from '@/components/app/property-money';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    cents,
    isTicked,
    money,
    rows,
    type Collection,
    type Ticks,
} from '@/features/night-audit/check-in-money';
import type { AuditPanel } from '@/features/night-audit/types';

export type Payment = Ticks & {
    method: string;
    reference: string;
    key: string;
};

function Tick({
    label,
    amount,
    checked,
    onChange,
}: {
    label: string;
    amount: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
}) {
    return (
        <label className="flex items-center gap-2">
            <Checkbox
                checked={checked}
                onCheckedChange={(value) => onChange(value === true)}
            />
            <span className="mr-auto">{label}</span>
            <PropertyMoney amount={amount} />
        </label>
    );
}

export function PaymentFields({
    collections,
    methods,
    payment,
    onChange,
}: {
    collections: Collection[];
    methods: AuditPanel['payment_methods'];
    payment: Payment;
    onChange: (payment: Payment) => void;
}) {
    const { taxes, charges } = rows(collections);
    const deposit = collections.reduce(
        (sum, one) => sum + cents(one.deposit ?? '0'),
        0,
    );
    if (!taxes.length && !charges.length && !deposit) return null;
    const method = methods.find(
        (option) => String(option.id) === payment.method,
    );

    return (
        <fieldset className="grid gap-2 text-sm">
            <legend className="mb-2 font-medium">Collect now</legend>
            {charges.map((charge) => (
                <Tick
                    key={`charge-${charge.codeId}`}
                    label={charge.name}
                    amount={charge.amount}
                    checked={payment.charges.includes(charge.codeId)}
                    onChange={(checked) =>
                        onChange({
                            ...payment,
                            charges: checked
                                ? [...payment.charges, charge.codeId]
                                : payment.charges.filter(
                                      (id) => id !== charge.codeId,
                                  ),
                        })
                    }
                />
            ))}
            {taxes.map((tax) => (
                <Tick
                    key={`tax-${tax.taxId}`}
                    label={
                        tax.payableOnMaster
                            ? `${tax.name} (master folio)`
                            : tax.name
                    }
                    amount={tax.amount}
                    checked={isTicked(tax, payment.taxes)}
                    onChange={(checked) =>
                        onChange({
                            ...payment,
                            taxes: { ...payment.taxes, [tax.taxId]: checked },
                        })
                    }
                />
            ))}
            {deposit > 0 && (
                <Tick
                    label="Security deposit"
                    amount={money(deposit)}
                    checked={payment.deposit}
                    onChange={(checked) =>
                        onChange({ ...payment, deposit: checked })
                    }
                />
            )}
            <label className="grid gap-1">
                Payment method
                <select
                    className="h-9 rounded-md border bg-background px-3"
                    value={payment.method}
                    onChange={(event) =>
                        onChange({ ...payment, method: event.target.value })
                    }
                >
                    {methods.map((option) => (
                        <option key={option.id} value={option.id}>
                            {option.name}
                        </option>
                    ))}
                </select>
            </label>
            <label className="grid gap-1">
                Reference{method?.requires_reference ? '' : ' (optional)'}
                <Input
                    maxLength={100}
                    value={payment.reference}
                    onChange={(event) =>
                        onChange({ ...payment, reference: event.target.value })
                    }
                />
            </label>
        </fieldset>
    );
}
