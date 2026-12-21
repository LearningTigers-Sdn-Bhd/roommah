import { BellOff, Flag, NotebookPen, Wrench } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import type { Room } from './room-card';
import { useJsonForm } from '@/hooks/use-json-form';
import {
    priority,
    dnd,
    maintenance,
    remark,
} from '@/routes/housekeeping/rooms';

export function RoomNotes({
    room,
    property,
}: {
    room: Room;
    property: string;
}) {
    const [editor, setEditor] = useState<'priority' | 'remark' | null>(null);
    const form = useJsonForm({
        note: room.priority_note ?? '',
        remark: room.remark ?? '',
    });
    const args = { property, room: room.room_id };
    function saved() {
        setEditor(null);
        toast.success('Updated room ' + room.number);
    }
    const isPriority = editor === 'priority';
    return (
        <section className="grid gap-3 border-t border-foreground/10 pt-5">
            <h3 className="text-sm font-semibold">Flags and notes</h3>
            <div className="grid grid-cols-2 gap-2 [&>button]:h-auto [&>button]:min-h-10 [&>button]:justify-start [&>button]:rounded-lg [&>button]:border-foreground/10 [&>button]:px-3 [&>button]:text-left [&>button]:whitespace-normal [&>button]:shadow-none [&>button>svg]:opacity-70">
                <Button
                    disabled={form.processing}
                    variant={room.do_not_disturb ? 'destructive' : 'outline'}
                    onClick={() =>
                        form.send(dnd(args), saved, {
                            value: !room.do_not_disturb,
                        })
                    }
                >
                    <BellOff />
                    {room.do_not_disturb ? 'Clear DND' : 'Do not disturb'}
                </Button>
                <Button
                    disabled={form.processing}
                    variant={room.needs_maintenance ? 'secondary' : 'outline'}
                    onClick={() =>
                        form.send(maintenance(args), saved, {
                            value: !room.needs_maintenance,
                        })
                    }
                >
                    <Wrench />
                    {room.needs_maintenance
                        ? 'Clear repair flag'
                        : 'Maintenance'}
                </Button>
                <Button
                    disabled={form.processing}
                    variant="outline"
                    onClick={() => setEditor('priority')}
                >
                    <Flag />
                    {room.is_priority ? 'Edit priority' : 'Set priority'}
                </Button>
                <Button
                    disabled={form.processing}
                    variant="outline"
                    onClick={() => setEditor('remark')}
                >
                    <NotebookPen />
                    {room.remark ? 'Edit note' : 'Add note'}
                </Button>
            </div>
            {editor && (
                <form
                    className="grid gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (isPriority)
                            form.send(priority(args), saved, {
                                value: true,
                                note: form.data.note,
                            });
                        else
                            form.send(remark(args), saved, {
                                remark: form.data.remark,
                            });
                    }}
                >
                    <label className="text-sm font-medium" htmlFor="room-note">
                        {isPriority
                            ? 'Priority reason (optional)'
                            : 'Room note'}
                    </label>
                    <Textarea
                        key={editor}
                        autoFocus
                        id="room-note"
                        maxLength={isPriority ? 200 : 500}
                        value={isPriority ? form.data.note : form.data.remark}
                        onChange={(event) =>
                            form.setData(
                                isPriority ? 'note' : 'remark',
                                event.target.value,
                            )
                        }
                    />
                    <div className="flex flex-wrap justify-end gap-2">
                        {isPriority && room.is_priority && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing}
                                onClick={() =>
                                    form.send(
                                        priority(args),
                                        () => {
                                            form.setData('note', '');
                                            saved();
                                        },
                                        { value: false },
                                    )
                                }
                            >
                                Clear priority
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={form.processing}
                            onClick={() => {
                                form.setData({
                                    note: room.priority_note ?? '',
                                    remark: room.remark ?? '',
                                });
                                setEditor(null);
                            }}
                        >
                            Cancel
                        </Button>
                        <Button disabled={form.processing}>
                            {isPriority ? 'Save priority' : 'Save note'}
                        </Button>
                    </div>
                </form>
            )}
            <InputError
                role="alert"
                message={form.refusal ?? Object.values(form.errors)[0]}
            />
        </section>
    );
}
