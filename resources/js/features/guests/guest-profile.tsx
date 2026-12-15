import { Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { Card, CardContent } from '@/components/ui/card';
import { show } from '@/routes/guests';

type Props = {
    guest: App.Data.Guests.GuestData;
    duplicates: App.Data.Guests.GuestMatchData[];
    property: string;
};

export function GuestProfile({ guest, duplicates, property }: Props) {
    if (guest.anonymizedAt) {
        return (
            <p className="text-sm text-muted-foreground">
                Personal details were removed on{' '}
                <DateText value={guest.anonymizedAt} />.
            </p>
        );
    }
    const address = [
        guest.addressLine1,
        guest.addressLine2,
        guest.city,
        guest.state,
        guest.postalCode,
        guest.countryName,
    ]
        .filter(Boolean)
        .join(', ');
    const details = [
        { label: 'Email', value: guest.email },
        { label: 'Phone', value: guest.phone },
        { label: 'Preferred language', value: guest.preferredLocaleLabel },
        { label: 'Nationality', value: guest.nationalityName },
        {
            label: 'Date of birth',
            value: guest.dateOfBirth && <DateText value={guest.dateOfBirth} />,
        },
        { label: 'Gender', value: guest.genderLabel },
        { label: 'Address', value: address },
        { label: 'Tags', value: guest.tags.map((tag) => tag.name).join(', ') },
        {
            label: 'Profile created',
            value: <DateText value={guest.createdAt} />,
        },
    ];
    return (
        <Card>
            <CardContent className="space-y-5 text-sm">
                {guest.blacklistedAt && (
                    <div className="space-y-1 border-l-2 border-destructive pl-3">
                        <h2 className="font-semibold">
                            Blacklisted on{' '}
                            <DateText value={guest.blacklistedAt} />
                        </h2>
                        <p className="whitespace-pre-wrap">
                            {guest.blacklistReason}
                        </p>
                    </div>
                )}
                <dl className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    {details.map(({ label, value }) => (
                        <div key={label} className="space-y-1">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="font-medium">{value || '—'}</dd>
                        </div>
                    ))}
                </dl>
                {duplicates.length > 0 && (
                    <section className="space-y-2 border-t pt-4">
                        <h2 className="font-semibold">Possible duplicates</h2>
                        <ul className="space-y-2">
                            {duplicates.map((match) => (
                                <li
                                    key={match.id}
                                    className="flex flex-wrap items-baseline gap-x-3"
                                >
                                    <Link
                                        href={show({
                                            property,
                                            guest: match.id,
                                        })}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        {match.fullName}
                                    </Link>
                                    <span className="text-muted-foreground">
                                        {match.reasons.join(', ')}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </CardContent>
        </Card>
    );
}
