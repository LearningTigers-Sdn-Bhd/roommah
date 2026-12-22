import { Link } from '@inertiajs/react';
import { Merge } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { ConfirmDialog } from '@/features/guests/confirm-dialog';
import { show } from '@/routes/guests';
import merge from '@/routes/guests/merge';

type Match = App.Data.Guests.GuestMatchData;

export function GuestDuplicates({
    property,
    guest,
    duplicates,
    canMerge,
}: {
    property: string;
    guest: App.Data.Guests.GuestData;
    duplicates: Match[];
    canMerge: boolean;
}) {
    const [merging, setMerging] = useState<Match | null>(null);
    const [all, setAll] = useState(false);
    if (!duplicates.length) return null;

    return (
        <Card className="border-amber-300 py-5 dark:border-amber-800">
            <CardContent className="space-y-2 px-5 text-sm">
                <h2 className="font-semibold">
                    Possible duplicates ({duplicates.length})
                </h2>
                <ul className="divide-y">
                    {(all ? duplicates : duplicates.slice(0, 2)).map(
                        (match) => (
                            <li
                                key={match.id}
                                className="flex flex-wrap items-center justify-between gap-3 py-2"
                            >
                                <div>
                                    <Link
                                        href={show({
                                            property,
                                            guest: match.id,
                                        })}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        {match.fullName}
                                    </Link>
                                    <p className="text-muted-foreground">
                                        {[match.phone, match.email]
                                            .filter(Boolean)
                                            .join(' · ') ||
                                            'No contact details'}
                                        {' — '}
                                        {match.reasons.join(', ')}
                                    </p>
                                </div>
                                {canMerge && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setMerging(match)}
                                    >
                                        <Merge /> Merge into this guest
                                    </Button>
                                )}
                            </li>
                        ),
                    )}
                </ul>
                {duplicates.length > 2 && (
                    <Button
                        variant="link"
                        size="sm"
                        className="h-auto p-0"
                        aria-expanded={all}
                        onClick={() => setAll(!all)}
                    >
                        {all ? 'Show fewer' : `Show all ${duplicates.length}`}
                    </Button>
                )}
                {merging && (
                    <ConfirmDialog
                        open
                        destructive
                        onClose={() => setMerging(null)}
                        title={
                            'Merge ' +
                            merging.fullName +
                            ' into ' +
                            guest.fullName +
                            '?'
                        }
                        description={
                            'Bookings, notes, tags and ID documents move to ' +
                            guest.fullName +
                            '. Empty details are filled in. ' +
                            merging.fullName +
                            ' is hidden. This cannot be undone.'
                        }
                        route={merge.store({ property, guest: guest.id })}
                        data={{ duplicate_id: merging.id }}
                        confirm="Merge guests"
                    />
                )}
            </CardContent>
        </Card>
    );
}
