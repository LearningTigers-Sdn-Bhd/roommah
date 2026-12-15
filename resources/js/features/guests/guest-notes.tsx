import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';

type Props = {
    notes: App.Data.Guests.GuestNoteData[];
    propertyTimeZone: string;
};

export function GuestNotes({ notes, propertyTimeZone }: Props) {
    if (!notes.length) return <EmptyState title="No notes yet" />;
    return (
        <ol
            aria-label="Guest notes"
            className="divide-y rounded-xl border bg-card text-sm shadow-xs"
        >
            {notes.map((note) => (
                <li key={note.id} className="space-y-2 p-5">
                    <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <span className="font-medium">
                            {note.authorName ?? 'Unknown author'}
                        </span>
                        <span className="text-xs text-muted-foreground">
                            <DateText
                                value={note.createdAt}
                                timeZone={propertyTimeZone}
                            />
                        </span>
                    </div>
                    <p className="whitespace-pre-wrap">{note.body}</p>
                </li>
            ))}
        </ol>
    );
}
