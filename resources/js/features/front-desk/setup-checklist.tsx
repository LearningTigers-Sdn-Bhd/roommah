import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { index, dismiss } from '@/routes/property/setup-recommendations';
import { useGuestRequest } from '@/hooks/use-guest-request';
import { Button } from '@/components/ui/button';
type Step = {
    key: string;
    label: string;
    url: string;
    done: boolean;
    dismissed: boolean;
};
export function SetupChecklist({ code }: { code: string }) {
    const { send, message } = useGuestRequest();
    const [items, setItems] = useState<Step[]>();
    useEffect(() => {
        void send<{ items: Step[] }>(index(code)).then((result) =>
            setItems(result?.items),
        );
    }, [code, send]);
    const remaining = items?.filter((s) => !s.done && !s.dismissed);
    if (message)
        return (
            <p role="alert" className="text-sm">
                Could not load setup suggestions.
            </p>
        );
    if (!remaining?.length) return null;
    return (
        <details className="rounded-xl border bg-card p-4 text-sm">
            <summary className="cursor-pointer font-medium">
                Recommended setup · {remaining.length} remaining
            </summary>
            {remaining.map((s) => (
                <div
                    key={s.key}
                    className="mt-3 flex items-center justify-between gap-2 border-t pt-2"
                >
                    <Link className="underline underline-offset-4" href={s.url}>
                        {s.label}
                    </Link>
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() =>
                            router.post(
                                dismiss([code, s.key]).url,
                                {},
                                {
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        setItems(
                                            items?.filter(
                                                (i) => i.key !== s.key,
                                            ),
                                        ),
                                },
                            )
                        }
                    >
                        Dismiss
                    </Button>
                </div>
            ))}
        </details>
    );
}
