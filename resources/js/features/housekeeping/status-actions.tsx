import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/app/input-error';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type {
    Bed,
    Room,
    UpdateAccess,
} from '@/features/housekeeping/room-card';
import type { Move } from '@/features/housekeeping/status-labels';
import { useJsonForm } from '@/hooks/use-json-form';
import { status as roomStatus } from '@/routes/housekeeping/rooms';
import { status as bedStatus } from '@/routes/housekeeping/rooms/beds';

const labels: Record<Move, string> = {
    dirty: 'Mark dirty',
    clean: 'Mark clean',
    inspected: 'Mark inspected',
};
type Props = { room: Room; bed?: Bed; access: UpdateAccess };

export function StatusActions({ room, bed, access }: Props) {
    const unit = bed ?? room;
    if (!unit.moves.length) return null;
    const target = bed
        ? 'room ' + room.number + ', bed ' + bed.label
        : 'room ' + room.number;
    return (
        <div
            className="flex flex-wrap gap-2"
            role="group"
            aria-label={'Status for ' + target}
        >
            {unit.moves.map((move) =>
                move === 'inspected' && !access.canInspect ? null : (
                    <StatusAction
                        key={move}
                        move={move}
                        target={target}
                        room={room}
                        bed={bed}
                        access={access}
                    />
                ),
            )}
        </div>
    );
}

function StatusAction({
    room,
    bed,
    move,
    target,
    access: { property },
}: Props & { move: Move; target: string }) {
    const [open, setOpen] = useState(false);
    const form = useJsonForm({ status: move });
    const label = labels[move];
    const updateAllBeds = !bed && room.beds.length > 0;
    function submit() {
        const args = { property, room: room.room_id };
        form.send(
            bed ? bedStatus({ ...args, bed: bed.bed_id }) : roomStatus(args),
            () => {
                setOpen(false);
                toast.success('Marked ' + target + ' as ' + move + '.');
            },
        );
    }
    const trigger = (
        <Button
            type="button"
            className="min-h-10 flex-1 rounded-lg px-3"
            variant={
                move === 'dirty' || (!bed && room.cleaning_in_progress)
                    ? 'outline'
                    : 'default'
            }
            aria-label={label + ': ' + target}
            disabled={form.processing}
            onClick={updateAllBeds ? undefined : submit}
        >
            {form.processing && <Spinner />}
            {label}
        </Button>
    );
    const error = (
        <InputError
            className="basis-full"
            role="alert"
            message={form.errors.status ?? form.refusal ?? undefined}
        />
    );
    if (!updateAllBeds)
        return (
            <>
                {trigger}
                {error}
            </>
        );
    return (
        <AlertDialog
            open={open}
            onOpenChange={(next) => {
                if (!form.processing) setOpen(next);
            }}
        >
            <AlertDialogTrigger asChild>{trigger}</AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle className="wrap-anywhere">
                        {label}: {target}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        This changes every active bed, including any blocked
                        beds. To update one bed instead, cancel and open Beds.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                {error}
                <AlertDialogFooter>
                    <AlertDialogCancel
                        className="min-h-11"
                        disabled={form.processing}
                    >
                        Cancel
                    </AlertDialogCancel>
                    <Button
                        type="button"
                        className="min-h-11"
                        disabled={form.processing}
                        onClick={submit}
                    >
                        {form.processing && <Spinner />} {label}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
