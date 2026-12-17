import { SelectBox } from '@/components/app/select-box';
import { Link, router } from '@inertiajs/react';
import { useState, useEffect, type FormEvent } from 'react';
import {
    Plus,
    Store,
    KeyRound,
    Trash2,
    Pencil,
    Check,
    ArrowUpRight,
} from 'lucide-react';
import { OfficeTabs } from '@/components/app/office-tabs';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { useGuestRequest } from '@/hooks/use-guest-request';
import * as adminRoutes from '@/routes/admin/properties/ota-accounts';
import * as ownerRoutes from '@/routes/property/onboarding/ota-accounts';
import { show as channels } from '@/routes/admin/properties/channels';

type Row = {
    id: number;
    channelId: number;
    name: string;
    listing: string | null;
    hasLogin: boolean;
    processed: string | null;
    revision: number;
};
export type OtaData = {
    choices: { id: number; name: string; is_other: boolean }[];
    accounts: Row[];
};
type Options = {
    code: string;
    ota: OtaData;
    admin?: boolean;
    readOnly?: boolean;
    canReveal?: boolean;
    hasChannels?: boolean;
};
type Action =
    | { kind: 'add'; row?: undefined }
    | { kind: 'edit' | 'remove' | 'process' | 'login'; row: Row };

export function OtaAccounts(props: Options) {
    const {
        code,
        ota: { accounts },
        admin,
        readOnly,
        hasChannels,
    } = props;
    const [action, setAction] = useState<Action | null>(null);
    const [filter, setFilter] = useState('All');
    const matches = (row: Row, label: string) =>
        label === 'All' || (label === 'Processed') === Boolean(row.processed);
    const visible = accounts.filter((r) => matches(r, filter));
    return (
        <section className="grid min-w-0 content-start gap-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="text-lg font-semibold">
                        {admin ? 'OTA accounts' : 'Booking sites (optional)'}
                    </h2>
                    <p className="text-muted-foreground">
                        {admin
                            ? 'Review the owner’s booking site accounts. Mark each one processed after checking it in Channex.'
                            : 'Add the sites where you sell rooms. Our team can help connect them after you go live.'}
                    </p>
                </div>
                <div className="ml-auto flex flex-wrap justify-end gap-2">
                    {hasChannels && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={channels(code)}>
                                Channels <ArrowUpRight />
                            </Link>
                        </Button>
                    )}
                    {!readOnly && (
                        <Button
                            size="sm"
                            onClick={() => setAction({ kind: 'add' })}
                        >
                            <Plus />
                            Add channel
                        </Button>
                    )}
                </div>
            </div>
            {accounts.length > 0 && admin && (
                <OfficeTabs
                    label="Processing status"
                    variant="segmented"
                    items={['All', 'Pending', 'Processed'].map((label) => ({
                        label,
                        count: accounts.filter((r) => matches(r, label)).length,
                        active: filter === label,
                        onSelect: () => setFilter(label),
                    }))}
                />
            )}
            {!visible.length ? (
                <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed bg-muted/20 px-5 py-10 text-center">
                    <Store className="mb-1 size-10 rounded-xl bg-primary/10 p-2.5 text-primary" />
                    <h3 className="font-semibold">
                        {accounts.length
                            ? 'No ' + filter.toLowerCase() + ' accounts'
                            : 'No booking sites added yet'}
                    </h3>
                    <p className="max-w-md text-muted-foreground">
                        {accounts.length
                            ? 'Choose All to see every account.'
                            : admin
                              ? 'Accounts the owner adds during setup will appear here. You can also add a channel on their behalf.'
                              : 'Already on Booking.com, Agoda or Airbnb? Add each site here. Otherwise, skip this section.'}
                    </p>
                </div>
            ) : (
                <div className="divide-y rounded-xl border">
                    {visible.map((r) => (
                        <div
                            key={r.id}
                            className="flex flex-wrap items-center gap-3 p-4"
                        >
                            <Store className="size-9 shrink-0 rounded-lg bg-muted p-2 text-muted-foreground" />
                            <div className="min-w-0 flex-1 basis-48 break-words">
                                <div className="flex flex-wrap items-center gap-2">
                                    <strong className="font-medium">
                                        {r.name}
                                    </strong>
                                    <StatusBadge
                                        tone={
                                            r.processed ? 'success' : 'warning'
                                        }
                                    >
                                        {r.processed ? 'Processed' : 'Pending'}
                                    </StatusBadge>
                                </div>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {[
                                        r.listing && 'Listing ' + r.listing,
                                        r.hasLogin
                                            ? 'Login saved'
                                            : 'No login saved',
                                        r.processed,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </div>
                            {!readOnly && (admin || !r.processed) && (
                                <div className="ml-auto flex flex-wrap items-center justify-end gap-1">
                                    {admin && r.hasLogin && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setAction({
                                                    kind: 'login',
                                                    row: r,
                                                })
                                            }
                                        >
                                            <KeyRound />
                                            View login
                                        </Button>
                                    )}
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        aria-label={'Edit ' + r.name}
                                        onClick={() =>
                                            setAction({ kind: 'edit', row: r })
                                        }
                                    >
                                        <Pencil />
                                        Edit
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        aria-label={'Remove ' + r.name}
                                        onClick={() =>
                                            setAction({
                                                kind: 'remove',
                                                row: r,
                                            })
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                    {admin && !r.processed && (
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                setAction({
                                                    kind: 'process',
                                                    row: r,
                                                })
                                            }
                                        >
                                            <Check />
                                            Mark processed
                                        </Button>
                                    )}
                                </div>
                            )}
                        </div>
                    ))}
                </div>
            )}
            {action && (
                <AccountDialog
                    {...props}
                    action={action}
                    close={() => setAction(null)}
                    saved={() => {
                        setFilter('All');
                        setAction(null);
                        router.reload({ only: ['ota'] });
                    }}
                />
            )}
        </section>
    );
}

function AccountDialog({
    action,
    close,
    saved,
    ota,
    code,
    admin,
    canReveal,
}: Options & { action: Action; close: () => void; saved: () => void }) {
    const { kind, row } = action;
    const editing = kind === 'edit' || kind === 'add';
    const [channel, setChannel] = useState(row?.channelId ?? 0);
    const [login, setLogin] = useState<{
        username: string;
        password: string;
    } | null>(null);
    const { send, message, pending } = useGuestRequest();
    const routes = admin ? adminRoutes : ownerRoutes;
    const other = ota.choices.find((c) => c.id === channel)?.is_other;
    const labels = {
        add: 'Add channel',
        edit: 'Save changes',
        process: 'Mark processed',
        remove: 'Remove account',
        login: 'Reveal login',
    };
    useEffect(() => {
        if (!login) return;
        const timer = setTimeout(close, 30000);
        return () => clearTimeout(timer);
    }, [login, close]);
    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const fields = Object.fromEntries(new FormData(event.currentTarget));
        if (!event.currentTarget.querySelector('details[open]')) {
            delete fields.username;
            delete fields.password;
        }
        const data = { revision: row?.revision };
        if (kind === 'login') {
            const result = await send<{ username: string; password: string }>(
                adminRoutes.reveal([code, row.id]),
                data,
            );
            if (result) setLogin(result);
            return;
        }
        const endpoint =
            kind === 'add'
                ? routes.store(code)
                : kind === 'edit'
                  ? routes.update([code, row.id])
                  : kind === 'remove'
                    ? routes.destroy([code, row.id])
                    : adminRoutes.process([code, row.id]);
        if (await send(endpoint, { ...data, ...fields })) saved();
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !pending) close();
            }}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <form
                    onSubmit={submit}
                    className="grid gap-4 text-sm"
                    autoComplete="off"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {kind === 'add'
                                ? 'Add channel'
                                : kind === 'edit'
                                  ? 'Edit account'
                                  : row?.name}
                        </DialogTitle>
                        <DialogDescription>
                            {editing
                                ? row?.processed
                                    ? 'Saving changes puts this account back in Pending.'
                                    : 'Add one account per listing. Login details are optional.'
                                : kind === 'process'
                                  ? 'Confirm you checked this account in Channex. This updates the list only.'
                                  : kind === 'remove'
                                    ? 'This deletes the saved login and list entry. Existing channel connections stay active.'
                                    : !canReveal
                                      ? 'Enable two-factor authentication to view saved logins.'
                                      : 'Views are logged. The login closes automatically after 30 seconds.'}
                        </DialogDescription>
                    </DialogHeader>
                    {editing && (
                        <>
                            <label className="grid gap-1.5">
                                Booking site
                                <SelectBox
                                    className="h-9 rounded-md border bg-background px-2"
                                    name="channel"
                                    required
                                    value={channel || ''}
                                    onChange={(e) =>
                                        setChannel(Number(e.target.value))
                                    }
                                >
                                    <option value="">
                                        Choose a booking site
                                    </option>
                                    {ota.choices.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </SelectBox>
                            </label>
                            {other && (
                                <label className="grid gap-1.5">
                                    Booking site name
                                    <Input
                                        name="custom"
                                        required
                                        maxLength={100}
                                        defaultValue={row?.name}
                                    />
                                </label>
                            )}
                            <label className="grid gap-1.5">
                                Listing ID (optional)
                                <Input
                                    name="listing"
                                    maxLength={100}
                                    defaultValue={row?.listing ?? ''}
                                />
                            </label>
                            <details className="rounded-lg border p-3">
                                <summary className="cursor-pointer font-medium">
                                    {row?.hasLogin
                                        ? 'Replace saved login'
                                        : 'Share a login (optional)'}
                                </summary>
                                <p className="my-2 text-xs text-muted-foreground">
                                    Use a dedicated account for this site. Only
                                    authorised administrators with two-factor
                                    authentication can reveal the encrypted
                                    login.
                                </p>
                                <label className="grid gap-1.5">
                                    Email or username
                                    <Input name="username" autoComplete="off" />
                                </label>
                                <label className="mt-2 grid gap-1.5">
                                    Password
                                    <Input
                                        type="password"
                                        name="password"
                                        autoComplete="new-password"
                                    />
                                </label>
                            </details>
                            {row?.hasLogin &&
                                (channel !== row.channelId || other ? (
                                    <p>
                                        Changing the booking site removes the
                                        previous login.
                                    </p>
                                ) : (
                                    <label className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            name="clear"
                                            value="1"
                                        />
                                        Remove saved login
                                    </label>
                                ))}
                        </>
                    )}
                    {login && (
                        <dl className="grid gap-2 rounded-lg bg-muted p-4 break-all">
                            <dt>Username</dt>
                            <dd className="font-mono select-all">
                                {login.username}
                            </dd>
                            <dt>Password</dt>
                            <dd className="font-mono select-all">
                                {login.password}
                            </dd>
                        </dl>
                    )}
                    {message && (
                        <p role="alert" className="text-destructive">
                            {message}
                        </p>
                    )}
                    <DialogFooter className="justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={pending}
                            onClick={close}
                        >
                            {kind === 'login' ? 'Close' : 'Cancel'}
                        </Button>
                        {!login && (kind !== 'login' || canReveal) && (
                            <Button
                                type="submit"
                                variant={
                                    kind === 'remove'
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={pending}
                            >
                                {pending ? 'Please wait…' : labels[kind]}
                            </Button>
                        )}
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
