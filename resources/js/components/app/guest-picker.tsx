import { HttpNetworkError, HttpResponseError } from '@inertiajs/core';
import { http } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import GuestMatchController from '@/actions/App/Http/Controllers/Guests/GuestMatchController';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type PickedGuest = {
    id: number;
    fullName: string;
    email: string | null;
    phone: string | null;
    nationalityCode: string | null;
    isVip: boolean;
    isBlacklisted: boolean;
};

type MatchResponse = {
    matches: {
        id: number;
        fullName: string;
        email: string | null;
        phone: string | null;
        isVip: boolean;
        isBlacklisted: boolean;
        profile?: { nationalityCode?: string | null };
    }[];
};

export function GuestPicker({
    property,
    selected,
    onSelect,
    onClear,
}: {
    property: string;
    selected: PickedGuest | null;
    onSelect: (guest: PickedGuest) => void;
    onClear: () => void;
}) {
    const [query, setQuery] = useState('');
    const [loading, setLoading] = useState(false);
    const [results, setResults] = useState<PickedGuest[]>([]);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const trimmed = query.trim();
        if (trimmed.length < 2) {
            setResults([]);
            setError(null);
            return;
        }

        const timer = setTimeout(() => {
            setLoading(true);
            setError(null);
            const payload = trimmed.includes('@')
                ? { email: trimmed }
                : /^\+?\d[\d\s-]{4,}$/.test(trimmed)
                  ? { phone: trimmed }
                  : { name: trimmed };

            void http
                .getClient()
                .request({
                    ...GuestMatchController(property),
                    data: payload,
                    headers: { Accept: 'application/json' },
                })
                .then((res) => {
                    const parsed = JSON.parse(res.data) as MatchResponse;
                    setResults(
                        (parsed.matches ?? []).map((m) => ({
                            id: m.id,
                            fullName: m.fullName,
                            email: m.email,
                            phone: m.phone,
                            nationalityCode: m.profile?.nationalityCode ?? null,
                            isVip: m.isVip,
                            isBlacklisted: m.isBlacklisted,
                        })),
                    );
                })
                .catch((err: unknown) => {
                    if (
                        err instanceof HttpResponseError ||
                        err instanceof HttpNetworkError
                    ) {
                        setError('Could not search guests right now.');
                    }
                })
                .finally(() => setLoading(false));
        }, 300);

        return () => clearTimeout(timer);
    }, [property, query]);

    if (selected) {
        return (
            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-muted/40 p-3 text-sm">
                <div className="space-y-0.5">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{selected.fullName}</span>
                        {selected.isVip && (
                            <StatusBadge tone="success">VIP</StatusBadge>
                        )}
                        {selected.isBlacklisted && (
                            <StatusBadge tone="danger">Blacklisted</StatusBadge>
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {[
                            selected.email,
                            selected.phone,
                            selected.nationalityCode,
                        ]
                            .filter(Boolean)
                            .join(' · ') || `Guest #${selected.id}`}
                    </p>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() => {
                        setQuery('');
                        setResults([]);
                        onClear();
                    }}
                >
                    <X />
                    Change guest
                </Button>
            </div>
        );
    }

    return (
        <div className="space-y-2">
            <div className="relative">
                <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground" />
                <Input
                    aria-label="Search existing guests"
                    className="pl-9"
                    placeholder="Search existing guest by name, email, or phone…"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
            </div>
            {loading && (
                <p className="text-xs text-muted-foreground">
                    Searching guests…
                </p>
            )}
            {error && <p className="text-xs text-destructive">{error}</p>}
            {results.length > 0 && (
                <ul
                    aria-label="Matching guests"
                    className="max-h-48 divide-y overflow-y-auto rounded-lg border bg-card text-sm"
                >
                    {results.map((guest) => (
                        <li key={guest.id}>
                            <button
                                type="button"
                                className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left hover:bg-muted/60 focus-visible:bg-muted focus-visible:outline-none"
                                onClick={() => {
                                    onSelect(guest);
                                    setResults([]);
                                    setQuery('');
                                }}
                            >
                                <div className="min-w-0">
                                    <p className="font-medium">
                                        {guest.fullName}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {[
                                            guest.email,
                                            guest.phone,
                                            guest.nationalityCode,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </div>
                                <span className="text-xs text-primary">
                                    Select
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
