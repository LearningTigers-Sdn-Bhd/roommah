import { Circle, CircleCheck } from 'lucide-react';
export function ChannelReadiness({
    configured,
    ready,
    synced,
    connected,
}: {
    configured: boolean;
    ready: boolean;
    synced: boolean;
    connected: boolean;
}) {
    const checks = [
        ['Channel access', configured],
        ['Rooms and rates', ready],
        ['Property sync', synced],
        ['Booking site', connected],
    ] as const;
    return (
        <ul
            aria-label="Channel setup"
            className="grid grid-cols-2 gap-3 rounded-b-xl border-t bg-muted/25 px-4 py-3 text-sm @3xl:grid-cols-4"
        >
            {checks.map(([text, done]) => (
                <li key={text} className="flex items-center gap-2">
                    {done ? (
                        <CircleCheck className="size-4 shrink-0 text-emerald-600" />
                    ) : (
                        <Circle className="size-4 shrink-0 text-muted-foreground" />
                    )}
                    <span
                        className={
                            done ? 'font-medium' : 'text-muted-foreground'
                        }
                    >
                        {text}
                        <span className="sr-only">
                            {done ? 'Complete' : 'Pending'}
                        </span>
                    </span>
                </li>
            ))}
        </ul>
    );
}
