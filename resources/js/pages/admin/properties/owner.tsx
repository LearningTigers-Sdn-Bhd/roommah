import { PropertyShell } from '@/features/admin/property-shell';
import { staff } from '@/routes/admin/properties';
import { Link, useForm, usePage } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

import { invite } from '@/routes/admin/properties/owner';

type Props = {
    property: { code: string; name: string };
    hasOwner: boolean;
    invitation: {
        id: number;
        email: string;
        expires_at: string;
        created_at: string;
    } | null;
};

export default function PropertyOwner({
    property,
    hasOwner,
    invitation,
}: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const form = useForm({ owner_email: invitation?.email ?? '' });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.submit(invite(property.code), {
            preserveScroll: true,
        });
    }

    return (
        <PropertyShell tab="owner">
            <PageHeader
                level={2}
                title={hasOwner ? 'Property owner' : 'Invite the first owner'}
                description={
                    hasOwner
                        ? undefined
                        : 'Send the first owner a link to set up their account.'
                }
                actions={
                    <StatusBadge tone={hasOwner ? 'success' : 'warning'}>
                        {hasOwner ? 'Active owner' : 'No active owner'}
                    </StatusBadge>
                }
            />

            {!hasOwner && invitation && (
                <section className="grid gap-2 rounded-xl border p-5 text-sm">
                    <h2 className="font-semibold">Open invitation</h2>
                    <p>
                        Sent to <strong>{invitation.email}</strong>
                    </p>
                    <p className="text-muted-foreground">
                        Expires <DateText value={invitation.expires_at} />
                    </p>
                </section>
            )}

            {hasOwner ? (
                <section className="rounded-xl border p-5 text-sm text-muted-foreground">
                    The first owner has joined. Manage additional owners and
                    staff in the property’s settings.{' '}
                    <Link
                        className="font-medium text-primary hover:underline"
                        href={staff(property.code)}
                    >
                        View staff
                    </Link>
                </section>
            ) : (
                <form
                    onSubmit={submit}
                    className="grid gap-4 rounded-xl border p-5"
                >
                    <div>
                        <h2 className="font-semibold">
                            {invitation
                                ? 'Reissue owner invitation'
                                : 'Invite first owner'}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Sends a single-use 72-hour invitation link. Any
                            previous open owner invitation is superseded.
                        </p>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="owner-email">Owner email</Label>
                        <Input
                            id="owner-email"
                            type="email"
                            value={form.data.owner_email}
                            onChange={(e) =>
                                form.setData('owner_email', e.target.value)
                            }
                            disabled={locked || form.processing}
                            required
                        />
                        <InputError message={form.errors.owner_email} />
                    </div>
                    <div>
                        <Button
                            type="submit"
                            disabled={locked || form.processing}
                        >
                            {form.processing
                                ? 'Sending…'
                                : invitation
                                  ? 'Resend owner invitation'
                                  : 'Send owner invitation'}
                        </Button>
                    </div>
                </form>
            )}
        </PropertyShell>
    );
}
