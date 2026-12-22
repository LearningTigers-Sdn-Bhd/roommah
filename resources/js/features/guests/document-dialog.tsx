import { useForm } from '@inertiajs/react';
import { IdCard } from 'lucide-react';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Field } from '@/features/guests/field';
import { MyKadScanner } from '@/features/guests/mykad';
import { ScanThumbnail } from '@/features/guests/scan-thumbnail';
import documents from '@/routes/guests/documents';

export type DocumentFormOptions = {
    types: EnumOption[];
    countries: EnumOption[];
};

const placeholders: Record<string, string> = {
    mykad: '900101-14-1234',
    passport: 'A12345678',
};

/** Adds or edits one ID document. `number` is the full number, already revealed for an edit. */
export function DocumentDialog({
    property,
    guest,
    document,
    number,
    options,
    onClose,
}: {
    property: string;
    guest: App.Data.Guests.GuestData;
    document: App.Data.Guests.GuestIdentityDocumentData | null;
    number: string;
    options: DocumentFormOptions;
    onClose: () => void;
}) {
    const form = useForm({
        type: document?.type ?? 'mykad',
        number,
        issuing_country_code:
            document?.issuingCountryCode ?? guest.nationalityCode ?? 'MY',
        expires_on: document?.expiresOn ?? '',
        front_scan: null as File | null,
        back_scan: null as File | null,
        remove_front_scan: false,
        remove_back_scan: false,
    });
    const errors = form.errors;
    const params = { property, guest: guest.id };
    function close() {
        if (form.processing) return;
        if (form.isDirty && !window.confirm('Discard what you typed?')) return;
        onClose();
    }
    function submit(event: React.FormEvent) {
        event.preventDefault();
        // PHP reads files only from POST, so an update is spoofed.
        if (document) form.transform((data) => ({ ...data, _method: 'put' }));
        form.post(
            document
                ? documents.update({ ...params, document: document.id }).url
                : documents.store(params).url,
            { forceFormData: true, preserveScroll: true, onSuccess: onClose },
        );
    }
    const scan = (side: 'front' | 'back', label: string, saved: boolean) => (
        <div className="grid gap-1.5">
            <Field
                label={label}
                hint="JPEG, PNG, WebP or PDF, up to 10 MB."
                error={errors[`${side}_scan`]}
            >
                <Input
                    type="file"
                    accept="image/jpeg,image/png,image/webp,application/pdf"
                    onChange={(event) =>
                        form.setData(
                            `${side}_scan`,
                            event.target.files?.[0] ?? null,
                        )
                    }
                />
            </Field>
            {saved && !form.data[`${side}_scan`] && document && (
                <div className="flex flex-wrap items-center gap-3">
                    <ScanThumbnail
                        url={
                            documents.scan({
                                ...params,
                                document: document.id,
                                scan: side,
                            }).url
                        }
                        label={side === 'front' ? 'Front' : 'Back'}
                    />
                    <label className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Checkbox
                            checked={form.data[`remove_${side}_scan`]}
                            onCheckedChange={(checked) =>
                                form.setData(
                                    `remove_${side}_scan`,
                                    checked === true,
                                )
                            }
                        />
                        Remove the saved {side} scan
                    </label>
                </div>
            )}
        </div>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader icon={<IdCard />}>
                    <DialogTitle>
                        {document ? 'Edit ID document' : 'Add ID document'}
                    </DialogTitle>
                    <DialogDescription>
                        {guest.fullName}. Type the IC or passport number. Scans
                        are optional.
                    </DialogDescription>
                </DialogHeader>
                <form className="grid gap-4" onSubmit={submit}>
                    <MyKadScanner
                        onScan={(card) =>
                            form.setData((data) => ({
                                ...data,
                                type: 'mykad',
                                number: card.icNumber,
                                issuing_country_code: 'MY',
                                front_scan: card.photo ?? data.front_scan,
                            }))
                        }
                    />
                    <Field label="Document type" error={errors.type}>
                        <EnumSelect
                            aria-label="Document type"
                            options={options.types}
                            value={form.data.type}
                            onValueChange={(value) =>
                                form.setData('type', value)
                            }
                        />
                    </Field>
                    <Field
                        label="Number"
                        hint="Spaces and dashes are ignored."
                        error={errors.number}
                    >
                        <Input
                            autoFocus
                            required
                            maxLength={40}
                            autoComplete="off"
                            placeholder={placeholders[form.data.type]}
                            value={form.data.number}
                            aria-invalid={!!errors.number}
                            onChange={(event) =>
                                form.setData('number', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Issuing country"
                        error={errors.issuing_country_code}
                    >
                        <Combobox
                            label="Issuing country"
                            placeholder="Choose a country"
                            options={options.countries}
                            value={form.data.issuing_country_code}
                            onValueChange={(value) =>
                                form.setData('issuing_country_code', value)
                            }
                        />
                    </Field>
                    <Field label="Expiry date" error={errors.expires_on}>
                        <Input
                            type="date"
                            value={form.data.expires_on}
                            onChange={(event) =>
                                form.setData('expires_on', event.target.value)
                            }
                        />
                    </Field>
                    {scan('front', 'Front scan', !!document?.hasFrontScan)}
                    {scan('back', 'Back scan', !!document?.hasBackScan)}
                    {form.progress && (
                        <p aria-live="polite" className="text-sm">
                            Uploading {form.progress.percentage}%
                        </p>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Cancel
                        </Button>
                        <Button disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {document ? 'Save document' : 'Add document'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
