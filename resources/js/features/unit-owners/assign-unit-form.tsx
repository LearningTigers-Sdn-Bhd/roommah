import { store } from '@/actions/App/Http/Controllers/Owners/RoomOwnershipController';
import { DatePicker } from '@/components/app/date-picker';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { OwnableRoom } from '@/features/unit-owners/types';
import { useRefusableForm } from '@/hooks/use-refusable-form';

export function AssignUnitForm({
    property,
    ownerId,
    rooms,
    defaultShare,
    today,
}: {
    property: string;
    ownerId: number;
    rooms: OwnableRoom[];
    defaultShare: string | null;
    today: string;
}) {
    const form = useRefusableForm({
        room_id: '',
        starts_on: today as string | null,
        ends_on: null as string | null,
        owner_share_percent: defaultShare ?? '',
    });

    if (rooms.length === 0) {
        return (
            <FormSection title="Assign a unit">
                <p className="text-sm text-muted-foreground">
                    Every room already has an owner. End an ownership first, or
                    add a room.
                </p>
            </FormSection>
        );
    }

    return (
        <form
            noValidate
            onSubmit={(event) => {
                event.preventDefault();
                form.send(store({ property, unitOwner: ownerId }));
            }}
        >
            <FormSection title="Assign a unit">
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field>
                        <FieldLabel htmlFor="au-room">Room</FieldLabel>
                        <EnumSelect
                            id="au-room"
                            placeholder="Choose a room"
                            aria-invalid={Boolean(form.errors.room_id)}
                            value={form.data.room_id}
                            options={rooms.map((room) => ({
                                value: String(room.id),
                                label: `${room.number} · ${room.roomTypeName}`,
                            }))}
                            onValueChange={(value) => {
                                const room = rooms.find(
                                    ({ id }) => String(id) === value,
                                );
                                form.setData({
                                    ...form.data,
                                    room_id: value,
                                    starts_on: room?.availableFrom ?? today,
                                });
                            }}
                        />
                        <InputError message={form.errors.room_id} />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="au-share">
                            Owner share (%)
                        </FieldLabel>
                        <Input
                            id="au-share"
                            inputMode="decimal"
                            aria-invalid={Boolean(
                                form.errors.owner_share_percent,
                            )}
                            value={form.data.owner_share_percent}
                            onChange={(event) =>
                                form.setData(
                                    'owner_share_percent',
                                    event.target.value,
                                )
                            }
                        />
                        <InputError message={form.errors.owner_share_percent} />
                    </Field>
                    <div className="grid content-start gap-2">
                        <p className="text-sm font-medium">First night owned</p>
                        <DatePicker
                            label="First night owned"
                            businessDate={today}
                            value={form.data.starts_on}
                            onValueChange={(value) =>
                                form.setData('starts_on', value)
                            }
                        />
                        <InputError message={form.errors.starts_on} />
                    </div>
                    <div className="grid content-start gap-2">
                        <p className="text-sm font-medium">
                            Last night owned (optional)
                        </p>
                        <DatePicker
                            label="No end date"
                            businessDate={today}
                            value={form.data.ends_on}
                            onValueChange={(value) =>
                                form.setData('ends_on', value)
                            }
                        />
                        <InputError message={form.errors.ends_on} />
                    </div>
                </div>
                <InputError role="alert" message={form.refusal} />
                <Button
                    type="submit"
                    className="justify-self-start"
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />}
                    Assign unit
                </Button>
            </FormSection>
        </form>
    );
}
