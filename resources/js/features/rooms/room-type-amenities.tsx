import { useState } from 'react';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { StatusBadge } from '@/components/app/status-badge';
import { FieldLabel } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { update } from '@/routes/rooms/room-types/amenities';

export function RoomTypeAmenities({
    property,
    roomType,
    amenities,
    editable,
}: {
    property: string;
    roomType: number;
    amenities: App.Data.Platform.AmenityPickerData;
    editable: boolean;
}) {
    const form = useRefusableForm({});
    const [target, setTarget] = useState<number>();
    const selected = new Set(amenities.selected_ids);
    return (
        <section className="min-w-0 rounded-xl border bg-card p-4 shadow-xs sm:p-6">
            <FormSection
                title="Amenities"
                description={editable ? 'Changes save immediately.' : undefined}
            >
                {amenities.amenities.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        No room amenities available.
                    </p>
                )}
                <div className="divide-y">
                    {amenities.amenities.map((item) => (
                        <div key={item.id} className="space-y-2 py-3">
                            <div className="flex items-center justify-between gap-3">
                                <FieldLabel
                                    htmlFor={'amenity-' + item.id}
                                    className="min-w-0 flex-wrap wrap-anywhere"
                                >
                                    <span>
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            {item.category}
                                        </span>
                                        {item.name}
                                    </span>
                                    {!item.active && (
                                        <StatusBadge>Retired</StatusBadge>
                                    )}
                                </FieldLabel>
                                <Switch
                                    id={'amenity-' + item.id}
                                    disabled={!editable || form.processing}
                                    checked={selected.has(item.id)}
                                    onCheckedChange={(active) => {
                                        setTarget(item.id);
                                        form.clearErrors();
                                        form.transform(() => ({
                                            amenity_id: item.id,
                                            active,
                                        }));
                                        form.send(
                                            update({ property, roomType }),
                                        );
                                    }}
                                />
                            </div>
                            {target === item.id && (
                                <>
                                    <InputError
                                        role="alert"
                                        message={form.refusal}
                                    />
                                    {Object.entries<string>(form.errors).map(
                                        ([key, message]) => (
                                            <InputError
                                                role="alert"
                                                key={key}
                                                message={message}
                                            />
                                        ),
                                    )}
                                </>
                            )}
                        </div>
                    ))}
                </div>
            </FormSection>
        </section>
    );
}
