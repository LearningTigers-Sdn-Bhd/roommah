import { GuestPicker, type PickedGuest } from '@/components/app/guest-picker';
import InputError from '@/components/app/input-error';
import { Card } from '@/components/ui/card';
import { Combobox } from '@/components/ui/combobox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

export type GuestDraft = {
    guest_id: number | null;
    full_name: string;
    email: string;
    phone: string;
    nationality_code: string;
};

export function CreateGuestSection({
    property,
    guest,
    picked,
    canManageGuests,
    countries,
    errors,
    onPick,
    onClearPick,
    onChange,
}: {
    property: string;
    guest: GuestDraft;
    picked: PickedGuest | null;
    canManageGuests: boolean;
    countries: { code: string; name: string }[];
    errors: Record<string, string | undefined>;
    onPick: (g: PickedGuest) => void;
    onClearPick: () => void;
    onChange: (next: Partial<GuestDraft>) => void;
}) {
    return (
        <Card className="min-w-0 gap-4 p-4 text-sm">
            <h2 className="text-base font-semibold">Primary guest / booker</h2>
            <GuestPicker
                property={property}
                selected={picked}
                onSelect={onPick}
                onClear={onClearPick}
            />
            {!picked && canManageGuests && (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field>
                        <FieldLabel htmlFor="guest_full_name">
                            Full name
                        </FieldLabel>
                        <Input
                            id="guest_full_name"
                            required
                            maxLength={150}
                            value={guest.full_name}
                            onChange={(e) =>
                                onChange({ full_name: e.target.value })
                            }
                        />
                        <InputError
                            role="alert"
                            message={errors['guests.0.full_name']}
                        />
                    </Field>
                    <Field>
                        <FieldLabel asChild>
                            <span>Nationality</span>
                        </FieldLabel>
                        <Combobox
                            label="Nationality"
                            placeholder="Select nationality"
                            value={guest.nationality_code}
                            options={countries.map((c) => ({
                                value: c.code,
                                label: c.name,
                            }))}
                            onValueChange={(value) =>
                                onChange({ nationality_code: value })
                            }
                        />
                        <InputError
                            role="alert"
                            message={errors['guests.0.nationality_code']}
                        />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="guest_email">
                            Email (optional)
                        </FieldLabel>
                        <Input
                            id="guest_email"
                            type="email"
                            value={guest.email}
                            onChange={(e) =>
                                onChange({ email: e.target.value })
                            }
                        />
                        <InputError
                            role="alert"
                            message={errors['guests.0.email']}
                        />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="guest_phone">
                            Phone (optional)
                        </FieldLabel>
                        <Input
                            id="guest_phone"
                            value={guest.phone}
                            onChange={(e) =>
                                onChange({ phone: e.target.value })
                            }
                        />
                        <InputError
                            role="alert"
                            message={errors['guests.0.phone']}
                        />
                    </Field>
                </div>
            )}
            {!picked && !canManageGuests && (
                <p className="text-xs text-muted-foreground">
                    Search and select an existing guest. Creating new guest
                    profiles requires guest manage permission.
                </p>
            )}
            <InputError role="alert" message={errors['guests.0.guest_id']} />
        </Card>
    );
}
