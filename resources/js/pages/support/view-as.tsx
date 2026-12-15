import { Head, Link, useForm } from '@inertiajs/react';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit as securityEdit } from '@/routes/security';
import { start } from '@/routes/support/access';

type Props = {
    property: App.Data.Property.PropertySummaryData;
    allowed: boolean;
    staff: { id: number; name: string }[];
    reasons: string[];
};

const reasonLabel = (value: string) =>
    value.replaceAll('_', ' ').replace(/^\w/, (c) => c.toUpperCase());

export default function SupportViewAs({
    property,
    allowed,
    staff,
    reasons,
}: Props) {
    const form = useForm({
        staff_id: staff[0] ? String(staff[0].id) : '',
        reason: reasons[0] ?? '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.transform((d) => ({
            staff_id: Number(d.staff_id),
            reason: d.reason,
        }));
        form.submit(start(property.code));
    }

    return (
        <main className="mx-auto grid w-full max-w-2xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Support access · ${property.name}`} />
            <PageHeader
                title={`Support view · ${property.name}`}
                description={`${property.code} · Read-only audited support session.`}
                actions={
                    <StatusBadge tone={allowed ? 'success' : 'warning'}>
                        {allowed ? 'Eligible' : 'Restricted'}
                    </StatusBadge>
                }
            />

            {!allowed ? (
                <section className="grid gap-3 rounded-xl border border-amber-300 bg-amber-50 p-5 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                    <p className="font-medium">
                        Support access is not available right now.
                    </p>
                    <p>
                        Ensure two-factor authentication is enabled on your
                        account and that this property is eligible for support
                        access.
                    </p>
                    <div>
                        <Link href={securityEdit()} className="underline">
                            Open security settings
                        </Link>
                    </div>
                </section>
            ) : !staff.length ? (
                <section className="rounded-xl border p-5 text-sm text-muted-foreground">
                    No active staff members are available to view this property
                    as.
                </section>
            ) : (
                <form
                    onSubmit={submit}
                    className="grid gap-4 rounded-xl border p-5"
                >
                    <p className="text-sm text-muted-foreground">
                        Starting a support session logs your identity, selected
                        staff context and reason, notifies the property owner
                        where required, and restricts navigation to read-only
                        screens.
                    </p>
                    <div className="grid gap-1.5">
                        <Label htmlFor="support-staff">View as staff</Label>
                        <select
                            id="support-staff"
                            className="rounded-md border bg-background px-3 py-2 text-sm"
                            value={form.data.staff_id}
                            onChange={(e) =>
                                form.setData('staff_id', e.target.value)
                            }
                            disabled={form.processing}
                            required
                        >
                            {staff.map((member) => (
                                <option
                                    key={member.id}
                                    value={String(member.id)}
                                >
                                    {member.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.staff_id} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="support-reason">Reason</Label>
                        <select
                            id="support-reason"
                            className="rounded-md border bg-background px-3 py-2 text-sm"
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                            disabled={form.processing}
                            required
                        >
                            {reasons.map((r) => (
                                <option key={r} value={r}>
                                    {reasonLabel(r)}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.reason} />
                    </div>
                    <div className="pt-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Starting session…'
                                : 'Start support access'}
                        </Button>
                    </div>
                </form>
            )}
        </main>
    );
}
