import { http } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import GuestMatchController from '@/actions/App/Http/Controllers/Guests/GuestMatchController';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { show } from '@/routes/guests';

export type MatchCriteria = {
    name?: string;
    email?: string;
    phone?: string;
    date_of_birth?: string;
    exclude_guest_id?: number;
};

/** Warns about guests that may be the same person. It never blocks saving. */
export function DuplicateWarning({
    property,
    criteria,
}: {
    property: string;
    criteria: MatchCriteria;
}) {
    const [matches, setMatches] = useState<App.Data.Guests.GuestMatchData[]>(
        [],
    );
    const key = JSON.stringify(criteria);

    useEffect(() => {
        const data = JSON.parse(key) as MatchCriteria;
        if (!data.name && !data.email && !data.phone) {
            setMatches([]);
            return;
        }
        let active = true;
        http.getClient()
            .request({
                ...GuestMatchController(property),
                data,
                headers: { Accept: 'application/json' },
            })
            .then((response) => {
                if (active) setMatches(JSON.parse(response.data).matches);
            })
            // A failed check must not stop the form; saving still works.
            .catch(() => active && setMatches([]));
        return () => {
            active = false;
        };
    }, [property, key]);

    if (!matches.length) return null;

    return (
        <Alert
            variant={
                matches.some((match) => match.isBlacklisted)
                    ? 'destructive'
                    : 'default'
            }
        >
            <TriangleAlert aria-hidden />
            <AlertTitle>This guest may already exist</AlertTitle>
            <AlertDescription>
                <ul>
                    {matches.map((match) => (
                        <li key={match.id}>
                            <a
                                href={show({ property, guest: match.id }).url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="font-medium underline underline-offset-4"
                            >
                                {match.fullName}
                            </a>{' '}
                            ({match.reasons.join(', ')})
                            {match.isBlacklisted && ' · Blacklisted'}
                        </li>
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}
