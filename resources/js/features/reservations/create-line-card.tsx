import { Trash2 } from 'lucide-react';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { MoneyInput } from '@/components/app/money-input';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import type {
    BookingLineDraft,
    BookingRatePlanOption,
    BookingRoomTypeOption,
} from '@/features/reservations/create-types';
import { useLineQuote } from '@/features/reservations/use-line-quote';

export function CreateLineCard({
    property,
    index,
    line,
    arrivalDate,
    departureDate,
    companyId,
    roomTypes,
    ratePlans,
    currency,
    decimals,
    canChangePrice,
    canOverrideRestrictions,
    canRemove,
    errors,
    onChange,
    onRemove,
}: {
    property: string;
    index: number;
    line: BookingLineDraft;
    arrivalDate: string;
    departureDate: string;
    companyId: string;
    roomTypes: BookingRoomTypeOption[];
    ratePlans: BookingRatePlanOption[];
    currency: string;
    decimals: number;
    canChangePrice: boolean;
    canOverrideRestrictions: boolean;
    canRemove: boolean;
    errors: Record<string, string | undefined>;
    onChange: (next: Partial<BookingLineDraft>) => void;
    onRemove: () => void;
}) {
    const roomType = roomTypes.find((r) => String(r.id) === line.room_type_id);
    const compatiblePlans = ratePlans.filter((p) =>
        p.room_type_ids.includes(Number(line.room_type_id)),
    );
    const { quoting, result, quoteError } = useLineQuote({
        property,
        line,
        arrivalDate,
        departureDate,
        companyId,
        sellUnit: roomType?.sell_unit,
    });

    const prefix = `lines.${index}`;
    const quoteErrors = result ? Object.values(result.errors) : [];

    return (
        <Card className="min-w-0 gap-4 p-4 text-sm">
            <div className="flex items-center justify-between gap-2">
                <h3 className="font-semibold">Room #{index + 1}</h3>
                {canRemove && (
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={onRemove}
                    >
                        <Trash2 className="size-4" />
                        Remove
                    </Button>
                )}
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <Field>
                    <FieldLabel htmlFor={`line-rt-${index}`}>
                        Room type
                    </FieldLabel>
                    <EnumSelect
                        id={`line-rt-${index}`}
                        value={line.room_type_id}
                        placeholder="Choose room type"
                        options={roomTypes.map((r) => ({
                            value: String(r.id),
                            label: r.name,
                        }))}
                        onValueChange={(value) =>
                            onChange({ room_type_id: value, rate_plan_id: '' })
                        }
                    />
                    <InputError
                        role="alert"
                        message={errors[`${prefix}.room_type_id`]}
                    />
                </Field>
                <Field>
                    <FieldLabel htmlFor={`line-rp-${index}`}>
                        Rate plan
                    </FieldLabel>
                    <EnumSelect
                        id={`line-rp-${index}`}
                        value={line.rate_plan_id}
                        placeholder="Choose rate plan"
                        options={compatiblePlans.map((p) => ({
                            value: String(p.id),
                            label: p.name,
                        }))}
                        onValueChange={(value) =>
                            onChange({ rate_plan_id: value })
                        }
                    />
                    <InputError
                        role="alert"
                        message={errors[`${prefix}.rate_plan_id`]}
                    />
                </Field>
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
                <Field>
                    <FieldLabel htmlFor={`line-adults-${index}`}>
                        Adults
                    </FieldLabel>
                    <Input
                        id={`line-adults-${index}`}
                        type="number"
                        min={1}
                        max={roomType?.max_adults ?? 20}
                        value={line.adults}
                        onChange={(e) => onChange({ adults: e.target.value })}
                    />
                    <InputError
                        role="alert"
                        message={errors[`${prefix}.adults`]}
                    />
                </Field>
                <Field>
                    <FieldLabel htmlFor={`line-children-${index}`}>
                        Child ages (comma-separated)
                    </FieldLabel>
                    <Input
                        id={`line-children-${index}`}
                        placeholder="e.g. 4, 9"
                        value={line.child_ages}
                        onChange={(e) =>
                            onChange({ child_ages: e.target.value })
                        }
                    />
                    <InputError
                        role="alert"
                        message={errors[`${prefix}.child_ages`]}
                    />
                </Field>
                {roomType?.sell_unit === 'bed' && (
                    <Field>
                        <FieldLabel htmlFor={`line-beds-${index}`}>
                            Beds
                        </FieldLabel>
                        <Input
                            id={`line-beds-${index}`}
                            type="number"
                            min={1}
                            max={20}
                            value={line.beds}
                            onChange={(e) => onChange({ beds: e.target.value })}
                        />
                        <InputError
                            role="alert"
                            message={errors[`${prefix}.beds`]}
                        />
                    </Field>
                )}
            </div>

            {canChangePrice && (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field>
                        <FieldLabel htmlFor={`line-override-${index}`}>
                            Override total (optional)
                        </FieldLabel>
                        <MoneyInput
                            id={`line-override-${index}`}
                            currency={currency}
                            decimals={decimals}
                            value={line.override_total}
                            onValueChange={(val) =>
                                onChange({ override_total: val })
                            }
                        />
                        <InputError
                            role="alert"
                            message={errors[`${prefix}.override_total`]}
                        />
                    </Field>
                    {line.override_total && (
                        <Field>
                            <FieldLabel
                                htmlFor={`line-override-reason-${index}`}
                            >
                                Override reason
                            </FieldLabel>
                            <Input
                                id={`line-override-reason-${index}`}
                                value={line.override_reason}
                                onChange={(e) =>
                                    onChange({
                                        override_reason: e.target.value,
                                    })
                                }
                            />
                            <InputError
                                role="alert"
                                message={errors[`${prefix}.override_reason`]}
                            />
                        </Field>
                    )}
                </div>
            )}

            <div
                role="status"
                className="space-y-1.5 rounded-lg border bg-muted/40 p-3 text-sm"
            >
                {quoting ? (
                    <p className="text-muted-foreground">
                        Calculating live server quote…
                    </p>
                ) : quoteError ? (
                    <p className="text-destructive">{quoteError}</p>
                ) : result ? (
                    <>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="font-semibold">
                                Line total:{' '}
                                <MoneyText
                                    amount={result.lineTotal}
                                    currency={currency}
                                    decimals={decimals}
                                />
                            </span>
                            <StatusBadge
                                tone={
                                    result.available > 0 ? 'success' : 'danger'
                                }
                            >
                                {result.available} available
                            </StatusBadge>
                        </div>
                        {quoteErrors.map((msg, i) => (
                            <p key={i} className="text-destructive">
                                {msg}
                            </p>
                        ))}
                        {result.violations.map((v, i) => (
                            <p
                                key={i}
                                className="text-amber-700 dark:text-amber-300"
                            >
                                {v}
                            </p>
                        ))}
                        {result.violations.length > 0 &&
                            canOverrideRestrictions && (
                                <Field className="pt-2">
                                    <FieldLabel
                                        htmlFor={`line-restrict-${index}`}
                                    >
                                        Restriction override reason
                                    </FieldLabel>
                                    <Input
                                        id={`line-restrict-${index}`}
                                        value={line.restriction_override_reason}
                                        onChange={(e) =>
                                            onChange({
                                                restriction_override_reason:
                                                    e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            )}
                    </>
                ) : (
                    <p className="text-muted-foreground">
                        Select dates, room type, and rate plan for a live server
                        quote.
                    </p>
                )}
            </div>
        </Card>
    );
}
