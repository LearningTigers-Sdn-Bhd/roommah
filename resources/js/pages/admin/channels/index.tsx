import { Head, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { reorder, store, update } from '@/routes/admin/channels';
import { update as setActive } from '@/routes/admin/channels/active';

type OtaChannel = {
    id: number;
    code: string;
    name: string;
    channexCode: string | null;
    isConnectable: boolean;
    sortOrder: number;
    isActive: boolean;
    isOther: boolean;
};

export default function AdminChannelsIndex({
    channels,
}: {
    channels: OtaChannel[];
}) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const createForm = useRefusableForm({ name: '', channex_code: '' });
    const [editing, setEditing] = useState<OtaChannel | null>(null);
    const editForm = useRefusableForm({ name: '', channex_code: '' });
    const [busy, setBusy] = useState(false);

    function createChannel(e: React.FormEvent) {
        e.preventDefault();
        createForm.send(store(), () => createForm.reset());
    }

    function saveEdit(e: React.FormEvent) {
        e.preventDefault();
        if (!editing) return;
        editForm.send(update(editing.id), () => setEditing(null));
    }

    function move(index: number, delta: number) {
        const ids = channels.map((c) => c.id);
        [ids[index], ids[index + delta]] = [ids[index + delta], ids[index]];
        setBusy(true);
        router.put(
            reorder.url(),
            { order: ids },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    function toggleActive(channel: OtaChannel) {
        setBusy(true);
        router.put(
            setActive.url(channel.id),
            { active: !channel.isActive },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="OTA channels" />
            <PageHeader
                title="OTA channels"
                description="Manage the platform OTA catalogue, Channex adapter codes, active status and display order."
            />

            {!locked && (
                <form
                    onSubmit={createChannel}
                    className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="ota-name">Channel name</Label>
                        <Input
                            id="ota-name"
                            value={createForm.data.name}
                            onChange={(e) =>
                                createForm.setData('name', e.target.value)
                            }
                            disabled={createForm.processing}
                            required
                        />
                        <InputError message={createForm.errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ota-code">
                            Channex code (optional)
                        </Label>
                        <Input
                            id="ota-code"
                            value={createForm.data.channex_code}
                            onChange={(e) =>
                                createForm.setData(
                                    'channex_code',
                                    e.target.value,
                                )
                            }
                            disabled={createForm.processing}
                            placeholder="e.g. BookingCom"
                        />
                        <InputError message={createForm.errors.channex_code} />
                    </div>
                    <Button type="submit" disabled={createForm.processing}>
                        {createForm.processing ? 'Adding…' : 'Add channel'}
                    </Button>
                    <InputError
                        role="alert"
                        className="sm:col-span-3"
                        message={createForm.refusal}
                    />
                </form>
            )}

            {editing && !locked && (
                <form
                    onSubmit={saveEdit}
                    className="grid gap-3 rounded-xl border border-primary/40 bg-muted/20 p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="edit-ota-name">Edit name</Label>
                        <Input
                            id="edit-ota-name"
                            value={editForm.data.name}
                            onChange={(e) =>
                                editForm.setData('name', e.target.value)
                            }
                            disabled={editForm.processing}
                            required
                        />
                        <InputError message={editForm.errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="edit-ota-code">Channex code</Label>
                        <Input
                            id="edit-ota-code"
                            value={editForm.data.channex_code}
                            onChange={(e) =>
                                editForm.setData('channex_code', e.target.value)
                            }
                            disabled={editForm.processing}
                        />
                        <InputError message={editForm.errors.channex_code} />
                    </div>
                    <div className="flex gap-2">
                        <Button type="submit" disabled={editForm.processing}>
                            Save
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setEditing(null)}
                        >
                            Cancel
                        </Button>
                    </div>
                    <InputError
                        role="alert"
                        className="sm:col-span-3"
                        message={editForm.refusal}
                    />
                </form>
            )}

            {!channels.length ? (
                <EmptyState
                    title="No OTA channels configured"
                    description="Add an OTA channel above to make it available to properties."
                />
            ) : (
                <ul className="divide-y rounded-xl border">
                    {channels.map((channel, index) => (
                        <li
                            key={channel.id}
                            className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                        >
                            <div className="min-w-0">
                                <p className="font-medium">{channel.name}</p>
                                <p className="text-xs text-muted-foreground">
                                    Code: {channel.code} · Channex:{' '}
                                    {channel.channexCode ?? 'Manual / none'}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <StatusBadge
                                    tone={
                                        channel.isActive ? 'success' : 'neutral'
                                    }
                                >
                                    {channel.isActive ? 'Active' : 'Inactive'}
                                </StatusBadge>
                                {!locked && (
                                    <>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Move ${channel.name} up`}
                                            disabled={busy || index === 0}
                                            onClick={() => move(index, -1)}
                                        >
                                            <ArrowUp />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Move ${channel.name} down`}
                                            disabled={
                                                busy ||
                                                index === channels.length - 1
                                            }
                                            onClick={() => move(index, 1)}
                                        >
                                            <ArrowDown />
                                        </Button>
                                        {!channel.isOther && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    setEditing(channel);
                                                    editForm.setData({
                                                        name: channel.name,
                                                        channex_code:
                                                            channel.channexCode ??
                                                            '',
                                                    });
                                                }}
                                            >
                                                Edit
                                            </Button>
                                        )}
                                        <ConfirmButton
                                            size="sm"
                                            variant="outline"
                                            disabled={busy}
                                            title={`${channel.isActive ? 'Deactivate' : 'Activate'} ${channel.name}?`}
                                            description="Controls whether this OTA is offered for new property connections."
                                            confirmLabel={
                                                channel.isActive
                                                    ? 'Deactivate'
                                                    : 'Activate'
                                            }
                                            onConfirm={() =>
                                                toggleActive(channel)
                                            }
                                        >
                                            {channel.isActive
                                                ? 'Deactivate'
                                                : 'Activate'}
                                        </ConfirmButton>
                                    </>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
