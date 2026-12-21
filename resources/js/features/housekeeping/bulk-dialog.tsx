import { Combobox } from '@/components/ui/combobox';
import { useState } from 'react';
import { toast } from 'sonner';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { SaveBar } from '@/components/app/save-bar';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { useJsonForm } from '@/hooks/use-json-form';
import { bulk } from '@/routes/housekeeping/rooms';
import type { Room, UpdateAccess } from './room-card';

type Action = App.Enums.Housekeeping.HousekeepingBulkAction;
const actions: Record<Action, string> = {
    assign: 'Assign housekeeper',
    mark_clean: 'Mark clean',
    mark_dirty: 'Mark dirty',
    mark_inspected: 'Mark inspected',
    set_priority: 'Set priority',
    clear_priority: 'Clear priority',
    add_remark: 'Append note',
    needs_maintenance: 'Flag for maintenance',
};
const reasons: Record<string, string> = {
    out_of_service: 'Room is blocked.',
    invalid_transition: 'Check the current status first.',
    inspection_required: 'Ask a supervisor to inspect.',
    remark_too_long:
        'Combined note exceeds 500 characters. Shorten the note and retry.',
    inactive_housekeeper: 'Choose an active housekeeper.',
    foreign_housekeeper: 'Search staff by name at this property.',
};

export function BulkDialog({
    rooms,
    access,
    assignees,
    close,
    complete,
}: {
    rooms: Room[];
    access: UpdateAccess;
    assignees: EnumOption[];
    close: () => void;
    complete: (failed: number[]) => void;
}) {
    const [action, setAction] = useState<Action>('assign');
    const form = useJsonForm({ assigned_to: '', remark: '' });
    const [failures, setFailures] = useState<string[]>([]);
    function submit() {
        form.send(
            bulk({ property: access.property }),
            (body) => {
                const result = JSON.parse(body) as {
                    updated: number;
                    failed: Record<string, string>;
                };
                const failed = rooms.filter(
                    (room) => result.failed[room.room_id],
                );
                if (result.updated + failed.length !== rooms.length) {
                    toast.warning(
                        'Some rooms are no longer available. Review the refreshed list.',
                    );
                }
                if (result.updated)
                    toast.success(
                        'Updated ' +
                            result.updated +
                            ' of ' +
                            rooms.length +
                            ' rooms.',
                    );
                setFailures(
                    failed.map(
                        (room) =>
                            'Room ' +
                            room.number +
                            ' · ' +
                            (reasons[result.failed[room.room_id]] ??
                                'Refresh and review this room.'),
                    ),
                );
                complete(failed.map((room) => room.room_id));
            },
            {
                room_ids: rooms.map((room) => room.room_id),
                action,
                assigned_to:
                    action === 'assign' &&
                    form.data.assigned_to !== 'unassigned'
                        ? Number(form.data.assigned_to)
                        : null,
                remark: action === 'add_remark' ? form.data.remark : null,
            },
        );
    }
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) close();
            }}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto pb-0">
                <DialogHeader>
                    <DialogTitle>
                        Update {rooms.length}{' '}
                        {rooms.length === 1 ? 'room' : 'rooms'}
                    </DialogTitle>
                    <DialogDescription className="max-h-24 overflow-y-auto wrap-anywhere">
                        {rooms.map((room) => room.number).join(', ')}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                >
                    <label htmlFor="bulk-action">Action</label>
                    <EnumSelect<Action>
                        id="bulk-action"
                        value={action}
                        options={(Object.keys(actions) as Action[])
                            .filter(
                                (key) =>
                                    key !== 'mark_inspected' ||
                                    access.canInspect,
                            )
                            .map((value) => ({ value, label: actions[value] }))}
                        onValueChange={(value) => {
                            setAction(value);
                            setFailures([]);
                        }}
                    />
                    {action === 'assign' && (
                        <>
                            <label htmlFor="bulk-who">Housekeeper</label>
                            <Combobox
                                label="Housekeeper"
                                className="w-full"
                                disabled={form.processing}
                                id="bulk-who"
                                value={form.data.assigned_to}
                                placeholder="Choose a housekeeper"
                                options={assignees}
                                onValueChange={(value) =>
                                    form.setData('assigned_to', value)
                                }
                            />
                        </>
                    )}
                    {action === 'add_remark' && (
                        <>
                            <label htmlFor="bulk-note">
                                Add to existing room notes
                            </label>
                            <Textarea
                                required
                                id="bulk-note"
                                maxLength={500}
                                value={form.data.remark}
                                onChange={(event) =>
                                    form.setData('remark', event.target.value)
                                }
                            />
                        </>
                    )}
                    {action.startsWith('mark_') &&
                        rooms.some((room) => room.beds.length > 0) && (
                            <p>
                                This changes all active beds in the selected
                                dorms.
                            </p>
                        )}
                    {failures.length > 0 && (
                        <div role="alert" className="text-sm text-destructive">
                            Only rooms that failed remain selected.
                            {failures.map((reason) => (
                                <p key={reason}>{reason}</p>
                            ))}
                        </div>
                    )}
                    <InputError
                        role="alert"
                        message={form.refusal ?? Object.values(form.errors)[0]}
                    />
                    <SaveBar
                        onCancel={close}
                        processing={form.processing}
                        disabled={
                            (action === 'assign' && !form.data.assigned_to) ||
                            (action === 'add_remark' &&
                                !form.data.remark.trim())
                        }
                        label={actions[action]}
                    />
                </form>
            </DialogContent>
        </Dialog>
    );
}
