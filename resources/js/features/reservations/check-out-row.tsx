import { DateText } from '@/components/app/date-text';
import { EnumSelect } from '@/components/app/enum-select';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type {
    CheckOutPaymentMethod,
    CheckOutRowData,
    CheckOutRowSelection,
} from '@/features/reservations/check-out-types';
import { ReservationStatus } from '@/features/reservations/reservation-status';

const choiceLabels: Record<string, string> = {
    collect: 'Collect balance',
    refund: 'Refund overpayment',
    add_to_master: 'Move balance to master folio',
    none: 'No payment needed',
};

export function CheckOutRow({
    row,
    selection,
    methods,
    currency,
    decimals,
    onePayment,
    onChange,
}: {
    row: CheckOutRowData;
    selection: CheckOutRowSelection;
    methods: CheckOutPaymentMethod[];
    currency: string;
    decimals: number;
    onePayment: boolean;
    onChange: (next: Partial<CheckOutRowSelection>) => void;
}) {
    const selectedMethod = methods.find(
        (m) => String(m.id) === selection.paymentMethodId,
    );

    return (
        <li className="grid min-w-0 gap-3 p-4 text-sm lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1.2fr)] lg:items-start lg:gap-4">
            <div className="flex items-start gap-3">
                <Checkbox
                    id={`checkout-unit-${row.unit_id}`}
                    disabled={!row.selectable}
                    checked={selection.selected}
                    onCheckedChange={(checked) =>
                        onChange({ selected: checked === true })
                    }
                />
                <div className="min-w-0 space-y-1">
                    <Label
                        htmlFor={`checkout-unit-${row.unit_id}`}
                        className="flex flex-wrap items-center gap-2 font-semibold"
                    >
                        <span>{row.label}</span>
                        <ReservationStatus status={row.status} />
                        {row.folio_closed && (
                            <StatusBadge tone="warning">
                                Folio closed
                            </StatusBadge>
                        )}
                    </Label>
                    {row.guest_name && (
                        <p className="text-muted-foreground">
                            {row.guest_name}
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">
                        Departure: <DateText value={row.departure_date} />
                    </p>
                    {row.note && (
                        <p className="text-xs text-amber-700 dark:text-amber-300">
                            {row.note}
                        </p>
                    )}
                </div>
            </div>

            <div className="space-y-1">
                <p>
                    Balance:{' '}
                    <span className="font-semibold">
                        <MoneyText
                            amount={row.balance}
                            currency={currency}
                            decimals={decimals}
                        />
                    </span>
                </p>
                {row.pending_lines.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        Pending charges ({row.pending_lines.length}):{' '}
                        <MoneyText
                            amount={row.pending_total}
                            currency={currency}
                            decimals={decimals}
                        />
                    </p>
                )}
            </div>

            {selection.selected && row.choices.length > 0 && (
                <div className="grid gap-2">
                    <EnumSelect
                        aria-label={`Settlement choice for ${row.label}`}
                        value={selection.choice}
                        options={row.choices.map((c) => ({
                            value: c,
                            label: choiceLabels[c] ?? c.replaceAll('_', ' '),
                        }))}
                        onValueChange={(choice) => onChange({ choice })}
                    />
                    {selection.choice === 'collect' && !onePayment && (
                        <>
                            <EnumSelect
                                aria-label={`Payment method for ${row.label}`}
                                value={selection.paymentMethodId}
                                placeholder="Payment method"
                                options={methods.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                }))}
                                onValueChange={(paymentMethodId) =>
                                    onChange({ paymentMethodId })
                                }
                            />
                            {selectedMethod?.requires_reference && (
                                <Input
                                    aria-label={`Payment reference for ${row.label}`}
                                    placeholder="Payment reference"
                                    value={selection.reference}
                                    onChange={(e) =>
                                        onChange({ reference: e.target.value })
                                    }
                                />
                            )}
                        </>
                    )}
                </div>
            )}
        </li>
    );
}
