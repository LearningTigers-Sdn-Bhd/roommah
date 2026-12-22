import { Link } from '@inertiajs/react';
import { Mail, Phone } from 'lucide-react';
import type { ReactNode } from 'react';
import { CountryFlag } from '@/components/app/country-flag';
import { DateText } from '@/components/app/date-text';
import { PropertyMoney } from '@/components/app/property-money';
import { Badge } from '@/components/ui/badge';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { GuestBadges } from '@/features/guests/guest-badges';
import { GuestHeaderActions } from '@/features/guests/guest-header-actions';
import { show } from '@/routes/guests';

export const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-baseline justify-between gap-3 py-2">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right font-medium wrap-anywhere">{children}</dd>
        </div>
    );
}

function Figure({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex flex-col-reverse bg-card px-3 py-3 text-center">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-lg font-semibold wrap-anywhere tabular-nums">
                {children}
            </dd>
        </div>
    );
}

/** Who the guest is, kept in view beside every tab. */
export function GuestRail({
    property,
    guest,
    summary,
}: {
    property: string;
    guest: App.Data.Guests.GuestData;
    summary: App.Data.Guests.GuestStaySummaryData | null;
}) {
    const archived = !!guest.anonymizedAt;
    const contact = (
        value: string | null,
        scheme: string,
        icon: ReactNode,
        missing: string,
    ) =>
        value ? (
            <a
                href={scheme + value}
                className="flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-muted"
            >
                <span className="grid size-8 shrink-0 place-items-center rounded-full bg-primary/10 text-primary">
                    {icon}
                </span>
                <span className="min-w-0 wrap-anywhere">{value}</span>
            </a>
        ) : (
            <Link
                href={show({ property, guest: guest.id })}
                className="flex items-center gap-3 rounded-lg px-2 py-1.5 text-muted-foreground hover:bg-muted"
            >
                <span className="grid size-8 shrink-0 place-items-center rounded-full border border-dashed">
                    {icon}
                </span>
                {missing}
            </Link>
        );
    const portrait = (
        <Avatar className="size-20 text-2xl font-semibold ring-4 ring-card">
            {guest.photoUrl ? (
                <img
                    src={guest.photoUrl}
                    alt=""
                    className="size-full object-cover"
                />
            ) : (
                <AvatarFallback>{initials(guest.fullName)}</AvatarFallback>
            )}
        </Avatar>
    );

    return (
        <aside className="self-start overflow-hidden rounded-2xl border bg-card text-sm shadow-xs lg:sticky lg:top-4">
            <div aria-hidden className="h-20 bg-primary/10" />
            <div className="-mt-10 grid justify-items-center gap-2 px-4 pb-4 text-center">
                {guest.photoUrl ? (
                    <a
                        href={guest.photoUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label="Open ID photo"
                        className="rounded-full focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        {portrait}
                    </a>
                ) : (
                    portrait
                )}
                <h1 className="text-xl font-semibold tracking-tight wrap-anywhere">
                    {guest.fullName}
                </h1>
                <div className="flex flex-wrap justify-center gap-1.5 empty:hidden">
                    <GuestBadges
                        isVip={guest.isVip}
                        isBlacklisted={!!guest.blacklistedAt}
                        isAnonymized={archived}
                        isReturning={(summary?.stays ?? 0) >= 2}
                        inHouse={summary?.inHouse}
                    />
                </div>
                {guest.nationalityName && (
                    <p className="flex items-center gap-1.5 text-muted-foreground">
                        <CountryFlag code={guest.nationalityCode} />
                        {guest.nationalityName}
                    </p>
                )}
            </div>
            {!archived && (
                <div className="grid gap-1 border-t p-2">
                    {contact(
                        guest.phone,
                        'tel:',
                        <Phone aria-hidden className="size-4" />,
                        'Add phone',
                    )}
                    {contact(
                        guest.email,
                        'mailto:',
                        <Mail aria-hidden className="size-4" />,
                        'Add email',
                    )}
                </div>
            )}
            {!archived && guest.tags.length > 0 && (
                <ul
                    aria-label="Tags"
                    className="flex flex-wrap justify-center gap-1 border-t p-3"
                >
                    {guest.tags.map((tag) => (
                        <li key={tag.id}>
                            <Badge variant="outline">{tag.name}</Badge>
                        </li>
                    ))}
                </ul>
            )}
            {summary && (
                <>
                    <dl className="grid grid-cols-2 gap-px border-y bg-border">
                        <Figure label="Stays">{summary.stays}</Figure>
                        <Figure label="Nights">{summary.nights}</Figure>
                        <Figure label="Day uses">{summary.dayUses}</Figure>
                        <Figure label="Spend before tax">
                            <PropertyMoney amount={summary.spend} />
                        </Figure>
                    </dl>
                    <dl className="divide-y px-4 py-1">
                        <Fact label="Stays in 12 months">
                            {summary.staysLastYear}
                        </Fact>
                        <Fact label="Last visit">
                            {summary.inHouse ? (
                                'In house now'
                            ) : summary.lastVisit ? (
                                <DateText value={summary.lastVisit} />
                            ) : (
                                '—'
                            )}
                        </Fact>
                        <Fact label={summary.sourceKind ?? 'Source'}>
                            {summary.source ?? '—'}
                        </Fact>
                        <Fact label="Added">
                            <DateText value={guest.createdAt} />
                        </Fact>
                    </dl>
                </>
            )}
            {!summary && (
                <p className="border-t px-4 py-3 text-muted-foreground">
                    Added <DateText value={guest.createdAt} />
                </p>
            )}
            {!archived && (
                <div className="grid gap-2 border-t p-3 empty:hidden [&>button:last-of-type]:order-first">
                    <GuestHeaderActions property={property} guest={guest} />
                </div>
            )}
        </aside>
    );
}
