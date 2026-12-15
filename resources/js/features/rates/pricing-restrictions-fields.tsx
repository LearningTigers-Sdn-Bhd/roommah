import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export function PricingRestrictionsFields({
    isDayUse,
    minStay,
    maxStay,
    closedToArrival,
    closedToDeparture,
    stopSell,
    onChange,
}: {
    isDayUse: boolean;
    minStay: string;
    maxStay: string;
    closedToArrival: boolean;
    closedToDeparture: boolean;
    stopSell: boolean;
    onChange: (patch: {
        min_stay?: string;
        max_stay?: string;
        closed_to_arrival?: boolean;
        closed_to_departure?: boolean;
        stop_sell?: boolean;
    }) => void;
}) {
    return (
        <div className="space-y-4">
            {!isDayUse && (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field>
                        <FieldLabel htmlFor="min_stay">
                            Minimum stay (nights)
                        </FieldLabel>
                        <Input
                            id="min_stay"
                            type="number"
                            min={1}
                            max={365}
                            value={minStay}
                            onChange={(e) =>
                                onChange({ min_stay: e.target.value })
                            }
                        />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="max_stay">
                            Maximum stay (nights)
                        </FieldLabel>
                        <Input
                            id="max_stay"
                            type="number"
                            min={1}
                            max={365}
                            value={maxStay}
                            onChange={(e) =>
                                onChange({ max_stay: e.target.value })
                            }
                        />
                    </Field>
                </div>
            )}
            <div className="flex flex-wrap gap-4">
                {!isDayUse && (
                    <>
                        <Label
                            htmlFor="cta"
                            className="flex items-center gap-2 font-normal"
                        >
                            <Checkbox
                                id="cta"
                                checked={closedToArrival}
                                onCheckedChange={(on) =>
                                    onChange({ closed_to_arrival: on === true })
                                }
                            />
                            Closed to arrival
                        </Label>
                        <Label
                            htmlFor="ctd"
                            className="flex items-center gap-2 font-normal"
                        >
                            <Checkbox
                                id="ctd"
                                checked={closedToDeparture}
                                onCheckedChange={(on) =>
                                    onChange({
                                        closed_to_departure: on === true,
                                    })
                                }
                            />
                            Closed to departure
                        </Label>
                    </>
                )}
                <Label
                    htmlFor="stop_sell"
                    className="flex items-center gap-2 font-normal"
                >
                    <Checkbox
                        id="stop_sell"
                        checked={stopSell}
                        onCheckedChange={(on) =>
                            onChange({ stop_sell: on === true })
                        }
                    />
                    Stop sell
                </Label>
            </div>
        </div>
    );
}
