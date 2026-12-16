import { DateText } from '@/components/app/date-text';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card } from '@/components/ui/card';
import { PageHeader } from '@/components/app/page-header';
import { mealCounts } from '@/routes/reports';
type Row = {
    date: string;
    mealPeriodId: number;
    mealPeriodName: string;
    adults: number;
    children: number;
    guests: number;
};
export default function Counts({
    from,
    to,
    rows,
}: {
    from: string;
    to: string;
    rows: Row[];
}) {
    const { currentProperty } = usePage().props;
    const form = useForm({ from, to });
    if (!currentProperty) return null;
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Meal counts" />
            <PageHeader
                title="Meal counts"
                description="Plan service for up to 31 days at a time."
            />
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(mealCounts(currentProperty.code));
                }}
            >
                {(['from', 'to'] as const).map((field) => (
                    <label key={field} className="capitalize">
                        {field}
                        <Input
                            type="date"
                            required
                            value={form.data[field]}
                            onChange={(e) =>
                                form.setData(field, e.target.value)
                            }
                        />
                    </label>
                ))}
                <Button disabled={form.processing}>Show counts</Button>
            </form>
            <p role="alert">{Object.values(form.errors).join(' ')}</p>
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {!rows.length && 'No meals due for these dates.'}
                {rows.map((row) => (
                    <Card
                        key={row.date + '-' + row.mealPeriodId}
                        className="gap-2 p-5"
                    >
                        <p>
                            <DateText value={row.date} />
                        </p>
                        <h2 className="font-semibold">{row.mealPeriodName}</h2>
                        <p className="text-2xl tabular-nums">
                            {row.guests} guests
                        </p>
                        <p className="text-muted-foreground">
                            {row.adults} adults · {row.children} children
                        </p>
                    </Card>
                ))}
            </div>
        </div>
    );
}
