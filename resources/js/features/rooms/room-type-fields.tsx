import type { InertiaForm } from '@inertiajs/react';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { Field, FieldDescription, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type {
    RoomTypeInput,
    RoomTypeOptions,
} from '@/features/rooms/room-type-form';

const occupancy = [
    ['max_adults', 'Max adults', 1],
    ['max_children', 'Max children', 0],
    ['base_occupancy', 'Guests included', 1],
] as const;
const policies = [
    ['smoking_allowed', 'Smoking allowed'],
    ['pets_allowed', 'Pets allowed'],
] as const;
export function RoomTypeFields({
    form,
    sellUnits,
    disabled,
}: {
    form: InertiaForm<RoomTypeInput>;
    sellUnits: RoomTypeOptions['sellUnits'];
    disabled?: boolean;
}) {
    const { data, setData, errors } = form;
    function field(key: keyof RoomTypeInput) {
        return {
            id: key,
            name: key,
            disabled,
            'aria-invalid': !!errors[key],
            'aria-describedby': errors[key] ? key + '-error' : undefined,
        };
    }
    function error(key: keyof RoomTypeInput) {
        return (
            <InputError
                role="alert"
                id={key + '-error'}
                message={errors[key]}
            />
        );
    }
    return (
        <>
            <FormSection title="Room type details">
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field>
                        <FieldLabel htmlFor="name">Name</FieldLabel>
                        <Input
                            {...field('name')}
                            required
                            maxLength={100}
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                        />
                        {error('name')}
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="print_label">
                            Print label (optional)
                        </FieldLabel>
                        <Input
                            {...field('print_label')}
                            maxLength={12}
                            value={data.print_label}
                            onChange={(event) =>
                                setData('print_label', event.target.value)
                            }
                        />
                        {error('print_label')}
                    </Field>
                </div>
                <Field>
                    <FieldLabel htmlFor="sell_unit">Sold as</FieldLabel>
                    <EnumSelect
                        {...field('sell_unit')}
                        disabled={disabled || sellUnits.length === 1}
                        options={sellUnits}
                        value={data.sell_unit}
                        onValueChange={(value) => setData('sell_unit', value)}
                    />
                    <FieldDescription>
                        {
                            sellUnits.find(
                                (unit) => unit.value === data.sell_unit,
                            )?.description
                        }
                    </FieldDescription>
                    {error('sell_unit')}
                </Field>
                <Field>
                    <FieldLabel htmlFor="description">
                        Description (optional)
                    </FieldLabel>
                    <Textarea
                        {...field('description')}
                        maxLength={2000}
                        value={data.description}
                        onChange={(event) =>
                            setData('description', event.target.value)
                        }
                    />
                    {error('description')}
                </Field>
            </FormSection>
            <FormSection title="Occupancy">
                <div className="grid gap-3 sm:grid-cols-3">
                    {occupancy.map(([key, label, min]) => (
                        <Field key={key}>
                            <FieldLabel htmlFor={key}>{label}</FieldLabel>
                            <Input
                                {...field(key)}
                                type="number"
                                required
                                min={min}
                                max={key === 'base_occupancy' ? undefined : 50}
                                value={data[key]}
                                onChange={(event) =>
                                    setData(key, event.target.value)
                                }
                            />
                            {error(key)}
                        </Field>
                    ))}
                </div>
            </FormSection>
            <FormSection title="Room policies">
                <div className="grid gap-4 sm:grid-cols-2">
                    {policies.map(([key, label]) => (
                        <Field key={key}>
                            <div className="flex min-h-9 items-center justify-between gap-2">
                                <FieldLabel htmlFor={key}>{label}</FieldLabel>
                                <Switch
                                    {...field(key)}
                                    checked={data[key]}
                                    onCheckedChange={(checked) =>
                                        setData(key, checked)
                                    }
                                />
                            </div>
                            {error(key)}
                        </Field>
                    ))}
                </div>
            </FormSection>
        </>
    );
}
