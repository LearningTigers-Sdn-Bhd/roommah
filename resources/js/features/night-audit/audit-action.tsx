import type { UrlMethodPair } from '@inertiajs/core';
import type { LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { useJsonForm } from '@/hooks/use-json-form';
export function AuditAction({
    title,
    description,
    route,
    fields = {},
    reasonLimit,
    onDone,
    icon: Icon,
    className,
    onClose,
}: {
    title: string;
    description: ReactNode;
    route: UrlMethodPair;
    fields?: Record<string, string | number | boolean>;
    reasonLimit?: number;
    onDone?: () => void;
    icon?: LucideIcon;
    className?: string;
    /** Given by a menu: the dialog is open as soon as it mounts and has no button of its own. */
    onClose?: () => void;
}) {
    const [open, setOpen] = useState(!!onClose);
    const form = useJsonForm<Record<string, string | number | boolean>>(
        reasonLimit ? { ...fields, reason: '' } : fields,
    );
    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (form.processing) return;
                setOpen(value);
                if (!value) onClose?.();
            }}
        >
            {!onClose && (
                <DialogTrigger asChild>
                    <Button size="sm" variant="outline" className={className}>
                        {Icon && <Icon aria-hidden />}
                        {title}
                    </Button>
                </DialogTrigger>
            )}
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.send(route, () => {
                            setOpen(false);
                            toast.success('Audit checks updated.');
                            onDone?.();
                            onClose?.();
                        });
                    }}
                >
                    {reasonLimit && (
                        <label className="grid gap-2 text-sm">
                            Reason
                            <Textarea
                                required
                                maxLength={reasonLimit}
                                value={String(form.data.reason)}
                                onChange={(e) =>
                                    form.setData('reason', e.target.value)
                                }
                                aria-invalid={!!form.errors.reason}
                            />
                            <InputError message={form.errors.reason} />
                        </label>
                    )}
                    <InputError
                        role="alert"
                        message={
                            form.refusal ||
                            Object.entries(form.errors)
                                .filter(([key]) => key !== 'reason')
                                .map(([, msg]) => msg)
                                .join(' ')
                        }
                    />
                    <DialogFooter>
                        <Button
                            variant="outline"
                            type="button"
                            disabled={form.processing}
                            onClick={() => {
                                setOpen(false);
                                onClose?.();
                            }}
                        >
                            Cancel
                        </Button>
                        <Button
                            disabled={
                                form.processing ||
                                (!!reasonLimit &&
                                    !String(form.data.reason).trim())
                            }
                        >
                            {form.processing
                                ? 'Saving…'
                                : 'Confirm ' + title.toLowerCase()}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
