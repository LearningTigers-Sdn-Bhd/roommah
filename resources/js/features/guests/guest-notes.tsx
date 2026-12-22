import { MessagesSquare, PenLine, StickyNote } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { initials } from '@/features/guests/guest-rail';
import { SectionCard } from '@/features/guests/section-card';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import notesRoutes from '@/routes/guests/notes';

type Note = App.Data.Guests.GuestNoteData;

function NoteItem({ note, when }: { note: Note; when: string }) {
    const [open, setOpen] = useState(false);
    const long = note.body.length > 240 || note.body.split('\n').length > 3;
    const author = note.authorName ?? 'Former staff member';

    return (
        <li className="overflow-hidden rounded-xl border">
            <div className="flex flex-wrap items-center gap-2 border-b bg-muted/50 px-3 py-2">
                <Avatar className="size-7 text-[0.65rem] font-semibold">
                    <AvatarFallback className="bg-primary/10 text-primary">
                        {initials(author)}
                    </AvatarFallback>
                </Avatar>
                <span className="min-w-0 flex-1 font-semibold">{author}</span>
                <time
                    dateTime={note.createdAt}
                    suppressHydrationWarning
                    className="text-xs text-muted-foreground"
                >
                    {when}
                </time>
            </div>
            <div className="space-y-1 p-3">
                <p
                    className={
                        'leading-relaxed wrap-anywhere whitespace-pre-wrap' +
                        (long && !open ? ' line-clamp-3' : '')
                    }
                >
                    {note.body}
                </p>
                {long && (
                    <Button
                        variant="link"
                        size="sm"
                        className="h-auto p-0"
                        aria-expanded={open}
                        onClick={() => setOpen(!open)}
                    >
                        {open ? 'Show less' : 'Show more'}
                    </Button>
                )}
            </div>
        </li>
    );
}

export function GuestNotes({
    property,
    guest,
    notes,
    propertyTimeZone,
    canAdd,
}: {
    property: string;
    guest: number;
    notes: Note[];
    propertyTimeZone: string;
    canAdd: boolean;
}) {
    const form = useRefusableForm({ body: '' });
    const format = new Intl.DateTimeFormat('en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: propertyTimeZone,
    });

    return (
        <div
            className={
                'grid min-w-0 items-start gap-4 text-sm' +
                (canAdd ? ' xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]' : '')
            }
        >
            {canAdd && (
                <SectionCard
                    title="Add a note"
                    description="Only staff see notes."
                    icon={PenLine}
                    divided
                >
                    <form
                        className="grid gap-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.send(
                                notesRoutes.store({ property, guest }),
                                () => form.reset(),
                            );
                        }}
                    >
                        <Textarea
                            aria-label="New note"
                            required
                            maxLength={2000}
                            placeholder="For example, a room preference or an allergy"
                            className="min-h-32"
                            value={form.data.body}
                            aria-invalid={!!form.errors.body}
                            onChange={(event) =>
                                form.setData('body', event.target.value)
                            }
                        />
                        <InputError
                            message={form.errors.body ?? form.refusal}
                        />
                        <p className="flex justify-between gap-3 text-xs text-muted-foreground">
                            <span>A note cannot be edited or deleted.</span>
                            <span className="tabular-nums">
                                {form.data.body.length}/2000
                            </span>
                        </p>
                        <Button
                            className="justify-self-end"
                            disabled={form.processing || !form.data.body.trim()}
                        >
                            Add note
                        </Button>
                    </form>
                </SectionCard>
            )}
            <SectionCard
                title={`Notes (${notes.length})`}
                description="Newest first."
                icon={MessagesSquare}
                divided
            >
                {notes.length === 0 ? (
                    <EmptyState
                        icon={StickyNote}
                        title="No notes yet"
                        description="Room preferences, allergies and past requests show here."
                    />
                ) : (
                    <ol className="grid gap-3">
                        {notes.map((note) => (
                            <NoteItem
                                key={note.id}
                                note={note}
                                when={format.format(new Date(note.createdAt))}
                            />
                        ))}
                    </ol>
                )}
            </SectionCard>
        </div>
    );
}
