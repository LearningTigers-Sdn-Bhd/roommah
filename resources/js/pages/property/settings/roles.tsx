import { Head, useForm, usePage } from '@inertiajs/react';
import { Lock, Plus } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Staff/RoleController';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { StatusBadge } from '@/components/app/status-badge';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type RoleItem = {
    id: number;
    name: string;
    default_role: string | null;
    is_owner: boolean;
    permissions: string[];
};

type PermissionItem = {
    value: string;
    label: string;
    group: string;
};

type Props = {
    roles: RoleItem[];
    permissions: PermissionItem[];
    editableRoleIds?: number[];
};

export default function PropertySettingsRoles({
    roles,
    permissions,
    editableRoleIds = [],
}: Props) {
    const { propertyPermissions } = usePage().props;
    const { propertyCode, locked, editable } = useSetupAccess('roles.manage');
    const [createOpen, setCreateOpen] = useState(false);

    const actorPermissions = useMemo(
        () => new Set<string>(propertyPermissions?.permissions ?? []),
        [propertyPermissions],
    );
    const editableRoleSet = useMemo(
        () => new Set(editableRoleIds),
        [editableRoleIds],
    );

    const initialMap = useMemo(
        () =>
            Object.fromEntries(
                roles.map((r) => [String(r.id), [...r.permissions]]),
            ),
        [roles],
    );

    const matrixForm = useForm<{ roles: Record<string, string[]> }>({
        roles: initialMap,
    });
    const createForm = useForm({ name: '' });
    const unsaved = useUnsavedChanges(matrixForm.isDirty);

    const groupedPermissions = useMemo(() => {
        const map = new Map<string, PermissionItem[]>();
        for (const p of permissions) {
            const list = map.get(p.group) ?? [];
            list.push(p);
            map.set(p.group, list);
        }
        return Array.from(map.entries());
    }, [permissions]);

    function togglePermission(roleId: number, perm: string, checked: boolean) {
        const key = String(roleId);
        const current = matrixForm.data.roles[key] ?? [];
        const next = checked
            ? Array.from(new Set([...current, perm]))
            : current.filter((item) => item !== perm);
        matrixForm.setData('roles', {
            ...matrixForm.data.roles,
            [key]: next,
        });
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Roles & permissions" />
            <PropertySettingsNav />
            <PageHeader
                title="Roles & permissions"
                description="Configure permissions for each property role. Locked roles and permissions you do not hold cannot be edited."
                actions={
                    editable && (
                        <Button onClick={() => setCreateOpen(true)}>
                            <Plus />
                            Create role
                        </Button>
                    )
                }
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}

            <form
                noValidate
                className="grid gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || matrixForm.processing) return;
                    const editableOnly = Object.fromEntries(
                        Object.entries(matrixForm.data.roles).filter(([id]) =>
                            editableRoleSet.has(Number(id)),
                        ),
                    );
                    matrixForm.transform(() => ({ roles: editableOnly }));
                    matrixForm.submit(update(propertyCode), {
                        preserveScroll: true,
                    });
                }}
            >
                <FormSection title="Permission matrix">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] border-collapse text-sm">
                            <thead>
                                <tr className="border-b text-left">
                                    <th className="py-2 pr-4 font-medium">
                                        Permission
                                    </th>
                                    {roles.map((role) => {
                                        const roleEditable =
                                            editable &&
                                            editableRoleSet.has(role.id);
                                        return (
                                            <th
                                                key={role.id}
                                                className="px-3 py-2 text-center font-medium"
                                            >
                                                <div className="flex flex-col items-center gap-1">
                                                    <span>{role.name}</span>
                                                    {!roleEditable && (
                                                        <StatusBadge>
                                                            <Lock className="mr-1 inline size-3" />
                                                            Locked
                                                        </StatusBadge>
                                                    )}
                                                </div>
                                            </th>
                                        );
                                    })}
                                </tr>
                            </thead>
                            <tbody>
                                {groupedPermissions.map(([group, perms]) => (
                                    <Fragment key={`group-${group}`}>
                                        <tr>
                                            <td
                                                colSpan={roles.length + 1}
                                                className="bg-muted/50 px-2 py-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                            >
                                                {group}
                                            </td>
                                        </tr>
                                        {perms.map((perm) => (
                                            <tr
                                                key={perm.value}
                                                className="border-b last:border-b-0"
                                            >
                                                <td className="py-2 pr-4">
                                                    <p className="font-medium">
                                                        {perm.label}
                                                    </p>
                                                    <p className="font-mono text-xs text-muted-foreground">
                                                        {perm.value}
                                                    </p>
                                                </td>
                                                {roles.map((role) => {
                                                    const roleEditable =
                                                        editable &&
                                                        editableRoleSet.has(
                                                            role.id,
                                                        );
                                                    const actorHoldsPerm =
                                                        actorPermissions.has(
                                                            perm.value,
                                                        );
                                                    const checked = (
                                                        matrixForm.data.roles[
                                                            String(role.id)
                                                        ] ?? []
                                                    ).includes(perm.value);

                                                    return (
                                                        <td
                                                            key={role.id}
                                                            className="px-3 py-2 text-center"
                                                        >
                                                            <Checkbox
                                                                disabled={
                                                                    !roleEditable ||
                                                                    !actorHoldsPerm
                                                                }
                                                                checked={
                                                                    checked
                                                                }
                                                                aria-label={`${role.name}: ${perm.label}`}
                                                                onCheckedChange={(
                                                                    v,
                                                                ) =>
                                                                    togglePermission(
                                                                        role.id,
                                                                        perm.value,
                                                                        v ===
                                                                            true,
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        ))}
                                    </Fragment>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <InputError message={matrixForm.errors.roles} />
                </FormSection>

                {editable && editableRoleIds.length > 0 && (
                    <SaveBar
                        processing={matrixForm.processing}
                        disabled={!matrixForm.isDirty}
                        onCancel={() => matrixForm.reset()}
                    />
                )}
            </form>

            {createOpen && editable && (
                <Dialog
                    open
                    onOpenChange={(open) => {
                        if (!open && !createForm.processing) {
                            setCreateOpen(false);
                        }
                    }}
                >
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>Create custom role</DialogTitle>
                            <DialogDescription>
                                Add a new role, then tick its permissions in the
                                matrix.
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            noValidate
                            className="grid gap-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                if (createForm.processing) return;
                                createForm.submit(store(propertyCode), {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        createForm.reset();
                                        setCreateOpen(false);
                                    },
                                });
                            }}
                        >
                            <Field>
                                <FieldLabel htmlFor="role-name">
                                    Role name
                                </FieldLabel>
                                <Input
                                    id="role-name"
                                    required
                                    autoFocus
                                    value={createForm.data.name}
                                    onChange={(e) =>
                                        createForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={createForm.errors.name} />
                            </Field>
                            <SaveBar
                                processing={createForm.processing}
                                onCancel={() => setCreateOpen(false)}
                                label="Create role"
                            />
                        </form>
                    </DialogContent>
                </Dialog>
            )}

            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
