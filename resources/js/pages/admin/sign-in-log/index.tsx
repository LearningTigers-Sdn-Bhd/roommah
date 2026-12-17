import { SelectBox } from '@/components/app/select-box';
import { Form, Head, Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/admin/sign-in-log';

type Row = {
    id: number;
    occurredAt: string;
    userName: string | null;
    userEmail: string | null;
    isAdmin: boolean;
    result: string;
    resultLabel: string;
    ipAddress: string;
    location: string | null;
    device: string | null;
};
type Option = { value: string; label: string };
type Props = {
    counts: Record<string, number>;
    results: Option[];
    filters: {
        search: string | null;
        result: string | null;
        from: string | null;
        to: string | null;
    };
    events: {
        data: Row[];
        next_page_url: string | null;
        prev_page_url: string | null;
        current_page: number;
        last_page: number;
        total: number;
    };
};

const tone = {
    succeeded: 'success',
    failed: 'warning',
    two_factor_failed: 'warning',
    locked_out: 'danger',
} as const;

export default function SignInLog({ counts, results, filters, events }: Props) {
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-5 p-4 sm:p-8">
            <Head title="Sign-in log" />
            <PageHeader
                title="Sign-in log"
                description="Every sign-in attempt on the platform, kept for 90 days. Times are Malaysia time."
            />
            <div className="grid grid-cols-2 gap-2 lg:grid-cols-4">
                {results.map((r) => (
                    <div
                        className="rounded-lg border p-3 text-sm"
                        key={r.value}
                    >
                        {r.label}
                        <p className="text-xl font-semibold">
                            {counts[r.value]}
                        </p>
                    </div>
                ))}
            </div>
            <Form
                action={index()}
                className="grid min-w-0 gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2 lg:grid-cols-4"
            >
                {({ errors, processing }) => (
                    <>
                        <label className="grid gap-1">
                            Name, exact email or IP address
                            <Input
                                type="search"
                                name="search"
                                defaultValue={filters.search ?? ''}
                                maxLength={255}
                            />
                            <InputError message={errors.search} />
                        </label>
                        <label className="grid gap-1">
                            Result
                            <SelectBox
                                className="min-w-0 rounded-md border bg-background p-2"
                                name="result"
                                defaultValue={filters.result ?? ''}
                            >
                                <option value="">All</option>
                                {results.map((o) => (
                                    <option value={o.value} key={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </SelectBox>
                            <InputError message={errors.result} />
                        </label>
                        {(['from', 'to'] as const).map((field) => (
                            <label
                                key={field}
                                className="grid gap-1 capitalize"
                            >
                                {field}
                                <Input
                                    type="date"
                                    min="2000-01-01"
                                    name={field}
                                    defaultValue={filters[field] ?? ''}
                                />
                                <InputError message={errors[field]} />
                            </label>
                        ))}
                        <div className="flex items-end gap-2">
                            <Button disabled={processing}>Filter</Button>
                            <Button variant="outline" asChild>
                                <Link href={index()}>Clear</Link>
                            </Button>
                        </div>
                    </>
                )}
            </Form>
            {!events.data.length ? (
                <EmptyState
                    title="No sign-ins found"
                    description="Try another date range or clear the filters."
                />
            ) : (
                <div className="divide-y rounded-xl border">
                    {events.data.map((event) => (
                        <div
                            className="flex flex-wrap items-center justify-between gap-2 p-4 text-sm"
                            key={event.id}
                        >
                            <div className="min-w-0 wrap-anywhere">
                                <strong>
                                    {event.userName ?? 'No account'}
                                    {event.isAdmin && ' · Platform admin'}
                                </strong>
                                <p className="text-muted-foreground">
                                    {event.userEmail ?? 'Unknown email'} ·{' '}
                                    {event.ipAddress}
                                    {event.location && ` · ${event.location}`}
                                    {event.device && ` · ${event.device}`}
                                </p>
                            </div>
                            <DateText
                                value={event.occurredAt}
                                timeZone="Asia/Kuala_Lumpur"
                            />
                            <StatusBadge
                                tone={
                                    tone[event.result as keyof typeof tone] ??
                                    'neutral'
                                }
                            >
                                {event.resultLabel}
                            </StatusBadge>
                        </div>
                    ))}
                </div>
            )}
            <nav
                aria-label="Sign-in history"
                className="flex flex-wrap justify-between gap-3 text-sm"
            >
                {events.prev_page_url && (
                    <Link className="underline" href={events.prev_page_url}>
                        Previous
                    </Link>
                )}
                <span>
                    Page {events.current_page} of {events.last_page} ·{' '}
                    {events.total} sign-ins
                </span>
                {events.next_page_url && (
                    <Link className="underline" href={events.next_page_url}>
                        Next
                    </Link>
                )}
            </nav>
        </div>
    );
}
