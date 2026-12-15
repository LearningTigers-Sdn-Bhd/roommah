import type { UrlMethodPair } from '@inertiajs/core';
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
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { OfficeField, type FieldSpec } from '@/components/app/office-field';
export function ActionDialog({
    title,
    description,
    route,
    fields = [],
    values = {},
    confirm = 'Confirm',
    initiallyOpen = false,
    children,
}: {
    title: string;
    description: string;
    route: UrlMethodPair;
    fields?: FieldSpec[];
    values?: Record<string, string | boolean | number>;
    confirm?: string;
    initiallyOpen?: boolean;
    children?: ReactNode;
}) {
    const [open, setOpen] = useState(initiallyOpen);
    const form = useRefusableForm<Record<string, string | boolean | number>>({
        ...Object.fromEntries(
            fields.map((f) => [f.name, f.type === 'checkbox' ? false : '']),
        ),
        ...values,
    });
    return (
        <Dialog
            open={open}
            onOpenChange={(v) => {
                if (!form.processing) setOpen(v);
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    {title}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                {children}
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.send(route, (page) => {
                            setOpen(false);
                            form.reset();
                            if (!page.flash.toast)
                                toast.success(title + ' · Saved');
                        });
                    }}
                >
                    {fields.map((field) => (
                        <OfficeField
                            key={field.name}
                            field={field}
                            value={form.data[field.name]}
                            error={form.errors[field.name]}
                            change={(v) => form.setData(field.name, v)}
                        />
                    ))}
                    <InputError
                        role="alert"
                        message={
                            form.refusal ||
                            Object.entries(form.errors)
                                .filter(
                                    ([k]) => !fields.some((f) => f.name === k),
                                )
                                .map(([, v]) => v)
                                .join(' ')
                        }
                    />
                    <DialogFooter>
                        <Button
                            variant="outline"
                            type="button"
                            disabled={form.processing}
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button disabled={form.processing}>
                            {form.processing ? 'Working…' : confirm}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
