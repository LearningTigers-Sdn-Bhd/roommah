import { http, Link } from '@inertiajs/react';
import { IdCard } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { documentSearch, show } from '@/routes/guests';

/** The ID number goes in a POST body, so it never lands in a URL or access log. */
export function IdSearchDialog({ property }: { property: string }) {
    const [open, setOpen] = useState(false);
    const [number, setNumber] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [results, setResults] = useState<
        App.Data.Guests.GuestRowData[] | null
    >(null);

    function search() {
        setBusy(true);
        setError('');
        http.getClient()
            .request({
                ...documentSearch(property),
                data: { number },
                headers: { Accept: 'application/json' },
            })
            .then((response) => setResults(JSON.parse(response.data).data))
            .catch(() =>
                setError('Enter at least 4 characters, then try again.'),
            )
            .finally(() => setBusy(false));
    }

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                <IdCard /> Find by ID number
            </Button>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    setOpen(next);
                    setNumber('');
                    setResults(null);
                    setError('');
                }}
            >
                <DialogContent className="max-h-[90dvh] overflow-y-auto">
                    <DialogHeader icon={<IdCard />}>
                        <DialogTitle>Find by ID number</DialogTitle>
                        <DialogDescription>
                            Type the full IC or passport number.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        className="flex gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            search();
                        }}
                    >
                        <Input
                            autoFocus
                            aria-label="IC or passport number"
                            autoComplete="off"
                            maxLength={40}
                            placeholder="900101-14-1234"
                            value={number}
                            onChange={(e) => setNumber(e.target.value)}
                        />
                        <Button disabled={busy || !number.trim()}>
                            {busy ? 'Searching…' : 'Search'}
                        </Button>
                    </form>
                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}
                    {results && (
                        <ul aria-live="polite" className="divide-y text-sm">
                            {results.length === 0 && (
                                <li className="py-2 text-muted-foreground">
                                    No guest has that ID number.
                                </li>
                            )}
                            {results.map((guest) => (
                                <li key={guest.id} className="py-2">
                                    <Link
                                        href={show({
                                            property,
                                            guest: guest.id,
                                        })}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        {guest.fullName}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
