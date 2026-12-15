import type { ReactNode } from 'react';
export function RecordDetails({ items }: { items: Record<string, ReactNode> }) {
    return (
        <dl className="grid gap-4 rounded-xl border bg-card p-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
            {Object.entries(items).map(([label, value]) => (
                <div className="min-w-0 overflow-x-auto" key={label}>
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="mt-1 font-medium">{value ?? '—'}</dd>
                </div>
            ))}
        </dl>
    );
}
