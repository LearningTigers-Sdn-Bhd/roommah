import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Search } from 'lucide-react';
import type { EnumOption } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/guest-requests';

export function PastStayPicker({
    property,
    stays,
    value,
    onChange,
    disabled,
}: {
    property: string;
    stays: EnumOption[];
    value: string | null;
    onChange: (value: string | null) => void;
    disabled: boolean;
}) {
    const search = useForm({ stay_reference: '' });
    const [searched, setSearched] = useState(false);
    return (
        <form
            className="grid min-w-0 gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                if (search.processing || disabled || searched) return;
                onChange(null);
                search.submit(index(property), {
                    only: ['matchedStays'],
                    preserveState: true,
                    preserveScroll: true,
                    preserveUrl: true,
                    replace: true,
                    onSuccess: () => setSearched(true),
                });
            }}
        >
            <Field className="min-w-0">
                <FieldLabel htmlFor="stay_reference">
                    Reservation reference
                </FieldLabel>
                <div className="flex min-w-0 gap-2">
                    <Input
                        id="stay_reference"
                        name="stay_reference"
                        required
                        maxLength={20}
                        aria-invalid={!!search.errors.stay_reference}
                        aria-describedby={
                            search.errors.stay_reference
                                ? 'reference-error'
                                : undefined
                        }
                        readOnly={search.processing || disabled || searched}
                        value={search.data.stay_reference}
                        onChange={(event) =>
                            search.setData('stay_reference', event.target.value)
                        }
                    />
                    {searched ? (
                        <Button
                            variant="outline"
                            type="button"
                            disabled={disabled}
                            onClick={() => {
                                search.setData('stay_reference', '');
                                setSearched(false);
                                onChange(null);
                            }}
                        >
                            Change
                        </Button>
                    ) : (
                        <Button
                            variant="outline"
                            type="submit"
                            disabled={search.processing || disabled}
                        >
                            {search.processing ? (
                                <Spinner />
                            ) : (
                                <Search aria-hidden />
                            )}{' '}
                            Find
                        </Button>
                    )}
                </div>
                <InputError
                    id="reference-error"
                    role="alert"
                    message={search.errors.stay_reference}
                />
            </Field>
            {searched &&
                (stays.length ? (
                    <Combobox
                        label="Checked-out stay"
                        placeholder="Select a checked-out stay"
                        options={stays}
                        value={value ?? ''}
                        onValueChange={onChange}
                        disabled={disabled}
                    />
                ) : (
                    <p className="text-sm text-muted-foreground" role="status">
                        No checked-out stay found. Check the full reservation
                        reference.
                    </p>
                ))}
        </form>
    );
}
