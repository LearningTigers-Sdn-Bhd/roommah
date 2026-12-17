import {
    Children,
    isValidElement,
    useEffect,
    useRef,
    useState,
    type ComponentProps,
    type ReactNode,
} from 'react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

/** Radix refuses an empty item value, and forms use "" for "none". */
const NONE = '__none';

type Value = string | number;
type Props = Omit<
    ComponentProps<typeof SelectTrigger>,
    'value' | 'defaultValue' | 'onChange' | 'name' | 'children'
> & {
    name?: string;
    value?: Value;
    defaultValue?: Value;
    required?: boolean;
    onChange?: (event: {
        target: { value: string };
        currentTarget: { value: string };
    }) => void;
    /** `<option>` elements, as for a native select. */
    children: ReactNode;
};

type Option = { value?: Value; disabled?: boolean; children: ReactNode };

/** The app's dropdown, taking the props a native `<select>` takes. */
export function SelectBox({
    name,
    value,
    defaultValue,
    required,
    disabled,
    onChange,
    className,
    children,
    ...trigger
}: Props) {
    const options = Children.toArray(children).flatMap((child) =>
        isValidElement<Option>(child) ? [child.props] : [],
    );
    // Like a native select, start on the first option when nothing is given.
    const initial = String(defaultValue ?? options[0]?.value ?? '');
    const [own, setOwn] = useState(initial);
    const current = value === undefined ? own : String(value);
    const field = useRef<HTMLInputElement>(null);

    useEffect(() => {
        const form = field.current?.form;
        const reset = () => setOwn(initial);
        form?.addEventListener('reset', reset);
        return () => form?.removeEventListener('reset', reset);
    }, [initial]);

    return (
        <span className="relative grid min-w-0">
            <Select
                value={current || NONE}
                disabled={disabled}
                onValueChange={(next) => {
                    const chosen = next === NONE ? '' : next;
                    setOwn(chosen);
                    onChange?.({
                        target: { value: chosen },
                        currentTarget: { value: chosen },
                    });
                }}
            >
                <SelectTrigger
                    {...trigger}
                    className={cn(
                        'w-full min-w-0 cursor-pointer bg-background text-left font-normal *:data-[slot=select-value]:truncate',
                        className,
                    )}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent className="max-h-72 rounded-xl">
                    {options.map((option) => (
                        <SelectItem
                            key={String(option.value)}
                            value={String(option.value ?? '') || NONE}
                            disabled={option.disabled}
                            className="cursor-pointer rounded-lg"
                        >
                            {option.children}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {(name || required) && (
                // Carries the value into plain forms, and lets the browser check `required`.
                <input
                    ref={field}
                    tabIndex={-1}
                    aria-hidden="true"
                    className="pointer-events-none absolute bottom-0 left-1/2 size-px opacity-0"
                    name={name}
                    required={required}
                    disabled={disabled}
                    value={current}
                    onChange={() => {}}
                />
            )}
        </span>
    );
}
