import { CircleEllipsis, TriangleAlert, User, Wrench } from 'lucide-react';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { FieldLabel } from '@/components/ui/field';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import type { BlockOptions } from '@/features/rooms/room-block-form';

export const reasonIcons: Record<
    App.Enums.Rooms.RoomBlockReason,
    typeof Wrench
> = {
    maintenance: Wrench,
    owner_use: User,
    out_of_order: TriangleAlert,
    other: CircleEllipsis,
};

export function BlockReasons({
    reasons,
    value,
    error,
    onChange,
}: {
    reasons: BlockOptions['reasons'];
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <FormSection title="Reason">
            <RadioGroup
                aria-label="Reason"
                value={value}
                onValueChange={onChange}
                className="grid-cols-2 gap-2 sm:grid-cols-4"
            >
                {reasons.map((reason) => {
                    const Icon = reasonIcons[reason.value];
                    return (
                        <FieldLabel
                            key={reason.value}
                            htmlFor={'reason-' + reason.value}
                            className="relative w-full! cursor-pointer flex-col items-center gap-2 rounded-xl border p-3 text-center hover:bg-muted/50 has-focus-visible:ring-2 has-focus-visible:ring-ring has-data-[state=checked]:border-primary has-data-[state=checked]:bg-primary/5"
                        >
                            <RadioGroupItem
                                id={'reason-' + reason.value}
                                value={reason.value}
                                aria-invalid={!!error}
                                className="absolute top-2 right-2"
                            />
                            <Icon className="size-5" aria-hidden />
                            {reason.label}
                        </FieldLabel>
                    );
                })}
            </RadioGroup>
            <InputError role="alert" message={error} />
        </FormSection>
    );
}
