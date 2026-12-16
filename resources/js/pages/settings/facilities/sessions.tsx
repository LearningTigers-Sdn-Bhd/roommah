import { Editor } from '@/components/app/editor';
import { choices, type Choice, Pick } from '@/components/app/pick';
import { Link, usePage } from '@inertiajs/react';
import {
    Directory,
    directory,
    type Facility,
    type Kind,
} from '@/features/facilities/directory';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
type Session = App.Data.Facilities.FacilitySessionData;
type Options = { facility: Facility; kind: Kind; sessionLengths: Choice[] };
function Edit({
    facility,
    kind,
    sessionLengths,
    row,
}: Options & { row?: Session }) {
    const api = directory(kind).sessions;
    const code = usePage().props.currentProperty!.code;
    const f = useRefusableForm({
        starts_at: row?.startsAt ?? '',
        ends_at: row?.endsAt ?? '',
        length: 'whole',
    });
    const remove = useRefusableForm({});
    return (
        <Editor
            title={row ? row.startsAt + ' – ' + row.endsAt : 'Add sessions'}
            pending={f.processing || remove.processing}
            errors={f.errors}
            refusal={f.refusal ?? remove.refusal}
            save={() =>
                f.send(
                    row
                        ? api.update([code, facility.id, row.id])
                        : api.store([code, facility.id]),
                    () => {
                        if (!row) f.reset();
                    },
                )
            }
        >
            <label>
                Start
                <Input
                    type="time"
                    required
                    value={f.data.starts_at}
                    onChange={(e) => f.setData('starts_at', e.target.value)}
                />
            </label>
            <label>
                End
                <Input
                    type="time"
                    required
                    value={f.data.ends_at}
                    onChange={(e) => f.setData('ends_at', e.target.value)}
                />
            </label>
            {row ? (
                <Button
                    variant="destructive"
                    type="button"
                    onClick={() => {
                        if (window.confirm('Delete session?'))
                            remove.send(
                                api.destroy([code, facility.id, row.id]),
                            );
                    }}
                >
                    Delete
                </Button>
            ) : (
                <Pick
                    label="Session length"
                    options={choices(sessionLengths)}
                    value={f.data.length}
                    onChange={(v) => f.setData('length', v)}
                />
            )}
        </Editor>
    );
}
export default function Sessions({
    sessions,
    ...props
}: Options & { sessions: Session[] }) {
    const code = usePage().props.currentProperty!.code;
    return (
        <Directory title={props.facility.name + ' sessions'}>
            <Link
                className="underline"
                href={directory(props.kind).show([code, props.facility.id])}
            >
                Back to configuration
            </Link>
            <Edit {...props} />
            {!sessions.length && 'No sessions yet.'}
            {sessions.map((row) => (
                <Edit key={row.id} row={row} {...props} />
            ))}
        </Directory>
    );
}
