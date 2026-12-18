export function StatusRing({
    segments,
    value,
    label,
}: {
    segments: { color: string; count: number; status: string }[];
    value: string;
    label: string;
}) {
    const visible = segments.filter((s) => s.count > 0);
    const total = visible.reduce((n, s) => n + s.count, 0);
    return (
        <div className="relative grid size-32 shrink-0 place-items-center @5xl:size-40">
            <svg
                aria-hidden
                viewBox="0 0 100 100"
                className="absolute inset-0 -rotate-90 fill-none stroke-current"
                strokeWidth="13"
            >
                {!total && (
                    <circle cx="50" cy="50" r="43" className="text-muted" />
                )}
                {visible.map(({ status, count, color }, i) => {
                    const start = visible
                        .slice(0, i)
                        .reduce((total, s) => total + s.count, 0);
                    return (
                        <circle
                            key={status}
                            cx="50"
                            cy="50"
                            r="43"
                            pathLength={total}
                            strokeDasharray={`${count} ${total}`}
                            strokeDashoffset={-start}
                            className={color}
                        />
                    );
                })}
            </svg>
            <div className="text-center">
                <strong className="block text-2xl font-semibold tracking-tight">
                    {value}
                </strong>
                <span className="text-xs text-muted-foreground">{label}</span>
            </div>
        </div>
    );
}
