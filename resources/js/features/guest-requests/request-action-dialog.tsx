import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/app/input-error';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { KindIcon } from '@/features/guest-requests/kind-icon';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel, FieldTitle } from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    actionLabels,
    type GuestRequest,
    type RequestAction,
} from '@/features/guest-requests/request-table';
import { useJsonForm } from '@/hooks/use-json-form';
import {
    assign,
    cancel,
    reopen,
    resolve,
    start,
} from '@/routes/guest-requests';

const routes = { assign, cancel, reopen, resolve, start };
const messages = {
    assign: 'Assignment updated.',
    cancel: 'Request cancelled.',
    reopen: 'Request reopened.',
    resolve: 'Request resolved.',
    start: 'Request in progress.',
};

export function RequestActionDialog({
    property,
    request,
    action,
    staff,
    onClose,
}: {
    property: string;
    request: GuestRequest;
    action: RequestAction;
    staff: { id: number; name: string }[];
    onClose: () => void;
}) {
    const cancelling = action === 'cancel';
    const needsNote = cancelling || action === 'resolve';
    const form = useJsonForm({
        assigned_to: action === 'assign' ? request.assigned_to : undefined,
        resolution_note: needsNote ? '' : undefined,
    });
    const [discard, setDiscard] = useState(false);
    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }
    const title = actionLabels[action] + ' request';
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] overflow-y-auto">
                <DialogHeader className="min-w-0">
                    <DialogTitle>{title}</DialogTitle>
                </DialogHeader>
                <div className="flex min-w-0 items-start gap-3 rounded-xl border bg-muted/40 p-3">
                    <KindIcon type={request.type} />
                    <div className="min-w-0">
                        <p className="text-sm font-semibold">
                            {request.room_number
                                ? 'Room ' + request.room_number
                                : 'Stay'}
                        </p>
                        <DialogDescription className="wrap-anywhere whitespace-pre-wrap">
                            {request.details}
                        </DialogDescription>
                    </div>
                </div>
                <form
                    className="grid min-w-0 gap-5"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.send(
                            routes[action]({
                                property,
                                guestRequest: request.id,
                            }),
                            () => {
                                toast.success(messages[action]);
                                onClose();
                            },
                        );
                    }}
                >
                    {action === 'assign' && (
                        <Field className="min-w-0">
                            <FieldTitle>Assignee</FieldTitle>
                            <Combobox
                                label="Assignee"
                                placeholder={
                                    request.assignee_name ?? 'Choose staff'
                                }
                                options={[
                                    { value: 'none', label: 'Unassigned' },
                                    ...staff.map(({ id, name }) => ({
                                        value: String(id),
                                        label: name,
                                    })),
                                ]}
                                value={
                                    form.data.assigned_to?.toString() ?? 'none'
                                }
                                onValueChange={(value) =>
                                    form.setData(
                                        'assigned_to',
                                        value === 'none' ? null : Number(value),
                                    )
                                }
                                disabled={form.processing}
                            />
                            <InputError
                                role="alert"
                                message={form.errors.assigned_to}
                            />
                        </Field>
                    )}
                    {needsNote && (
                        <Field>
                            <FieldLabel htmlFor="resolution_note">
                                {cancelling
                                    ? 'Cancellation reason'
                                    : 'Resolution note (optional)'}
                            </FieldLabel>
                            <Textarea
                                id="resolution_note"
                                name="resolution_note"
                                maxLength={500}
                                required={cancelling}
                                disabled={form.processing}
                                aria-invalid={!!form.errors.resolution_note}
                                aria-describedby={
                                    form.errors.resolution_note
                                        ? 'note-error'
                                        : undefined
                                }
                                value={form.data.resolution_note}
                                onChange={(event) =>
                                    form.setData(
                                        'resolution_note',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                role="alert"
                                id="note-error"
                                message={form.errors.resolution_note}
                            />
                        </Field>
                    )}
                    {action === 'reopen' && (
                        <p className="text-sm">
                            Reopening clears the closing time and any resolution
                            note or cancellation reason.
                        </p>
                    )}
                    {action === 'start' && (
                        <p className="text-sm">
                            Mark this request as in progress?
                        </p>
                    )}
                    <InputError
                        role="alert"
                        message={form.refusal ?? undefined}
                    />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={close}
                        >
                            Back
                        </Button>
                        <Button
                            type="submit"
                            variant={cancelling ? 'destructive' : 'default'}
                            disabled={
                                form.processing ||
                                (action === 'assign' && !form.isDirty)
                            }
                        >
                            {form.processing && <Spinner />}
                            {action === 'assign' ? 'Save assignment' : title}
                        </Button>
                    </DialogFooter>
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
