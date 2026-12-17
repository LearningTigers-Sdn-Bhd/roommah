import { ArrowRight, KeyRound } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/app/status-badge';
import { Switch } from '@/components/ui/switch';
import { chatApi } from '@/routes/admin/properties';
import type { Assistant } from './property-features-card';

const groups = [
    {
        title: 'Places',
        note: 'Where guests can reach the assistant',
        rows: [
            {
                scope: 'concierge',
                label: 'Concierge page',
                note: 'Guests can ask questions through the property guide and their stay link.',
            },
            {
                scope: 'api',
                label: 'Chat API',
                note: 'Connect a messaging tool such as n8n to forward guest questions.',
            },
        ],
    },
    {
        title: 'Capabilities',
        note: 'What the assistant can help guests with',
        rows: [
            {
                scope: 'stay_details',
                label: 'Stay details',
                note: 'Answer questions about a guest’s own reservation and stay.',
            },
            {
                scope: 'room_quotes',
                label: 'Room quotes',
                note: 'Check availability and quote room prices for the requested dates.',
            },
        ],
    },
];
export function AssistantPermissions({
    code,
    assistant,
    disabled,
    onChange,
}: {
    code: string;
    assistant: Assistant;
    disabled: boolean;
    onChange: (scope: string, value: boolean) => void;
}) {
    return (
        <>
            <div className="flex flex-wrap items-center gap-3 rounded-lg bg-muted/50 px-3 py-2.5 text-sm">
                <KeyRound className="size-4 shrink-0 text-muted-foreground" />
                <div className="min-w-0 flex-1 basis-56">
                    <h4 className="font-medium">OpenAI API key</h4>
                    <p className="text-muted-foreground">
                        The property owner adds this in Settings → General → AI
                        assistant and pays OpenAI directly.
                    </p>
                </div>
                <StatusBadge
                    tone={assistant.key_configured ? 'success' : 'neutral'}
                >
                    {assistant.key_configured ? 'Key saved' : 'Key required'}
                </StatusBadge>
            </div>
            {groups.map((group) => (
                <section
                    aria-label={group.title}
                    key={group.title}
                    className="grid gap-3"
                >
                    <div className="text-xs text-muted-foreground">
                        <h4 className="font-semibold tracking-wide uppercase">
                            {group.title}
                        </h4>
                        <p>{group.note}</p>
                    </div>
                    {group.rows.map(({ scope, label, note }) => {
                        const allowed = assistant.scopes.some(
                            (row) => row.scope === scope && row.allowed,
                        );
                        return (
                            <div
                                key={scope}
                                className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 text-sm @2xl:grid-cols-[minmax(0,1fr)_auto_auto]"
                            >
                                <div className="grid gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h5 className="font-medium">{label}</h5>
                                        {scope === 'api' && allowed && (
                                            <StatusBadge
                                                tone={
                                                    assistant.connections
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {assistant.connections} active
                                            </StatusBadge>
                                        )}
                                    </div>
                                    <p
                                        className="text-muted-foreground"
                                        id={'scope-' + scope}
                                    >
                                        {note}
                                    </p>
                                </div>
                                {scope === 'api' && allowed && (
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="outline"
                                        className="col-span-2 row-start-2 justify-self-end @2xl:col-span-1 @2xl:col-start-2 @2xl:row-start-1"
                                    >
                                        <Link href={chatApi(code)}>
                                            Manage connections <ArrowRight />
                                        </Link>
                                    </Button>
                                )}
                                <Switch
                                    aria-label={label}
                                    aria-describedby={'scope-' + scope}
                                    checked={allowed}
                                    disabled={disabled}
                                    onCheckedChange={(next) =>
                                        onChange(scope, next)
                                    }
                                    className="col-start-2 row-start-1 scale-110 cursor-pointer @2xl:col-start-3"
                                />
                            </div>
                        );
                    })}
                </section>
            ))}
        </>
    );
}
