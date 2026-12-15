import { ArrowLeft, ArrowRight, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { RoomConfirmation } from '@/features/rooms/room-confirmation';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { destroy, reorder, store } from '@/routes/rooms/room-types/photos';

type Photo = App.Data.Rooms.RoomTypePhotoData;
export type PhotoProps = {
    photos: Photo[];
    photoLimit: number;
    photoMaxKb: number;
};
export function RoomTypePhotos({
    property,
    roomType,
    photos,
    photoLimit,
    photoMaxKb,
    editable,
}: PhotoProps & {
    property: string;
    roomType: number;
    editable: boolean;
}) {
    const [removing, setRemoving] = useState<Photo | null>(null);
    const input = useRef<HTMLInputElement>(null);
    const upload = useRefusableForm<{ photos: File[] }>({ photos: [] });
    const sorting = useRefusableForm({});
    const busy = upload.processing || sorting.processing;
    function move(index: number, to: number) {
        const order = photos.map((photo) => photo.id);
        [order[to], order[index]] = [order[index], order[to]];
        sorting.transform(() => ({ order }));
        sorting.send(reorder({ property, roomType }));
    }
    return (
        <section className="min-w-0 rounded-xl border bg-card p-4 shadow-xs sm:p-6">
            <FormSection
                title="Photos"
                description={photos.length + ' of ' + photoLimit + ' photos'}
            >
                {photos.length > 0 && (
                    <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        {photos.map((photo, index) => (
                            <li className="min-w-0 space-y-2" key={photo.id}>
                                <img
                                    className="aspect-video w-full rounded-md border object-cover"
                                    loading="lazy"
                                    src={photo.url}
                                    alt={photo.name}
                                />
                                <p
                                    className="truncate text-xs text-muted-foreground"
                                    title={photo.name}
                                >
                                    {photo.name}
                                </p>
                                {editable && (
                                    <div className="flex items-center gap-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            disabled={busy || index === 0}
                                            aria-label={
                                                'Move ' +
                                                photo.name +
                                                ' earlier'
                                            }
                                            onClick={() =>
                                                move(index, index - 1)
                                            }
                                        >
                                            <ArrowLeft />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            disabled={
                                                busy ||
                                                index === photos.length - 1
                                            }
                                            aria-label={
                                                'Move ' + photo.name + ' later'
                                            }
                                            onClick={() =>
                                                move(index, index + 1)
                                            }
                                        >
                                            <ArrowRight />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="ml-auto"
                                            disabled={busy}
                                            aria-label={'Remove ' + photo.name}
                                            onClick={() => setRemoving(photo)}
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <InputError role="alert" message={sorting.refusal} />
                {Object.entries<string>(sorting.errors).map(
                    ([key, message]) => (
                        <InputError key={key} role="alert" message={message} />
                    ),
                )}
                {editable && photos.length < photoLimit && (
                    <form
                        className="grid min-w-0 grid-cols-1 gap-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            upload.send(store({ property, roomType }), () => {
                                if (input.current) input.current.value = '';
                                upload.setData('photos', []);
                            });
                        }}
                    >
                        <Field>
                            <FieldLabel htmlFor="photos">Add photos</FieldLabel>
                            <Input
                                ref={input}
                                id="photos"
                                name="photos[]"
                                type="file"
                                multiple
                                accept="image/jpeg,image/png,image/webp"
                                aria-describedby="photo-limits"
                                aria-invalid={upload.hasErrors}
                                disabled={busy}
                                onChange={(event) => {
                                    upload.clearErrors();
                                    upload.setData(
                                        'photos',
                                        Array.from(event.target.files ?? []),
                                    );
                                }}
                            />
                            <p
                                id="photo-limits"
                                className="text-sm text-muted-foreground"
                            >
                                JPEG, PNG or WebP, up to {photoMaxKb} KB each.
                            </p>
                            <InputError role="alert" message={upload.refusal} />
                            {Object.entries(upload.errors).map(
                                ([key, message]) => (
                                    <InputError
                                        role="alert"
                                        key={key}
                                        message={message}
                                    />
                                ),
                            )}
                        </Field>
                        <Button
                            className="w-fit"
                            disabled={busy || !upload.data.photos.length}
                        >
                            {upload.processing ? 'Uploading…' : 'Upload photos'}
                        </Button>
                    </form>
                )}
            </FormSection>
            {editable && removing && (
                <RoomConfirmation
                    title={'Remove ' + removing.name + '?'}
                    description="This permanently removes the photo from the room type."
                    label="Remove photo"
                    route={destroy({ property, roomType, photo: removing.id })}
                    onClose={() => setRemoving(null)}
                />
            )}
        </section>
    );
}
