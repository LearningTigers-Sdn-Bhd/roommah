import { SelectBox } from '@/components/app/select-box';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card } from '@/components/ui/card';
import { PageHeader } from '@/components/app/page-header';
import { update } from '@/routes/settings/meal-periods';
type Period = {
    id: number | null;
    name: string;
    mealType: string;
    startsAt: string;
    endsAt: string;
    active: boolean;
};
export default function Periods({
    mealPeriods,
    mealTypes,
    maxPeriods,
}: {
    mealPeriods: Period[];
    mealTypes: { value: string; label: string }[];
    maxPeriods: number;
}) {
    const { currentProperty } = usePage().props;
    const form = useForm({
        meal_periods: mealPeriods.map((p) => ({
            id: p.id,
            name: p.name,
            meal_type: p.mealType,
            starts_at: p.startsAt,
            ends_at: p.endsAt,
            active: p.active,
        })),
    });
    if (!currentProperty) return null;
    const rows = form.data.meal_periods;
    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Meal periods" />
            <PageHeader
                title="Meal periods"
                description="Inactive periods remain on existing bookings."
            />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(update(currentProperty.code), {
                        preserveState: 'errors',
                    });
                }}
            >
                <fieldset
                    className="grid min-w-0 gap-4"
                    disabled={form.processing}
                >
                    {!rows.length &&
                        'Add a meal period to start planning service.'}
                    {rows.map((row, i) => {
                        function change(patch: Partial<typeof row>) {
                            form.setData(
                                'meal_periods',
                                rows.map((r, j) =>
                                    i === j ? { ...r, ...patch } : r,
                                ),
                            );
                        }
                        return (
                            <Card
                                className="grid items-end gap-3 p-4 sm:grid-cols-2 xl:grid-cols-5"
                                key={row.id ?? 'new' + i}
                            >
                                <label>
                                    Name
                                    <Input
                                        required
                                        maxLength={100}
                                        value={row.name}
                                        onChange={(e) =>
                                            change({ name: e.target.value })
                                        }
                                    />
                                </label>
                                <label>
                                    Meal type
                                    <SelectBox
                                        className="block h-9 w-full rounded-md border bg-background px-2"
                                        value={row.meal_type}
                                        onChange={(e) =>
                                            change({
                                                meal_type: e.target.value,
                                            })
                                        }
                                    >
                                        {mealTypes.map((t) => (
                                            <option
                                                key={t.value}
                                                value={t.value}
                                            >
                                                {t.label}
                                            </option>
                                        ))}
                                    </SelectBox>
                                </label>
                                <label>
                                    Starts
                                    <Input
                                        type="time"
                                        required
                                        value={row.starts_at}
                                        onChange={(e) =>
                                            change({
                                                starts_at: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label>
                                    Ends
                                    <Input
                                        type="time"
                                        required
                                        value={row.ends_at}
                                        onChange={(e) =>
                                            change({ ends_at: e.target.value })
                                        }
                                    />
                                </label>
                                <label>
                                    <input
                                        type="checkbox"
                                        checked={row.active}
                                        onChange={(e) =>
                                            change({ active: e.target.checked })
                                        }
                                    />{' '}
                                    Active
                                </label>
                                {!row.id && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            form.setData(
                                                'meal_periods',
                                                rows.filter((_, j) => i !== j),
                                            )
                                        }
                                    >
                                        Discard new period
                                    </Button>
                                )}
                            </Card>
                        );
                    })}
                    <p role="alert" className="text-destructive">
                        {Object.values(form.errors).join(' ')}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={rows.length >= maxPeriods}
                            onClick={() =>
                                form.setData('meal_periods', [
                                    ...rows,
                                    {
                                        id: null,
                                        name: '',
                                        meal_type: 'other',
                                        starts_at: '',
                                        ends_at: '',
                                        active: true,
                                    },
                                ])
                            }
                        >
                            Add period
                        </Button>
                        <Button>Save periods</Button>
                    </div>
                </fieldset>
            </form>
        </div>
    );
}
