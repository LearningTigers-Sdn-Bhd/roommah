import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { store } from '@/actions/App/Http/Controllers/Staff/StaffInvitationController';
import { EnumSelect } from '@/components/app/enum-select';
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

type RoleOption = {
    id: number;
    name: string;
};

type Props = {
    property: string;
    assignableRoles: RoleOption[];
    onClose: () => void;
};

export function InviteStaffDialog({
    property,
    assignableRoles,
    onClose,
}: Props) {
    const form = useForm({
        email: '',
        role_id: assignableRoles[0] ? String(assignableRoles[0].id) : '',
    });
    const [discard, setDiscard] = useState(false);

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    const roleOptions = assignableRoles.map((role) => ({
        value: String(role.id),
        label: role.name,
    }));

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Invite staff member</DialogTitle>
                    <DialogDescription>
                        Send an email invitation to join this property.
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing) return;
                        form.transform((data) => ({
                            email: data.email,
                            role_id: Number(data.role_id),
                        }));
                        form.submit(store(property), {
                            preserveScroll: true,
                            onSuccess: onClose,
                        });
                    }}
                >
                    <Field>
                        <FieldLabel htmlFor="invite-email">
                            Email address
                        </FieldLabel>
                        <Input
                            id="invite-email"
                            type="email"
                            required
                            autoFocus
                            value={form.data.email}
                            aria-invalid={Boolean(form.errors.email)}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                        />
                        <InputError message={form.errors.email} />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="invite-role">Role</FieldLabel>
                        <EnumSelect
                            id="invite-role"
                            value={form.data.role_id}
                            options={roleOptions}
                            onValueChange={(value) =>
                                form.setData('role_id', value)
                            }
                        />
                        <InputError message={form.errors.role_id} />
                    </Field>
                    <SaveBar
                        processing={form.processing}
                        onCancel={close}
                        label="Send invitation"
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
