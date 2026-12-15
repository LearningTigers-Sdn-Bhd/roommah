import { HttpResponseError } from '@inertiajs/core';
import { http, Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/app/input-error';
import {
    Dialog,
    DialogTrigger,
    DialogTitle,
    DialogContent,
    DialogDescription,
} from '@/components/ui/dialog';
import { search } from '@/routes/admin';
type Hit = {
    kind: string;
    label: string;
    propertyCode: string;
    propertyName: string;
    url: string;
};
export function AdminSearch() {
    const [open, setOpen] = useState(false);
    const [hits, setHits] = useState<Hit[]>();
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);
    async function lookup(q: string) {
        if (busy) return;
        setBusy(true);
        setHits(undefined);
        setError(undefined);
        try {
            const response = await http.getClient().request({
                ...search({ query: { q } }),
                headers: { Accept: 'application/json' },
            });
            setHits(JSON.parse(response.data).hits);
        } catch (e) {
            const response = e instanceof HttpResponseError ? e.response : null;
            setError(
                response?.headers['content-type']?.includes('application/json')
                    ? JSON.parse(response.data).message
                    : 'Search unavailable. Check your connection and try again.',
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" className="ml-auto">
                    <Search />
                    Search
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Platform search</DialogTitle>
                <DialogDescription>
                    Enter a property name, code or exact reservation reference.
                </DialogDescription>
                <form
                    className="flex gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const query = new FormData(e.currentTarget).get('q');
                        if (typeof query === 'string')
                            void lookup(query.trim());
                    }}
                >
                    <Input
                        required
                        minLength={2}
                        maxLength={100}
                        name="q"
                        aria-label="Search platform"
                        disabled={busy}
                        onChange={() => setHits(undefined)}
                    />
                    <Button disabled={busy}>
                        {busy ? 'Searching…' : 'Find'}
                    </Button>
                </form>
                <InputError message={error} />
                <div
                    aria-live="polite"
                    className="grid max-h-[50vh] divide-y overflow-y-auto text-sm"
                >
                    {hits?.length === 0 &&
                        'No matches. Try a different property or reference.'}
                    {hits?.map((hit) => (
                        <Link
                            className="rounded-md p-3 wrap-anywhere hover:bg-muted"
                            key={hit.kind + hit.propertyCode + hit.label}
                            href={hit.url}
                            onClick={() => setOpen(false)}
                        >
                            {hit.label} · {hit.propertyCode}
                            {hit.kind === 'reservation' &&
                                ' · Support access at ' + hit.propertyName}
                        </Link>
                    ))}
                </div>
            </DialogContent>
        </Dialog>
    );
}
