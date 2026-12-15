import type { UrlMethodPair, UseFormSubmitArguments } from '@inertiajs/core';
import { useState, type ReactNode } from 'react';
import InputError from '@/components/app/input-error';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export function DetailDialog({
    title,
    description,
    label,
    form,
    action,
    children,
    fields = [],
    onClose,
    disabled,
    pending,
    preview,
    errors = form.errors,
    onSuccess,
}: {
    title: string;
    description: ReactNode;
    label: string;
    form: {
        processing: boolean;
        isDirty: boolean;
        errors: Record<string, string | undefined>;
        submit: (...args: UseFormSubmitArguments) => void;
    };
    action: UrlMethodPair;
    children: ReactNode;
    fields?: string[];
    onClose: () => void;
    disabled?: boolean;
    pending?: boolean;
    preview?: () => void;
    errors?: Record<string, string | undefined>;
    onSuccess?: () => void;
}) {
    const [discard, setDiscard] = useState(false);
    const busy = form.processing || !!pending;
    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 grid-cols-1 gap-5 overflow-y-auto pb-0 wrap-anywhere sm:max-w-xl">
                <DialogHeader className="pr-5">
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 grid-cols-1 gap-4"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (busy || disabled) return;
                        if (preview) {
                            preview();
                            return;
                        }
                        form.submit(action, {
                            preserveScroll: true,
                            onSuccess: () => {
                                onSuccess?.();
                                onClose();
                            },
                        });
                    }}
                >
                    <fieldset
                        disabled={busy}
                        className="grid min-w-0 grid-cols-1 gap-4"
                    >
                        {children}
                    </fieldset>
                    {Object.entries(errors).map(
                        ([key, message]) =>
                            !fields.includes(key) && (
                                <InputError
                                    role="alert"
                                    key={key}
                                    message={message}
                                />
                            ),
                    )}
                    <SaveBar
                        processing={busy}
                        disabled={disabled}
                        label={label}
                        onCancel={close}
                    />
                </form>
                <UnsavedChangesDialog
                    open={discard}
                    onOpenChange={setDiscard}
                    onDiscard={onClose}
                />
            </DialogContent>
        </Dialog>
    );
}
