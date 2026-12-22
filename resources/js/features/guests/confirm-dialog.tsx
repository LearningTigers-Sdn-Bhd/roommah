import type { Page, UrlMethodPair } from '@inertiajs/core';
import { useState, type ReactNode } from 'react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useRefusableForm } from '@/hooks/use-refusable-form';

type Props = {
    open: boolean;
    onClose: () => void;
    title: string;
    description: ReactNode;
    route: UrlMethodPair;
    confirm: string;
    destructive?: boolean;
    /** Extra request data, such as the guest ids of a bulk action. */
    data?: Record<string, number | number[]>;
    /** Asks for a required reason. */
    reason?: boolean;
    /** Asks the user to type Confirm, for actions that cannot be undone. */
    typed?: boolean;
    onDone?: (page: Page) => void;
};

/** One confirmation for every guest action. Mount it only while open, so it starts empty. */
export function ConfirmDialog({
    open,
    onClose,
    title,
    description,
    route,
    confirm,
    destructive,
    data = {},
    reason,
    typed,
    onDone,
}: Props) {
    const form = useRefusableForm({ reason: '', confirmation: '' });
    const [ready, setReady] = useState(!typed);
    const errors = form.errors as Record<string, string | undefined>;
    form.transform((fields) => ({ ...data, ...fields }));

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => !next && !form.processing && onClose()}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.send(route, (page) => {
                            onDone?.(page);
                            onClose();
                        });
                    }}
                >
                    {reason && (
                        <label className="grid gap-1.5 text-sm font-medium">
                            Reason
                            <Textarea
                                required
                                autoFocus
                                maxLength={500}
                                placeholder="What happened? Staff see this on the guest profile."
                                value={form.data.reason}
                                aria-invalid={!!form.errors.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                            />
                        </label>
                    )}
                    {typed && (
                        <label className="grid gap-1.5 text-sm font-medium">
                            Type Confirm to continue
                            <Input
                                autoComplete="off"
                                placeholder="Confirm"
                                value={form.data.confirmation}
                                onChange={(event) => {
                                    form.setData(
                                        'confirmation',
                                        event.target.value,
                                    );
                                    setReady(
                                        event.target.value.trim() === 'Confirm',
                                    );
                                }}
                            />
                        </label>
                    )}
                    <InputError
                        role="alert"
                        message={
                            form.refusal ?? Object.values(errors).join(' ')
                        }
                    />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button
                            variant={destructive ? 'destructive' : 'default'}
                            disabled={form.processing || !ready}
                        >
                            {form.processing && <Spinner />}
                            {confirm}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
