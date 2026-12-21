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
import { cn } from '@/lib/utils';

export function RoomFormDialog({
    title,
    icon,
    description,
    label,
    form,
    children,
    onClose,
    onSave,
    className,
}: {
    title: string;
    icon?: ReactNode;
    description: ReactNode;
    label: string;
    form: { processing: boolean; isDirty: boolean; refusal?: string };
    children: ReactNode;
    onClose: () => void;
    onSave: () => void;
    className?: string;
}) {
    const [discard, setDiscard] = useState(false);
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
            <DialogContent
                className={cn(
                    'max-h-[92dvh] scroll-pb-20 grid-cols-1 gap-5 overflow-y-auto pb-0 sm:max-w-xl',
                    className,
                )}
            >
                <DialogHeader icon={icon} className="wrap-anywhere">
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid min-w-0 grid-cols-1 gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        onSave();
                    }}
                >
                    <fieldset
                        disabled={form.processing}
                        className="grid min-w-0 grid-cols-1 gap-5"
                    >
                        {children}
                    </fieldset>
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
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
