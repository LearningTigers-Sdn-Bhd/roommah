import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Catalogues/BankAccountController';
import { FormSection } from '@/components/app/form-section';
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
import { Switch } from '@/components/ui/switch';
import type { BankAccountRecord } from '@/features/catalogues/types';

type Props = {
    property: string;
    account?: BankAccountRecord;
    onClose: () => void;
};

export function BankAccountDialog({ property, account, onClose }: Props) {
    const form = useRefusableForm({
        bank_name: account?.bank_name ?? '',
        account_name: account?.account_name ?? '',
        account_number: account?.account_number ?? '',
        swift_code: account?.swift_code ?? '',
        active: account?.active ?? true,
    });
    const [discard, setDiscard] = useState(false);

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 gap-5 overflow-y-auto pb-0 sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {account ? 'Edit bank account' : 'Add bank account'}
                    </DialogTitle>
                    <DialogDescription>
                        Bank details shown on invoices and payment instructions.
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid min-w-0 gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing) return;
                        form.send(
                            account
                                ? update({
                                      property,
                                      bankAccount: account.id,
                                  })
                                : store(property),
                            onClose,
                        );
                    }}
                >
                    <FormSection title="Account details">
                        <div className="grid gap-3">
                            <Field>
                                <FieldLabel htmlFor="ba-bank">
                                    Bank name
                                </FieldLabel>
                                <Input
                                    id="ba-bank"
                                    value={form.data.bank_name}
                                    aria-invalid={Boolean(
                                        form.errors.bank_name,
                                    )}
                                    onChange={(e) =>
                                        form.setData(
                                            'bank_name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError message={form.errors.bank_name} />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="ba-holder">
                                    Account holder name
                                </FieldLabel>
                                <Input
                                    id="ba-holder"
                                    value={form.data.account_name}
                                    aria-invalid={Boolean(
                                        form.errors.account_name,
                                    )}
                                    onChange={(e) =>
                                        form.setData(
                                            'account_name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    message={form.errors.account_name}
                                />
                            </Field>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field>
                                    <FieldLabel htmlFor="ba-number">
                                        Account number
                                    </FieldLabel>
                                    <Input
                                        id="ba-number"
                                        value={form.data.account_number}
                                        aria-invalid={Boolean(
                                            form.errors.account_number,
                                        )}
                                        onChange={(e) =>
                                            form.setData(
                                                'account_number',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <InputError
                                        message={form.errors.account_number}
                                    />
                                </Field>
                                <Field>
                                    <FieldLabel htmlFor="ba-swift">
                                        SWIFT / BIC (optional)
                                    </FieldLabel>
                                    <Input
                                        id="ba-swift"
                                        value={form.data.swift_code}
                                        aria-invalid={Boolean(
                                            form.errors.swift_code,
                                        )}
                                        onChange={(e) =>
                                            form.setData(
                                                'swift_code',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.swift_code}
                                    />
                                </Field>
                            </div>
                            <Field>
                                <div className="flex min-h-8 items-center justify-between gap-2">
                                    <FieldLabel htmlFor="ba-active">
                                        Active
                                    </FieldLabel>
                                    <Switch
                                        id="ba-active"
                                        checked={form.data.active}
                                        onCheckedChange={(v) =>
                                            form.setData('active', v)
                                        }
                                    />
                                </div>
                            </Field>
                        </div>
                    </FormSection>
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
                        onCancel={close}
                        label={account ? 'Save changes' : 'Add bank account'}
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
