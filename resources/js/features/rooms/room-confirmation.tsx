import type { UrlMethodPair } from '@inertiajs/core';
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
import { useRefusableForm } from '@/hooks/use-refusable-form';

export function RoomConfirmation({
    title,
    description,
    route,
    label,
    destructive = true,
    data = {},
    onClose,
}: {
    title: string;
    description: ReactNode;
    route: UrlMethodPair;
    label: string;
    destructive?: boolean;
    data?: Record<string, number[]>;
    onClose: () => void;
}) {
    const form = useRefusableForm(data);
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
                <InputError role="alert" message={form.refusal} />
                {Object.entries<string>(form.errors).map(([key, message]) => (
                    <InputError role="alert" key={key} message={message} />
                ))}
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={form.processing}>
                        Go back
                    </AlertDialogCancel>
                    <Button
                        variant={destructive ? 'destructive' : 'default'}
                        disabled={form.processing}
                        onClick={() => form.send(route, onClose)}
                    >
                        {label}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
