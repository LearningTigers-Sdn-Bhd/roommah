import type { UrlMethodPair } from '@inertiajs/core';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import type { ReactNode } from 'react';
import InputError from '@/components/app/input-error';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';

export function DetailConfirm({
    title,
    description,
    label,
    action,
    onClose,
    destructive = true,
}: {
    title: string;
    description: ReactNode;
    label: string;
    action: UrlMethodPair;
    onClose: () => void;
    destructive?: boolean;
}) {
    const form = useRefusableForm({});
    return (
        <AlertDialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <AlertDialogContent className="max-h-[92dvh] overflow-y-auto wrap-anywhere">
                <AlertDialogHeader>
                    <AlertDialogTitle>{title}</AlertDialogTitle>
                    <AlertDialogDescription>
                        {description}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                {Object.entries(form.errors).map(([key, message]) => (
                    <InputError
                        role="alert"
                        key={key}
                        message={
                            typeof message === 'string' ? message : undefined
                        }
                    />
                ))}
                <InputError role="alert" message={form.refusal} />
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={form.processing}>
                        Go back
                    </AlertDialogCancel>
                    <Button
                        variant={destructive ? 'destructive' : 'default'}
                        disabled={form.processing}
                        onClick={() => form.send(action, onClose)}
                    >
                        {label}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
