import type { LucideIcon } from 'lucide-react';
import type { ComponentProps } from 'react';
import InputError from '@/components/app/input-error';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Label } from '@/components/ui/label';

/** A labelled input with a leading icon, for the add partner dialogs. */
export function PartnerField({
    label,
    icon: Icon,
    error,
    id,
    ...input
}: ComponentProps<typeof InputGroupInput> & {
    label: string;
    icon: LucideIcon;
    error?: string;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <InputGroup className="h-10 rounded-lg">
                <InputGroupAddon>
                    <Icon />
                </InputGroupAddon>
                <InputGroupInput
                    id={id}
                    autoComplete="off"
                    aria-invalid={Boolean(error)}
                    required
                    {...input}
                />
            </InputGroup>
            <InputError message={error} />
        </div>
    );
}
