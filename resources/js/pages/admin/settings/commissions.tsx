import { Head } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { payoutToday } from '@/lib/format-date';
import { store } from '@/routes/admin/settings/commissions/rates';

type RateRow = {
    id: number;
    service: string;
    serviceLabel: string;
    rate: string;
    effectiveFrom: string;
    status: { value: string; label: string; tone: string };
};

type Props = {
    commissionRates: RateRow[];
    commissionServices: { value: string; label: string }[];
};

export default function AdminCommissionRates({
    commissionRates,
    commissionServices,
}: Props) {
    const form = useRefusableForm({
        service: commissionServices[0]?.value ?? 'booking_engine',
        rate: '',
        effective_from: payoutToday(),
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.send(store(), () => form.reset('rate'));
    }

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Commission rates" />
            <PageHeader
                title="Commission rates"
                description="Schedule platform commission percentages by service and effective date."
            />

            <form
                onSubmit={submit}
                className="grid gap-3 rounded-xl border p-5 sm:grid-cols-[1fr_10rem_12rem_auto] sm:items-end"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="rate-service">Service</Label>
                    <select
                        id="rate-service"
                        className="rounded-md border bg-background px-3 py-2 text-sm"
                        value={form.data.service}
                        onChange={(e) =>
                            form.setData('service', e.target.value)
                        }
                        disabled={form.processing}
                    >
                        {commissionServices.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.service} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="rate-value">Rate (%)</Label>
                    <Input
                        id="rate-value"
                        placeholder="3.50"
                        value={form.data.rate}
                        onChange={(e) => form.setData('rate', e.target.value)}
                        disabled={form.processing}
                        required
                    />
                    <InputError message={form.errors.rate} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="rate-effective">Effective from</Label>
                    <Input
                        id="rate-effective"
                        type="date"
                        value={form.data.effective_from}
                        onChange={(e) =>
                            form.setData('effective_from', e.target.value)
                        }
                        disabled={form.processing}
                        required
                    />
                    <InputError message={form.errors.effective_from} />
                </div>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Saving…' : 'Save rate'}
                </Button>
                <InputError
                    role="alert"
                    className="sm:col-span-4"
                    message={form.refusal}
                />
            </form>

            {!commissionRates.length ? (
                <EmptyState title="No commission rates configured yet" />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Service</th>
                                <th className="px-4 py-3">Rate</th>
                                <th className="px-4 py-3">Effective from</th>
                                <th className="px-4 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {commissionRates.map((r) => (
                                <tr key={r.id}>
                                    <td className="px-4 py-3 font-medium">
                                        {r.serviceLabel}
                                    </td>
                                    <td className="px-4 py-3 tabular-nums">
                                        {r.rate}%
                                    </td>
                                    <td className="px-4 py-3">
                                        <DateText value={r.effectiveFrom} />
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusBadge
                                            tone={
                                                r.status.tone === 'success'
                                                    ? 'success'
                                                    : r.status.tone === 'info'
                                                      ? 'warning'
                                                      : 'neutral'
                                            }
                                        >
                                            {r.status.label}
                                        </StatusBadge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
