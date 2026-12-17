import { TokenExpiry } from '@/features/admin/token-expiry';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowRight,
    CheckCircle2,
    Circle,
    KeyRound,
    Plus,
    RefreshCw,
} from 'lucide-react';
import { PropertyShell } from '@/features/admin/property-shell';
import type { Navigation } from '@/features/admin/property-header';
import { ChatGuide, CopyValue, MessageUrl } from '@/features/admin/chat-guide';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { StatusBadge } from '@/components/app/status-badge';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { useGuestRequest } from '@/hooks/use-guest-request';
import {
    connection,
    rotate,
    revoke as revokeConnection,
} from '@/routes/ai-assistant/admin';
import { features } from '@/routes/admin/properties';

type Props = {
    propertyNav: Navigation;
    connections: {
        items: {
            id: number;
            name: string;
            lastUsed: string | null;
            expires: string | null;
            expired: boolean;
        }[];
        history: { id: number; name: string; revoked_at: string }[];
    };
    messageUrl: string;
    assistant: {
        active: boolean;
        key_configured: boolean;
        monthly_cap_micros: number;
        month_cost_micros: number;
        scopes: { scope: string; allowed: boolean }[];
    };
};
export default function ChatApiPage(props: Props) {
    return (
        <PropertyShell tab="assistant">
            <ConnectionPanel key={props.propertyNav.code} {...props} />
        </PropertyShell>
    );
}

function ConnectionPanel({
    propertyNav: { code, status },
    connections: { items, history },
    messageUrl,
    assistant,
}: Props) {
    const { send, pending, message, setMessage } = useGuestRequest();
    const [current, setCurrent] = useState<
        Props['connections']['items'][number] | null
    >(null);
    const valid = items.filter((item) => !item.expired);
    const [open, setOpen] = useState(false);
    const [name, setName] = useState('');
    const [token, setToken] = useState('');
    const allowed = assistant.scopes.some(
        (s) => s.scope === 'api' && s.allowed,
    );
    const overCap =
        assistant.key_configured &&
        assistant.month_cost_micros >= assistant.monthly_cap_micros;
    const enabled = assistant.active && allowed;
    const steps: [string, boolean][] = [
        ['Property live', status === 'live'],
        ['AI assistant', assistant.active],
        ['Chat API access', allowed],
        ['OpenAI key saved', assistant.key_configured],
        ['Connection token', valid.length > 0],
    ];
    const hint =
        status !== 'live'
            ? 'Guests can use this connection after the property goes live.'
            : !enabled
              ? 'Turn on the AI assistant and Chat API in Features.'
              : !assistant.key_configured
                ? 'Ask the property owner to add their OpenAI API key in Settings → General → AI assistant.'
                : overCap
                  ? 'The monthly spending limit has been reached. Ask the owner to review it before testing.'
                  : items.length > 0 && !valid.length
                    ? 'Replace the expired token in your messaging tool.'
                    : !items.length
                      ? 'Create a connection, then copy its token into your messaging tool.'
                      : !valid.some((item) => item.lastUsed)
                        ? 'Send a test message from your tool to check that replies reach the guest.'
                        : 'Use the guide below to check how messages and replies are handled.';
    const ready = steps.every(([, done]) => done) && !overCap;
    function close() {
        if (pending) return;
        setToken('');
        setName('');
        setMessage('');
        setCurrent(null);
        setOpen(false);
    }
    function refresh() {
        router.reload({ only: ['connections'] });
    }
    async function issue(expiry: string) {
        const result = await send<{ token: string }>(
            current ? rotate([code, current.id]) : connection(code),
            {
                name: name.trim(),
                expiry,
            },
        );
        if (result) {
            setToken(result.token);
            refresh();
        }
    }
    async function revoke(id: number) {
        if (await send(revokeConnection([code, id]))) {
            setMessage('Connection revoked.');
            refresh();
        }
    }
    return (
        <>
            <div className="flex flex-wrap items-center gap-3">
                <div className="flex-1 basis-60">
                    <h2 className="text-lg font-semibold">Chat API</h2>
                    <p className="text-sm text-muted-foreground">
                        Let a messaging tool such as n8n send guest questions to
                        this property’s AI assistant.
                    </p>
                </div>
                <Button size="sm" className="ml-auto" variant="outline" asChild>
                    <Link href={features(code)}>
                        Assistant settings <ArrowRight />
                    </Link>
                </Button>
            </div>
            <div className="grid min-w-0 items-start gap-4 text-sm @4xl:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
                <section className="grid gap-3 rounded-xl border p-4 @4xl:col-start-2 @4xl:row-start-1">
                    <div className="flex items-center justify-between gap-2">
                        <h3 className="font-semibold">Setup checklist</h3>
                        <StatusBadge tone={ready ? 'success' : 'neutral'}>
                            {ready
                                ? 'Configured'
                                : overCap
                                  ? 'Limit reached'
                                  : steps.filter(([, done]) => done).length +
                                    ' of ' +
                                    steps.length}
                        </StatusBadge>
                    </div>
                    <ul className="grid gap-2">
                        {steps.map(([label, done]) => (
                            <li className="flex items-center gap-2" key={label}>
                                {done ? (
                                    <CheckCircle2 className="size-4 text-emerald-600" />
                                ) : (
                                    <Circle className="size-4 text-muted-foreground" />
                                )}
                                <span className="sr-only">
                                    {done ? 'Complete' : 'Pending'}
                                </span>
                                {label}
                            </li>
                        ))}
                    </ul>
                    <p className="border-t pt-3 text-muted-foreground">
                        {hint}
                    </p>
                </section>
                <div className="grid min-w-0 grid-cols-1 gap-4 @4xl:col-start-1 @4xl:row-start-1">
                    <section className="min-w-0 divide-y rounded-xl border">
                        <div className="flex flex-wrap items-center gap-3 p-4">
                            <div className="grid size-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary">
                                <KeyRound className="size-5" />
                            </div>
                            <div className="min-w-0 flex-1 basis-44">
                                <h3 className="font-semibold">
                                    Connections ({items.length})
                                </h3>
                                <p className="mt-1 text-muted-foreground">
                                    Create a separate token for each messaging
                                    tool.
                                </p>
                            </div>
                            <Button
                                className="ml-auto"
                                size="sm"
                                disabled={pending}
                                onClick={() => {
                                    setCurrent(null);
                                    setMessage('');
                                    setName('');
                                    setOpen(true);
                                }}
                            >
                                <Plus />
                                Add connection
                            </Button>
                        </div>
                        {items.map((item) => (
                            <div
                                key={item.id}
                                className="flex flex-wrap items-center gap-3 p-4"
                            >
                                <div className="min-w-0 flex-1 basis-56">
                                    <h4 className="flex flex-wrap items-center gap-2 font-medium wrap-anywhere">
                                        {item.name}
                                        <StatusBadge
                                            tone={
                                                item.expired
                                                    ? 'warning'
                                                    : 'success'
                                            }
                                        >
                                            {item.expired
                                                ? 'Expired'
                                                : 'Active'}
                                        </StatusBadge>
                                    </h4>
                                    <dl className="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                        <div>
                                            <dt className="inline">
                                                {item.lastUsed
                                                    ? 'Last used '
                                                    : ''}
                                            </dt>
                                            <dd className="inline">
                                                {item.lastUsed ? (
                                                    <DateText
                                                        value={item.lastUsed}
                                                    />
                                                ) : (
                                                    'Not used yet'
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="inline">
                                                {item.expires
                                                    ? item.expired
                                                        ? 'Expired on '
                                                        : 'Expires on '
                                                    : ' '}
                                            </dt>
                                            <dd className="inline">
                                                {item.expires ? (
                                                    <DateText
                                                        value={item.expires}
                                                    />
                                                ) : item.expired ? (
                                                    'Token unavailable'
                                                ) : (
                                                    'Never expires'
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
                                </div>
                                <div className="ml-auto flex flex-wrap justify-end gap-2">
                                    <ConfirmButton
                                        size="sm"
                                        variant="ghost"
                                        className="text-destructive"
                                        disabled={pending}
                                        title={'Revoke ' + item.name + '?'}
                                        description="This tool will lose access immediately. Other connections will keep working."
                                        confirmLabel="Revoke connection"
                                        onConfirm={() => revoke(item.id)}
                                    >
                                        Revoke
                                    </ConfirmButton>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={pending}
                                        onClick={() => {
                                            setCurrent(item);
                                            setMessage('');
                                            setName(item.name);
                                            setOpen(true);
                                        }}
                                    >
                                        <RefreshCw />
                                        Replace token
                                    </Button>
                                </div>
                            </div>
                        ))}
                        {!open && message && (
                            <p className="p-3" role="status">
                                {message}
                            </p>
                        )}
                        {history.length > 0 && (
                            <details className="px-4 py-3">
                                <summary className="cursor-pointer font-medium">
                                    Recently revoked connections
                                </summary>
                                <ul className="mt-2 divide-y">
                                    {history.map((h) => (
                                        <li
                                            key={h.id}
                                            className="flex flex-wrap justify-between gap-2 py-2 wrap-anywhere"
                                        >
                                            <span>{h.name}</span>
                                            <span className="text-muted-foreground">
                                                Revoked{' '}
                                                <DateText
                                                    value={h.revoked_at}
                                                />
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}
                    </section>
                    <MessageUrl url={messageUrl} />
                </div>
            </div>
            <ChatGuide url={messageUrl} />
            <Dialog
                open={open}
                onOpenChange={(v) => {
                    if (!v) close();
                }}
            >
                <DialogContent>
                    <DialogHeader icon={<KeyRound />}>
                        <DialogTitle>
                            {token
                                ? 'Save your token now'
                                : current
                                  ? 'Replace the token for ' +
                                    current.name +
                                    '?'
                                  : 'Create a connection'}
                        </DialogTitle>
                        <DialogDescription>
                            {token
                                ? 'This token is shown only once. Save it in your messaging tool’s credentials before closing.'
                                : current
                                  ? 'Only this tool’s old token will stop working. Update it with the new token to resume messages.'
                                  : 'Name the tool that will send messages and choose how long its token should work.'}
                        </DialogDescription>
                    </DialogHeader>
                    {token ? (
                        <>
                            <Input
                                type="password"
                                aria-label="Connection token"
                                readOnly
                                autoComplete="off"
                                value={token}
                                onFocus={(e) => e.currentTarget.select()}
                            />
                            <DialogFooter>
                                <CopyValue value={token} label="token" />
                                <Button onClick={close}>Done</Button>
                            </DialogFooter>
                        </>
                    ) : (
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                const expiry = new FormData(
                                    e.currentTarget,
                                ).get('expiry');
                                if (
                                    name.trim() &&
                                    !pending &&
                                    typeof expiry === 'string' &&
                                    expiry
                                )
                                    void issue(expiry);
                            }}
                        >
                            <label className="grid gap-2 text-sm">
                                Connection name
                                <Input
                                    value={name}
                                    onChange={(e) => setName(e.target.value)}
                                    maxLength={80}
                                    placeholder="e.g. WhatsApp via n8n"
                                    required
                                />
                            </label>
                            <TokenExpiry />
                            {message && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {message}
                                </p>
                            )}
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={pending}
                                    onClick={close}
                                >
                                    Cancel
                                </Button>
                                <Button disabled={pending || !name.trim()}>
                                    {current
                                        ? 'Replace token'
                                        : 'Create connection'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
