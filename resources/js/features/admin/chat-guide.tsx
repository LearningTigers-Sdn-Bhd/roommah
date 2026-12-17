import {
    Check,
    Copy,
    Code2,
    ChevronDown,
    ArrowUpRight,
    ArrowDownLeft,
    ListTree,
    CircleHelp,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';

export function CopyValue({ value, label }: { value: string; label: string }) {
    const [copied, copy] = useClipboard();
    const [failed, setFailed] = useState(false);
    return (
        <div className="ml-auto flex flex-wrap items-center justify-end gap-2">
            {failed && (
                <span role="alert" className="text-xs text-destructive">
                    Select the text and copy it manually.
                </span>
            )}
            <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={async () => setFailed(!(await copy(value)))}
            >
                {copied === value ? (
                    <>
                        <Check />
                        Copied
                    </>
                ) : (
                    <>
                        <Copy />
                        Copy {label}
                    </>
                )}
            </Button>
        </div>
    );
}

export function MessageUrl({ url }: { url: string }) {
    return (
        <section className="grid min-w-0 content-center gap-3 rounded-xl border p-4">
            <div className="flex flex-wrap items-center gap-2">
                <h3 className="font-semibold">Message URL</h3>
                <CopyValue value={url} label="URL" />
            </div>
            <div className="flex min-w-0 items-start gap-3 rounded-lg bg-muted px-3 py-2.5 font-mono text-xs">
                <strong className="text-primary">POST</strong>
                <code className="wrap-anywhere select-all">{url}</code>
            </div>
        </section>
    );
}

function Example({ reply = false, value }: { reply?: boolean; value: string }) {
    const Icon = reply ? ArrowDownLeft : ArrowUpRight;
    return (
        <section className="flex min-w-0 flex-col overflow-hidden rounded-xl border">
            <div className="flex flex-wrap items-center gap-2 border-b px-3 py-2">
                <Icon aria-hidden className="size-4 text-muted-foreground" />
                <h4 className="font-semibold">
                    {reply ? 'Example reply' : 'Request'}
                </h4>
                <span
                    className={
                        reply
                            ? 'rounded-md bg-emerald-500/10 px-1.5 py-0.5 font-mono text-xs font-medium text-emerald-700 dark:text-emerald-300'
                            : 'rounded-md bg-primary/10 px-1.5 py-0.5 font-mono text-xs font-medium text-primary'
                    }
                >
                    {reply ? '200 OK' : 'POST'}
                </span>
                <CopyValue label={reply ? 'reply' : 'request'} value={value} />
            </div>
            <pre className="flex-1 bg-muted/40 p-4 font-mono text-xs leading-5 wrap-anywhere whitespace-pre-wrap select-all">
                <code>{value}</code>
            </pre>
        </section>
    );
}
const steps = [
    [
        'Receive a message',
        'Start with a trigger in your messaging app. Keep each guest’s conversation separate.',
    ],
    [
        'Send it to Roommah',
        'Use an HTTP Request step with the message URL above. Save the token as a Bearer credential and send the guest’s text as JSON.',
    ],
    [
        'Reply to the guest',
        <>
            Send <code>reply</code> back to the same chat. If{' '}
            <code>escalated</code> is true, route the conversation to staff.
        </>,
    ],
] as const;
const fields = [
    ['message', 'Required', 'The guest’s question, up to 2,000 characters.'],
    [
        'thread_id',
        'Optional',
        'Leave out of the first request. Reuse the returned UUID only for the same conversation.',
    ],
    [
        'handover',
        'Optional',
        'Set to true when the guest asks to speak to staff.',
    ],
    [
        'Idempotency-Key',
        'Optional header',
        'Reuse the same key when retrying a message. Use a new key for each new message.',
    ],
];
const errors = [
    [
        '401',
        'Invalid token',
        'Check the token. Replace it if expired or revoked.',
    ],
    [
        '404',
        'Not found',
        'Check the property URL, Chat API access, OpenAI key and conversation ID.',
    ],
    [
        '409',
        'Conflict',
        'Wait for the previous request to finish. Check whether you reused a key for a different message.',
    ],
    ['422', 'Invalid input', 'Check the message length and optional fields.'],
    [
        '429',
        'Rate limit',
        'Wait before retrying. Each connection allows 60 messages per minute.',
    ],
];
export function ChatGuide({ url }: { url: string }) {
    const request = [
        'POST ' + url,
        'Authorization: Bearer <token>',
        'Content-Type: application/json',
        '',
        JSON.stringify({ message: 'What time is check-in?' }, null, 2),
    ].join('\n');
    const response = JSON.stringify(
        {
            thread_id: '01922339-a001-7000-b001-000000000001',
            reply: 'Check-in starts at 3 pm.',
            escalated: false,
        },
        null,
        2,
    );

    return (
        <details open className="group min-w-0 rounded-xl border text-sm">
            <summary className="flex cursor-pointer list-none items-center gap-2 rounded-xl px-4 py-3.5 font-semibold group-open:rounded-b-none group-open:border-b hover:bg-muted/40">
                <Code2 className="size-4 shrink-0 text-primary" />
                Setup guide for n8n and other tools
                <ChevronDown className="ml-auto size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180 motion-reduce:transition-none" />
            </summary>
            <div className="grid min-w-0 grid-cols-1 gap-5 p-4 @4xl:p-5">
                <ol className="grid gap-4 @3xl:grid-cols-3 @3xl:gap-6">
                    {steps.map(([title, body], i) => (
                        <li key={title} className="flex items-start gap-3">
                            <span className="grid size-7 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary">
                                {i + 1}
                            </span>
                            <div>
                                <h4 className="pt-0.5 font-semibold">
                                    {title}
                                </h4>
                                <p className="mt-1 leading-5 text-muted-foreground [&_code]:font-mono [&_code]:text-xs [&_code]:text-foreground">
                                    {body}
                                </p>
                            </div>
                        </li>
                    ))}
                </ol>
                <div className="grid min-w-0 grid-cols-1 gap-4 @3xl:grid-cols-2 @3xl:gap-x-6">
                    <Example value={request} />
                    <Example reply value={response} />
                    <section className="min-w-0">
                        <h4 className="flex items-center gap-2 border-b pb-2.5 font-semibold">
                            <ListTree
                                aria-hidden
                                className="size-4 text-muted-foreground"
                            />
                            Request fields
                        </h4>
                        <dl className="divide-y">
                            {fields.map(([key, kind, description]) => (
                                <div
                                    key={key}
                                    className="grid gap-1 py-2.5 last:pb-0 @4xl:grid-cols-[8.5rem_1fr] @4xl:gap-3"
                                >
                                    <dt className="flex flex-wrap items-baseline gap-x-2 text-xs @4xl:flex-col">
                                        <code className="font-medium">
                                            {key}
                                        </code>
                                        <span
                                            className={
                                                kind === 'Required'
                                                    ? 'font-medium text-primary'
                                                    : 'text-muted-foreground'
                                            }
                                        >
                                            {kind}
                                        </span>
                                    </dt>
                                    <dd className="text-muted-foreground">
                                        {description}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                    <section className="min-w-0">
                        <h4 className="flex items-center gap-2 border-b pb-2.5 font-semibold">
                            <CircleHelp
                                aria-hidden
                                className="size-4 text-muted-foreground"
                            />
                            Troubleshooting
                        </h4>
                        <dl className="divide-y">
                            {errors.map(([code, title, help]) => (
                                <div
                                    key={code}
                                    className="grid items-baseline gap-1 py-2.5 last:pb-0 @5xl:grid-cols-[9rem_1fr] @5xl:gap-3"
                                >
                                    <dt className="flex items-center gap-2 text-[13px] font-medium">
                                        <code className="rounded bg-muted px-1.5 py-0.5 text-xs">
                                            {code}
                                        </code>
                                        {title}
                                    </dt>
                                    <dd className="text-muted-foreground">
                                        {help}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                </div>
            </div>
        </details>
    );
}
