import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card } from '@/components/ui/card';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { Switch } from '@/components/ui/switch';
import { StatusBadge } from '@/components/app/status-badge';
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

const capabilities = [
    ['concierge', 'Concierge chat'],
    ['stay_details', 'Stay details'],
    ['room_quotes', 'Room quotes'],
] as const;
function usd(micros: number) {
    return (micros / 1000000).toLocaleString('en-US', {
        style: 'currency',
        currency: 'USD',
        maximumFractionDigits: 6,
    });
}
export function AssistantSettings({ code }: { code: string }) {
    const { pending, send, message, setMessage } = useGuestRequest();
    const [settings, setSettings] = useState<Settings>();
    const [usage, setUsage] = useState<Usage>();
    async function load() {
        const result = await send<Settings>(hotel.show(code));
        if (result) setSettings(result);
    }
    async function log(page: number) {
        setUsage(await send<Usage>(hotel.usage(code, { query: { page } })));
    }
    return (
        <Card id="ai-assistant" className="gap-4 p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0 flex-1 basis-56">
                    <h2 className="font-semibold">AI assistant</h2>
                    <p className="text-muted-foreground">
                        Add your OpenAI API key and set a monthly spending
                        limit. OpenAI bills your account directly.
                    </p>
                </div>
                {!settings ? (
                    <Button
                        className="ml-auto"
                        variant="outline"
                        disabled={pending}
                        onClick={load}
                    >
                        View assistant settings
                    </Button>
                ) : (
                    <StatusBadge
                        tone={settings.key_configured ? 'success' : 'neutral'}
                    >
                        {settings.key_configured ? 'Key saved' : 'Key required'}
                    </StatusBadge>
                )}
            </div>
            {settings && (
                <fieldset className="grid min-w-0 gap-4" disabled={pending}>
                    <form
                        autoComplete="off"
                        className="grid gap-3"
                        key={settings.monthly_cap_micros}
                        onSubmit={async (e) => {
                            e.preventDefault();
                            const form = e.currentTarget;
                            const data = new FormData(form);
                            const raw = data.get('key');
                            const key =
                                typeof raw === 'string' ? raw.trim() : '';
                            if (
                                await send(hotel.update(code), {
                                    monthly_cap_micros: Math.round(
                                        Number(data.get('cap')) * 1000000,
                                    ),
                                    ...(key ? { openai_key: key } : {}),
                                })
                            ) {
                                form.reset();
                                await load();
                                setMessage('OpenAI settings saved.');
                            }
                        }}
                    >
                        <div className="grid gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(12rem,1fr)]">
                            <label className="grid gap-1.5">
                                {settings.key_configured
                                    ? 'Replace OpenAI API key (optional)'
                                    : 'OpenAI API key'}
                                <Input
                                    name="key"
                                    type="password"
                                    autoComplete="new-password"
                                    minLength={10}
                                    maxLength={512}
                                    required={!settings.key_configured}
                                    placeholder={
                                        settings.key_configured
                                            ? 'Leave blank to keep the saved key'
                                            : 'Paste your OpenAI API key'
                                    }
                                />
                            </label>
                            <label className="grid gap-1.5">
                                Monthly limit (USD)
                                <Input
                                    name="cap"
                                    type="number"
                                    min="0"
                                    max="1000"
                                    step="0.000001"
                                    required
                                    defaultValue={
                                        settings.monthly_cap_micros / 1000000
                                    }
                                />
                            </label>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="text-muted-foreground">
                                Estimated spend this month{' '}
                                {usd(settings.month_cost_micros)}
                            </span>
                            <Button className="ml-auto" type="submit">
                                Save OpenAI settings
                            </Button>
                        </div>
                    </form>
                    {capabilities.map(([scope, label]) => {
                        const row = settings.scopes.find(
                            (s) => s.scope === scope,
                        );
                        if (!row?.allowed) return null;
                        return (
                            <div
                                key={scope}
                                className="flex items-center justify-between gap-3 border-t pt-3"
                            >
                                {label}
                                <Switch
                                    aria-label={label}
                                    checked={row.enabled}
                                    onCheckedChange={async (enabled) => {
                                        if (
                                            await send(hotel.update(code), {
                                                scope,
                                                enabled,
                                                monthly_cap_micros:
                                                    settings.monthly_cap_micros,
                                            })
                                        ) {
                                            setSettings({
                                                ...settings,
                                                scopes: settings.scopes.map(
                                                    (s) =>
                                                        s.scope === scope
                                                            ? { ...s, enabled }
                                                            : s,
                                                ),
                                            });
                                        }
                                    }}
                                />
                            </div>
                        );
                    })}
                    <div className="flex justify-end">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => log(1)}
                        >
                            View usage
                        </Button>
                    </div>
                    {usage && (
                        <div className="grid gap-2">
                            {!usage.data.length && 'No usage recorded.'}
                            {usage.data.map((row) => (
                                <p key={row.id}>
                                    {row.created_at} · {row.model} ·{' '}
                                    {row.outcome} · {usd(row.cost_micros)}
                                </p>
                            ))}
                            <div className="flex justify-end gap-2">
                                <Button
                                    variant="outline"
                                    disabled={usage.current_page === 1}
                                    onClick={() => log(usage.current_page - 1)}
                                >
                                    Previous
                                </Button>
                                <Button
                                    variant="outline"
                                    disabled={!usage.next_page_url}
                                    onClick={() => log(usage.current_page + 1)}
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    )}
                </fieldset>
            )}
            {(message || pending) && (
                <p role="status">{pending ? 'Please wait…' : message}</p>
            )}
        </Card>
    );
}
