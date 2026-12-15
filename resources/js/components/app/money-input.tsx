import type { ComponentProps } from 'react';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
    InputGroupText,
} from '@/components/ui/input-group';

type Props = Omit<
    ComponentProps<'input'>,
    'type' | 'inputMode' | 'value' | 'onChange' | 'defaultValue'
> & {
    value: string;
    onValueChange: (value: string) => void;
    currency: string;
    decimals: number;
};
export function MoneyInput({
    currency,
    decimals,
    value,
    onValueChange,
    ...props
}: Props) {
    return (
        <InputGroup>
            <InputGroupInput
                {...props}
                type="text"
                inputMode={decimals ? 'decimal' : 'numeric'}
                value={value}
                onChange={(event) => onValueChange(event.target.value)}
            />
            <InputGroupAddon>
                <InputGroupText>{currency}</InputGroupText>
            </InputGroupAddon>
        </InputGroup>
    );
}
