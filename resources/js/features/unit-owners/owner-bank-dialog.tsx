import { useState } from 'react';
import { update } from '@/actions/App/Http/Controllers/Owners/UnitOwnerBankController';
import InputError from '@/components/app/input-error';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import type { UnitOwnerRow } from '@/features/unit-owners/types';
import { useRefusableForm } from '@/hooks/use-refusable-form';

export function OwnerBankDialog({
    property,
    owner,
    onClose,
}: {
    property: string;
    owner: UnitOwnerRow;
    onClose: () => void;
}) {
    const { bank } = owner;
    const form = useRefusableForm({
        bank_name: bank?.bankName ?? '',
        account_name: bank?.accountName ?? '',
        account_number: '',
        swift_code: bank?.swiftCode ?? '',
    });
    const [discard, setDiscard] = useState(false);

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    const fields = [
        { name: 'bank_name', label: 'Bank name' },
        { name: 'account_name', label: 'Account holder' },
        { name: 'account_number', label: 'Account number' },
        { name: 'swift_code', label: 'SWIFT code (optional)' },
    ] as const;

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 gap-5 overflow-y-auto pb-0 sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Bank details for {owner.name}</DialogTitle>
                    <DialogDescription>
                        {bank
                            ? `The saved account number is ${bank.accountNumberMasked}. Enter the full number again to save any change.`
                            : 'The account this owner is paid into. Only the last four digits are shown after saving.'}
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.send(
                            update({ property, unitOwner: owner.id }),
                            onClose,
                        );
                    }}
                >
                    {fields.map(({ name, label }) => (
                        <Field key={name}>
                            <FieldLabel htmlFor={`ub-${name}`}>
                                {label}
                            </FieldLabel>
                            <Input
                                id={`ub-${name}`}
                                autoComplete="off"
                                required={name !== 'swift_code'}
                                aria-invalid={Boolean(form.errors[name])}
                                value={form.data[name]}
                                onChange={(event) =>
                                    form.setData(name, event.target.value)
                                }
                            />
                            <InputError message={form.errors[name]} />
                        </Field>
                    ))}
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
                        onCancel={close}
                        label="Save bank details"
                    />
                </form>
                <UnsavedChangesDialog
                    open={discard}
                    onOpenChange={setDiscard}
                    onDiscard={onClose}
                />
            </DialogContent>
        </Dialog>
    );
}
