import type { UrlMethodPair } from '@inertiajs/core';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useRefusableForm } from '@/hooks/use-refusable-form';
export function Trip({
    endpoint,
    note,
    ticked,
    label,
}: {
    endpoint: UrlMethodPair;
    note: string | null;
    ticked: boolean;
    label: string;
}) {
    const f = useRefusableForm({ ticked, note: note ?? '' });
    return (
        <form
            className="flex flex-wrap items-center gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                f.send(endpoint);
            }}
        >
            <label>
                <input
                    type="checkbox"
                    checked={f.data.ticked}
                    onChange={(e) => f.setData('ticked', e.target.checked)}
                />{' '}
                {label}
            </label>
            <Input
                className="w-48"
                aria-label="Trip note"
                placeholder="Trip note"
                maxLength={200}
                value={f.data.note}
                onChange={(e) => f.setData('note', e.target.value)}
            />
            <Button size="sm" disabled={!f.isDirty || f.processing}>
                Save
            </Button>
            <p role="alert">{f.refusal || Object.values(f.errors).join(' ')}</p>
        </form>
    );
}
