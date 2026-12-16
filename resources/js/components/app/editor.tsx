import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';

export function Editor({
    title,
    children,
    save,
    pending,
    errors,
    refusal,
    open = false,
}: {
    title: string;
    children: ReactNode;
    save: () => void;
    pending: boolean;
    errors: object;
    refusal?: string;
    open?: boolean;
}) {
    return (
        <Card className="min-w-0 p-4">
            <details open={open}>
                <summary className="cursor-pointer font-semibold">
                    {title}
                </summary>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        save();
                    }}
                >
                    <fieldset
                        disabled={pending}
                        className="mt-4 grid min-w-0 items-end gap-4 sm:grid-cols-2"
                    >
                        {children}
                        <p
                            className="text-destructive sm:col-span-2"
                            role="alert"
                        >
                            {refusal} {Object.values(errors).join(' ')}
                        </p>
                        <Button>{pending ? 'Saving…' : 'Save'}</Button>
                    </fieldset>
                </form>
            </details>
        </Card>
    );
}
