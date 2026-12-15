import { Head, router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    destroy,
    reorder,
    store,
} from '@/actions/App/Http/Controllers/Property/PropertyPhotoController';
import { EmptyState } from '@/components/app/empty-state';
import { ConfirmButton } from '@/components/app/confirm-button';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { Button } from '@/components/ui/button';
import { useSetupAccess } from '@/hooks/use-setup-access';

type PhotoItem = {
    id: number;
    url: string;
    mime_type: string | null;
    size: number;
    order: number;
};

type Props = {
    photos: PhotoItem[];
    limit: number;
};

export default function PropertySettingsPhotos({ photos, limit }: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const inputRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);

    function handleUpload(files: FileList | null) {
        if (!files || files.length === 0 || !editable) return;
        setUploading(true);
        router.post(
            store.url(propertyCode),
            { photos: Array.from(files) },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => {
                    setUploading(false);
                    if (inputRef.current) inputRef.current.value = '';
                },
            },
        );
    }

    function movePhoto(index: number, direction: -1 | 1) {
        const target = index + direction;
        if (target < 0 || target >= photos.length) return;
        const order = photos.map((p) => p.id);
        [order[index], order[target]] = [order[target], order[index]];
        router.put(
            reorder.url(propertyCode),
            { order },
            { preserveScroll: true },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Property photos" />
            <PropertySettingsNav />
            <PageHeader
                title="Property photos"
                description={`Upload up to ${limit} photos shown on the booking website and channels (${photos.length}/${limit}).`}
                actions={
                    editable &&
                    photos.length < limit && (
                        <>
                            <input
                                ref={inputRef}
                                type="file"
                                accept="image/*"
                                multiple
                                className="hidden"
                                onChange={(e) => handleUpload(e.target.files)}
                            />
                            <Button
                                type="button"
                                disabled={uploading}
                                onClick={() => inputRef.current?.click()}
                            >
                                <Upload />
                                {uploading ? 'Uploading...' : 'Upload photos'}
                            </Button>
                        </>
                    )
                }
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            {photos.length === 0 ? (
                <EmptyState
                    title="No property photos yet"
                    description={
                        editable
                            ? 'Upload photos of your property exterior, lobby and facilities.'
                            : undefined
                    }
                />
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {photos.map((photo, index) => (
                        <div
                            key={photo.id}
                            className="overflow-hidden rounded-lg border bg-card"
                        >
                            <div className="aspect-video bg-muted">
                                <img
                                    src={photo.url}
                                    alt={`Property photo ${index + 1}`}
                                    className="h-full w-full object-cover"
                                />
                            </div>
                            <div className="flex items-center justify-between gap-2 p-2.5">
                                <span className="text-xs text-muted-foreground">
                                    #{index + 1}
                                </span>
                                {editable && (
                                    <div className="flex items-center gap-1">
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            disabled={index === 0}
                                            aria-label={`Move photo ${index + 1} earlier`}
                                            onClick={() => movePhoto(index, -1)}
                                        >
                                            <ArrowLeft className="size-4" />
                                        </Button>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            disabled={
                                                index === photos.length - 1
                                            }
                                            aria-label={`Move photo ${index + 1} later`}
                                            onClick={() => movePhoto(index, 1)}
                                        >
                                            <ArrowRight className="size-4" />
                                        </Button>
                                        <ConfirmButton
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Remove photo ${index + 1}`}
                                            title={`Remove photo ${index + 1}?`}
                                            description="The photo is deleted and no longer shown on the booking website."
                                            confirmLabel="Remove photo"
                                            onConfirm={() =>
                                                router.delete(
                                                    destroy.url({
                                                        property: propertyCode,
                                                        media: photo.id,
                                                    }),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </ConfirmButton>
                                    </div>
                                )}
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
