import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card } from '@/components/ui/card';
import { useGuestRequest } from '@/hooks/use-guest-request';
import * as platform from '@/routes/ai-assistant/admin';
import * as hotel from '@/routes/ai-assistant/settings';
type Settings = {
    active: boolean;
    key_configured: boolean;
    monthly_cap_micros: number;
    month_cost_micros: number;
    scopes: { scope: string; allowed: boolean; enabled: boolean }[];
};
type Usage = {
    data: {
        id: number;
        created_at: string;
        model: string;
        outcome: string;
        cost_micros: number;
    }[];
    current_page: number;
    next_page_url: string | null;
};
export function AssistantSettings({
    code,
    admin = false,
}: {
    code: string;
    admin?: boolean;
}) {
    const { pending, message, send, setMessage } = useGuestRequest();
    const [settings, setSettings] = useState<Settings>();
    const [usage, setUsage] = useState<Usage>();
    const [token, setToken] = useState<string>();
    async function load() {
        setSettings(
            await send<Settings>((admin ? platform : hotel).show(code)),
        );
    }
    async function log(page: number) {
        setUsage(await send<Usage>(hotel.usage(code, { query: { page } })));
    }
    return (
        <Card className="p-5">
            <h2 className="font-semibold">AI assistant</h2>
            <fieldset className="grid min-w-0 gap-4" disabled={pending}>
                {!settings ? (
                    <Button variant="outline" onClick={load}>
                        View assistant settings
                    </Button>
                ) : (
                    <>
                        <p>
                            {settings.active ? 'Active' : 'Inactive'} ·{' '}
                            {settings.key_configured
                                ? 'Key configured'
                                : 'No key'}{' '}
                            · Monthly usage {settings.month_cost_micros} /{' '}
                            {settings.monthly_cap_micros} micros
                        </p>
                        <form
                            key={JSON.stringify(settings)}
                            className="grid gap-3"
                            autoComplete="off"
                            onSubmit={async (e) => {
                                e.preventDefault();
                                const form = e.currentTarget;
                                const data = new FormData(
                                    form,
                                    (e.nativeEvent as SubmitEvent).submitter,
                                );
                                const scope = data.get('scope');
                                if (typeof scope !== 'string') return;
                                const key = data.get('key');
                                if (
                                    !window.confirm(
                                        'Save assistant settings for this property?',
                                    )
                                )
                                    return;
                                if (
                                    await send(
                                        admin
                                            ? platform.settings(code)
                                            : hotel.update(code),
                                        admin
                                            ? {
                                                  active: data.has('active'),
                                                  scope,
                                                  allowed: data.has(
                                                      String(scope),
                                                  ),
                                              }
                                            : {
                                                  scope,
                                                  enabled: data.has(
                                                      String(scope),
                                                  ),
                                                  monthly_cap_micros:
                                                      data.get('cap'),
                                                  ...(key
                                                      ? { openai_key: key }
                                                      : {}),
                                              },
                                    )
                                ) {
                                    form.reset();
                                    await load();
                                    setMessage('Assistant settings saved.');
                                }
                            }}
                        >
                            {admin ? (
                                <label>
                                    <input
                                        type="checkbox"
                                        name="active"
                                        defaultChecked={settings.active}
                                    />{' '}
                                    Activate assistant
                                </label>
                            ) : (
                                <>
                                    <label>
                                        Monthly cap in micros
                                        <Input
                                            type="number"
                                            required
                                            min="0"
                                            max="1000000000"
                                            name="cap"
                                            defaultValue={
                                                settings.monthly_cap_micros
                                            }
                                        />
                                    </label>
                                    <label>
                                        Replace OpenAI key (optional)
                                        <Input
                                            type="password"
                                            name="key"
                                            minLength={10}
                                            maxLength={512}
                                            autoComplete="new-password"
                                        />
                                    </label>
                                </>
                            )}
                            <p className="text-sm">
                                Save one scope at a time. Each save includes the
                                shared settings above.
                            </p>
                            {[
                                'concierge',
                                'stay_details',
                                'room_quotes',
                                ...(admin ? ['api'] : []),
                            ].map((scope) => {
                                const row = settings.scopes.find(
                                    (r) => r.scope === scope,
                                );
                                return (
                                    <div
                                        key={scope}
                                        className="flex flex-wrap items-center justify-between gap-2"
                                    >
                                        <label>
                                            <input
                                                name={scope}
                                                type="checkbox"
                                                disabled={
                                                    !admin && !row?.allowed
                                                }
                                                defaultChecked={
                                                    admin
                                                        ? row?.allowed
                                                        : row?.enabled
                                                }
                                            />{' '}
                                            {scope.replaceAll('_', ' ')}{' '}
                                            {!admin &&
                                                !row?.allowed &&
                                                '(restricted)'}
                                        </label>
                                        <Button
                                            disabled={!admin && !row?.allowed}
                                            name="scope"
                                            value={scope}
                                        >
                                            Save {scope.replaceAll('_', ' ')}
                                        </Button>
                                    </div>
                                );
                            })}
                        </form>
                        {admin ? (
                            <form
                                className="grid gap-2"
                                onSubmit={async (e) => {
                                    e.preventDefault();
                                    if (
                                        !window.confirm(
                                            'Replace any existing connection and revoke its token?',
                                        )
                                    )
                                        return;
                                    setToken(
                                        (
                                            await send<{ token: string }>(
                                                platform.connection(code),
                                                {
                                                    name: new FormData(
                                                        e.currentTarget,
                                                    ).get('name'),
                                                },
                                            )
                                        )?.token,
                                    );
                                }}
                            >
                                <label>
                                    Connection name
                                    <Input
                                        required
                                        name="name"
                                        maxLength={80}
                                    />
                                </label>
                                <Button>Create or rotate connection</Button>
                                <Button
                                    variant="destructive"
                                    type="button"
                                    onClick={async () => {
                                        if (
                                            window.confirm(
                                                'Revoke the current connection?',
                                            ) &&
                                            (await send(
                                                platform.connection.delete(
                                                    code,
                                                ),
                                            ))
                                        ) {
                                            setToken(undefined);
                                            setMessage('Connection revoked.');
                                        }
                                    }}
                                >
                                    Revoke connection
                                </Button>
                                {token && (
                                    <label>
                                        Copy once and keep private
                                        <Input
                                            readOnly
                                            type="password"
                                            value={token}
                                            onFocus={(e) => e.target.select()}
                                        />
                                        <Button
                                            type="button"
                                            onClick={() => setToken(undefined)}
                                        >
                                            Dismiss
                                        </Button>
                                    </label>
                                )}
                            </form>
                        ) : (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => log(1)}
                                >
                                    View usage
                                </Button>
                                {usage && (
                                    <div>
                                        {!usage.data.length &&
                                            'No usage recorded.'}
                                        {usage.data.map((row) => (
                                            <p key={row.id}>
                                                {row.created_at} · {row.model} ·{' '}
                                                {row.outcome} ·{' '}
                                                {row.cost_micros} micros
                                            </p>
                                        ))}
                                        <Button
                                            disabled={usage.current_page === 1}
                                            onClick={() =>
                                                log(usage.current_page - 1)
                                            }
                                        >
                                            Previous
                                        </Button>
                                        <Button
                                            disabled={!usage.next_page_url}
                                            onClick={() =>
                                                log(usage.current_page + 1)
                                            }
                                        >
                                            Next
                                        </Button>
                                    </div>
                                )}
                            </>
                        )}
                    </>
                )}
            </fieldset>
            <p role="status">{pending ? 'Working…' : message}</p>
        </Card>
    );
}
