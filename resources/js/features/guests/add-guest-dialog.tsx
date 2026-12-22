import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { useForm } from '@inertiajs/react';
import { Plus, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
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
import {
    DuplicateWarning,
    type MatchCriteria,
} from '@/features/guests/duplicate-warning';
import { Field } from '@/features/guests/field';
import { MyKadScanner } from '@/features/guests/mykad';
import { store } from '@/routes/guests';

export function AddGuestDialog({
    property,
    countries,
}: {
    property: string;
    countries: { value: string; label: string }[];
}) {
    const [open, setOpen] = useState(false);
    const [discarding, setDiscarding] = useState(false);
    const [criteria, setCriteria] = useState<MatchCriteria>({});
    const form = useForm({
        full_name: '',
        phone: '',
        email: '',
        nationality_code: '',
    });
    const check = () =>
        setCriteria({
            name: form.data.full_name,
            email: form.data.email,
            phone: form.data.phone,
        });
    function close() {
        if (form.processing) return;
        if (form.isDirty) {
            setDiscarding(true);
            return;
        }
        discard();
    }

    function discard() {
        form.reset();
        form.clearErrors();
        setCriteria({});
        setOpen(false);
    }

    return (
        <>
            <Button onClick={() => setOpen(true)}>
                <Plus /> Add guest
            </Button>
            <Dialog
                open={open}
                onOpenChange={(next) => (next ? setOpen(true) : close())}
            >
                <DialogContent className="max-h-[90dvh] overflow-y-auto">
                    <DialogHeader icon={<UserPlus />}>
                        <DialogTitle>Add guest</DialogTitle>
                        <DialogDescription>
                            Only the name is required. You can add the rest on
                            the guest’s profile.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        className="grid gap-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(store(property).url);
                        }}
                    >
                        <MyKadScanner
                            onScan={(card) => {
                                form.setData((data) => ({
                                    ...data,
                                    full_name: card.name,
                                    nationality_code: 'MY',
                                }));
                                setCriteria({ name: card.name });
                            }}
                        />
                        <Field label="Full name" error={form.errors.full_name}>
                            <Input
                                autoFocus
                                required
                                maxLength={150}
                                autoComplete="off"
                                placeholder="Aisyah binti Rahman"
                                value={form.data.full_name}
                                aria-invalid={!!form.errors.full_name}
                                onBlur={check}
                                onChange={(e) =>
                                    form.setData('full_name', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Phone"
                            hint="Without a country code it is read as a local number."
                            error={form.errors.phone}
                        >
                            <Input
                                type="tel"
                                maxLength={30}
                                autoComplete="off"
                                placeholder="012-345 6789"
                                value={form.data.phone}
                                aria-invalid={!!form.errors.phone}
                                onBlur={check}
                                onChange={(e) =>
                                    form.setData('phone', e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Email" error={form.errors.email}>
                            <Input
                                type="email"
                                maxLength={255}
                                autoComplete="off"
                                placeholder="guest@example.com"
                                value={form.data.email}
                                aria-invalid={!!form.errors.email}
                                onBlur={check}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Nationality"
                            error={form.errors.nationality_code}
                        >
                            <Combobox
                                label="Nationality"
                                placeholder="Choose a country"
                                options={countries}
                                value={form.data.nationality_code}
                                onValueChange={(value) =>
                                    form.setData('nationality_code', value)
                                }
                            />
                        </Field>
                        <DuplicateWarning
                            property={property}
                            criteria={criteria}
                        />
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={close}
                            >
                                Cancel
                            </Button>
                            <Button disabled={form.processing}>
                                {form.processing && <Spinner />}
                                Add guest
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            <UnsavedChangesDialog
                open={discarding}
                onOpenChange={setDiscarding}
                onDiscard={discard}
            />
        </>
    );
}
