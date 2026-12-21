import { Hint } from '@/components/app/hint';
import { toast } from 'sonner';
import { Check, Pencil, Play } from 'lucide-react';
import { useState } from 'react';
import type { EnumOption } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { CleaningTimesDialog } from '@/features/housekeeping/cleaning-times-dialog';
import { useJsonForm } from '@/hooks/use-json-form';
import { finish, start } from '@/routes/housekeeping/rooms/cleanings';

export type Cleaning = {
    id: number;
    housekeeperId: number;
    housekeeper: string;
    inTime: string;
    outTime: string | null;
    outDate?: string | null;
    date: string;
};

export type CleaningRoom = {
    property: string;
    roomId: number;
    roomNumber: string;
    /** The date a missing cleaning is added to. */
    date: string;
    cleaning: Cleaning | null;
    assigneeId: number | null;
    staff: EnumOption[];
    /** Start and Done record the time now, so only today's page offers them. */
    canUpdate: boolean;
    canEdit: boolean;
    outOfService?: boolean;
    compact?: boolean;
    summary?: React.ReactNode;
};

/** Who cleaned the room and when (IN and OUT). The server decides what is allowed. */
export function CleaningCell(props: CleaningRoom) {
    const { property, roomId, roomNumber, cleaning, staff } = props;
    const [editing, setEditing] = useState(false);
    const form = useJsonForm({});
    const args = { property, room: roomId };
    const isOpen = cleaning !== null && cleaning.outTime === null;
    const canStart = props.canUpdate && !isOpen && !props.outOfService;
    // Front office record for someone else, so ask when the room has nobody.
    const askWho = props.canEdit && props.assigneeId === null;
    function started() {
        toast.success('Cleaning started for room ' + roomNumber + '.');
    }
    function finished() {
        toast.success('Cleaning finished for room ' + roomNumber + '.');
    }

    const startButton = (
        <Button
            type="button"
            size="sm"
            variant="outline"
            disabled={form.processing}
            aria-label={'Start cleaning room ' + roomNumber}
            onClick={
                askWho ? undefined : () => form.send(start(args), started, {})
            }
        >
            <Play aria-hidden /> {cleaning ? 'Restart' : 'Start'}
        </Button>
    );

    if (!cleaning && !canStart && !props.canEdit && !props.summary) return null;

    return (
        <div className="flex min-h-9 flex-wrap items-center justify-between gap-1.5">
            {props.summary ?? (
                <p className="text-xs tabular-nums">
                    {cleaning ? (
                        <>
                            <span className="block font-medium">
                                {cleaning.housekeeper}
                            </span>
                            {isOpen
                                ? 'In ' + cleaning.inTime + ' · cleaning'
                                : 'In ' +
                                  cleaning.inTime +
                                  ' · Out ' +
                                  cleaning.outTime}
                        </>
                    ) : (
                        <span className="text-muted-foreground">No record</span>
                    )}
                </p>
            )}
            <div className="ml-auto flex items-center gap-1">
                {isOpen && props.canUpdate && (
                    <Button
                        type="button"
                        size="sm"
                        disabled={form.processing}
                        aria-label={'Finish cleaning room ' + roomNumber}
                        onClick={() => form.send(finish(args), finished, {})}
                    >
                        <Check aria-hidden /> Done
                    </Button>
                )}
                {canStart &&
                    (askWho ? (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                {startButton}
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                className="max-h-72 min-w-48"
                            >
                                <DropdownMenuLabel>
                                    Who is cleaning {roomNumber}?
                                </DropdownMenuLabel>
                                {!staff.length && (
                                    <DropdownMenuItem disabled>
                                        No active staff. Ask a manager to add a
                                        housekeeper.
                                    </DropdownMenuItem>
                                )}
                                {staff.map((person) => (
                                    <DropdownMenuItem
                                        key={person.value}
                                        onSelect={() =>
                                            form.send(start(args), started, {
                                                housekeeper_id: Number(
                                                    person.value,
                                                ),
                                            })
                                        }
                                    >
                                        {person.label}
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    ) : (
                        startButton
                    ))}
                {props.canEdit && !props.compact && (
                    <Hint label="Edit cleaning times">
                        <Button
                            type="button"
                            size="icon"
                            className="size-8"
                            variant="ghost"
                            aria-label={
                                'Edit cleaning times for room ' + roomNumber
                            }
                            onClick={() => setEditing(true)}
                        >
                            <Pencil aria-hidden />
                        </Button>
                    </Hint>
                )}
            </div>
            <InputError
                role="alert"
                className="basis-full"
                message={
                    form.refusal ??
                    Object.values(form.errors).find(
                        (error): error is string => typeof error === 'string',
                    )
                }
            />
            {editing && (
                <CleaningTimesDialog
                    {...props}
                    onClose={() => setEditing(false)}
                />
            )}
        </div>
    );
}
