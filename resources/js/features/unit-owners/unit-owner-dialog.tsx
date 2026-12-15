import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Owners/UnitOwnerController';
import { EnumSelect } from '@/components/app/enum-select';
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
import { Textarea } from '@/components/ui/textarea';

type Option = { value: string; label: string };

export type UnitOwnerRow = {
    id: number;
    kind: string;
    name: string;
    identityNumber: string | null;
    gender: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    registrationNumber: string | null;
    picName: string | null;
    picIdentityNumber: string | null;
    picGender: string | null;
    picPhone: string | null;
    picEmail: string | null;
    notes: string | null;
    loginEmail: string | null;
    loginStatus: string | null;
    canResend: boolean;
    units: { contractId: number; roomNumber: string; sharePercent: string }[];
};

type Props = {
    property: string;
    owner?: UnitOwnerRow;
    kinds: Option[];
    genders: Option[];
    onClose: () => void;
};

export function UnitOwnerDialog({
    property,
    owner,
    kinds,
    genders,
    onClose,
}: Props) {
    const form = useForm({
        kind: owner?.kind ?? kinds[0]?.value ?? 'individual',
        name: owner?.name ?? '',
        identity_number: owner?.identityNumber ?? '',
        gender: owner?.gender ?? '',
        phone: owner?.phone ?? '',
        email: owner?.email ?? '',
        address: owner?.address ?? '',
        registration_number: owner?.registrationNumber ?? '',
        pic_name: owner?.picName ?? '',
        pic_identity_number: owner?.picIdentityNumber ?? '',
        pic_gender: owner?.picGender ?? '',
        pic_phone: owner?.picPhone ?? '',
        pic_email: owner?.picEmail ?? '',
        notes: owner?.notes ?? '',
        login_email: owner?.loginEmail ?? '',
    });
    const [discard, setDiscard] = useState(false);
    const isCompany = form.data.kind === 'company';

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
            <DialogContent className="max-h-[92dvh] scroll-pb-20 gap-5 overflow-y-auto pb-0 sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {owner ? 'Edit unit owner' : 'Add unit owner'}
                    </DialogTitle>
                    <DialogDescription>
                        Owner profile, contact details and optional portal
                        invitation email.
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing) return;
                        form.transform((data) => {
                            if (data.kind === 'company') {
                                return {
                                    kind: data.kind,
                                    name: data.name,
                                    email: data.email,
                                    address: data.address,
                                    registration_number:
                                        data.registration_number,
                                    pic_name: data.pic_name,
                                    pic_identity_number:
                                        data.pic_identity_number,
                                    pic_gender: data.pic_gender,
                                    pic_phone: data.pic_phone,
                                    pic_email: data.pic_email,
                                    notes: data.notes || null,
                                    login_email: data.login_email || null,
                                };
                            }
                            return {
                                kind: data.kind,
                                name: data.name,
                                identity_number: data.identity_number,
                                gender: data.gender,
                                phone: data.phone,
                                email: data.email,
                                address: data.address,
                                notes: data.notes || null,
                                login_email: data.login_email || null,
                            };
                        });
                        form.submit(
                            owner
                                ? update({ property, unitOwner: owner.id })
                                : store(property),
                            { preserveScroll: true, onSuccess: onClose },
                        );
                    }}
                >
                    <FormSection title="Owner details">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field>
                                <FieldLabel htmlFor="uo-kind">Type</FieldLabel>
                                <EnumSelect
                                    id="uo-kind"
                                    value={form.data.kind}
                                    options={kinds}
                                    onValueChange={(v) =>
                                        form.setData('kind', v)
                                    }
                                />
                                <InputError message={form.errors.kind} />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="uo-name">Name</FieldLabel>
                                <Input
                                    id="uo-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={form.errors.name} />
                            </Field>
                            {!isCompany ? (
                                <>
                                    <Field>
                                        <FieldLabel htmlFor="uo-id">
                                            Identity / passport number
                                        </FieldLabel>
                                        <Input
                                            id="uo-id"
                                            value={form.data.identity_number}
                                            onChange={(e) =>
                                                form.setData(
                                                    'identity_number',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={
                                                form.errors.identity_number
                                            }
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="uo-gender">
                                            Gender
                                        </FieldLabel>
                                        <EnumSelect
                                            id="uo-gender"
                                            placeholder="Choose"
                                            value={form.data.gender}
                                            options={genders}
                                            onValueChange={(v) =>
                                                form.setData('gender', v)
                                            }
                                        />
                                        <InputError
                                            message={form.errors.gender}
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="uo-phone">
                                            Phone
                                        </FieldLabel>
                                        <Input
                                            id="uo-phone"
                                            type="tel"
                                            value={form.data.phone}
                                            onChange={(e) =>
                                                form.setData(
                                                    'phone',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={form.errors.phone}
                                        />
                                    </Field>
                                </>
                            ) : (
                                <>
                                    <Field>
                                        <FieldLabel htmlFor="uo-reg">
                                            Company registration number
                                        </FieldLabel>
                                        <Input
                                            id="uo-reg"
                                            value={
                                                form.data.registration_number
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    'registration_number',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={
                                                form.errors.registration_number
                                            }
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="uo-pic-name">
                                            Person in charge (PIC)
                                        </FieldLabel>
                                        <Input
                                            id="uo-pic-name"
                                            value={form.data.pic_name}
                                            onChange={(e) =>
                                                form.setData(
                                                    'pic_name',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={form.errors.pic_name}
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="uo-pic-id">
                                            PIC identity number
                                        </FieldLabel>
                                        <Input
                                            id="uo-pic-id"
                                            value={
                                                form.data.pic_identity_number
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    'pic_identity_number',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={
                                                form.errors.pic_identity_number
                                            }
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="uo-pic-gender">
                                            PIC gender
                                        </FieldLabel>
                                        <EnumSelect
                                            id="uo-pic-gender"
                                            placeholder="Choose"
                                            value={form.data.pic_gender}
                                            options={genders}
                                            onValueChange={(v) =>
                                                form.setData('pic_gender', v)
                                            }
                                        />
                                        <InputError
                                            message={form.errors.pic_gender}
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="uo-pic-phone">
                                            PIC phone
                                        </FieldLabel>
                                        <Input
                                            id="uo-pic-phone"
                                            type="tel"
                                            value={form.data.pic_phone}
                                            onChange={(e) =>
                                                form.setData(
                                                    'pic_phone',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={form.errors.pic_phone}
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="uo-pic-email">
                                            PIC email
                                        </FieldLabel>
                                        <Input
                                            id="uo-pic-email"
                                            type="email"
                                            value={form.data.pic_email}
                                            onChange={(e) =>
                                                form.setData(
                                                    'pic_email',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={form.errors.pic_email}
                                        />
                                    </Field>
                                </>
                            )}
                            <Field>
                                <FieldLabel htmlFor="uo-email">
                                    Email
                                </FieldLabel>
                                <Input
                                    id="uo-email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={form.errors.email} />
                            </Field>
                            <Field className="sm:col-span-2">
                                <FieldLabel htmlFor="uo-addr">
                                    Address
                                </FieldLabel>
                                <Textarea
                                    id="uo-addr"
                                    rows={2}
                                    value={form.data.address}
                                    onChange={(e) =>
                                        form.setData('address', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={form.errors.address} />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="uo-login">
                                    Portal login email (optional)
                                </FieldLabel>
                                <Input
                                    id="uo-login"
                                    type="email"
                                    value={form.data.login_email}
                                    onChange={(e) =>
                                        form.setData(
                                            'login_email',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.login_email} />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="uo-notes">
                                    Notes (optional)
                                </FieldLabel>
                                <Input
                                    id="uo-notes"
                                    value={form.data.notes}
                                    onChange={(e) =>
                                        form.setData('notes', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.notes} />
                            </Field>
                        </div>
                    </FormSection>
                    <SaveBar
                        processing={form.processing}
                        onCancel={close}
                        label={owner ? 'Save changes' : 'Add unit owner'}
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
