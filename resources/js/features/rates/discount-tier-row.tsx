import { Trash2 } from 'lucide-react';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { EnumChoice } from '@/features/rates/rate-plan-types';

export type DiscountTierDraft = {
    min_nights: string;
    discount_type: string;
    value: string;
    per_room: boolean;
    from_night: string;
};

export function DiscountTierRow({
    index,
    row,
    discountTypes,
    currency,
    decimals,
    editable,
    valueError,
    onChange,
    onRemove,
}: {
    index: number;
    row: DiscountTierDraft;
    discountTypes: EnumChoice[];
    currency: string;
    decimals: number;
    editable: boolean;
    valueError?: string;
    onChange: (patch: Partial<DiscountTierDraft>) => void;
    onRemove: () => void;
}) {
    return (
        <div className="grid items-end gap-3 py-3 sm:grid-cols-[5.5rem_10rem_1fr_5.5rem_auto]">
            <Field>
                <FieldLabel htmlFor={`disc-min-${index}`}>
                    Min nights
                </FieldLabel>
                <Input
                    id={`disc-min-${index}`}
                    type="number"
                    min={2}
                    max={365}
                    value={row.min_nights}
                    onChange={(e) => onChange({ min_nights: e.target.value })}
                />
            </Field>
            <Field>
                <FieldLabel htmlFor={`disc-type-${index}`}>Type</FieldLabel>
                <EnumSelect
                    id={`disc-type-${index}`}
                    value={row.discount_type}
                    options={discountTypes}
                    onValueChange={(discount_type) =>
                        onChange({ discount_type })
                    }
                />
            </Field>
            <Field>
                <FieldLabel htmlFor={`disc-val-${index}`}>Value</FieldLabel>
                {row.discount_type === 'amount' ? (
                    <MoneyInput
                        id={`disc-val-${index}`}
                        currency={currency}
                        decimals={decimals}
                        value={row.value}
                        onValueChange={(value) => onChange({ value })}
                    />
                ) : (
                    <Input
                        id={`disc-val-${index}`}
                        inputMode="decimal"
                        value={row.value}
                        onChange={(e) => onChange({ value: e.target.value })}
                    />
                )}
                <InputError role="alert" message={valueError} />
            </Field>
            <Field>
                <FieldLabel htmlFor={`disc-from-${index}`}>
                    From night
                </FieldLabel>
                <Input
                    id={`disc-from-${index}`}
                    type="number"
                    min={1}
                    max={365}
                    value={row.from_night}
                    onChange={(e) => onChange({ from_night: e.target.value })}
                />
            </Field>
            <div className="flex items-center gap-2">
                <Label
                    htmlFor={`disc-room-${index}`}
                    className="flex items-center gap-1.5 font-normal"
                >
                    <Checkbox
                        id={`disc-room-${index}`}
                        checked={row.per_room}
                        onCheckedChange={(on) =>
                            onChange({ per_room: on === true })
                        }
                    />
                    Per room
                </Label>
                {editable && (
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={`Remove discount tier ${index + 1}`}
                        onClick={onRemove}
                    >
                        <Trash2 className="size-4" />
                    </Button>
                )}
            </div>
        </div>
    );
}
