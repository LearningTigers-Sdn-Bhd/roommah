import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { invite, resend, status as setStatus } from '@/routes/admin/partners';

type PartnerRow = {
    id: number;
    name: string;
    status: string;
    email: string | null;
    propertyCount: number;
    invitationExpiresAt: string | null;
};

type Props = {
    partners: {
        data: PartnerRow[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function PartnersIndex({ partners }: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const inviteForm = useRefusableForm({ name: '', email: '' });
    const [busyId, setBusyId] = useState<number | null>(null);

    function submitInvite(e: React.FormEvent) {
        e.preventDefault();
        inviteForm.send(invite(), () => inviteForm.reset());
    }

    function resendInvite(partnerId: number) {
        setBusyId(partnerId);
        router.post(
            resend.url(partnerId),
            {},
            {
                preserveScroll: true,
                onFinish: () => setBusyId(null),
            },
        );
    }

    function updatePartnerStatus(partnerId: number, nextStatus: string) {
        setBusyId(partnerId);
        router.put(
            setStatus.url({ partner: partnerId, status: nextStatus }),
            {},
            {
                preserveScroll: true,
                onFinish: () => setBusyId(null),
            },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Partners" />
            <PageHeader
                title="Partners"
                description="Invite distribution and support partners, manage activation status and resend pending invitations."
            />

            {!locked && (
                <form
                    onSubmit={submitInvite}
                    className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="partner-name">Partner name</Label>
                        <Input
                            id="partner-name"
                            value={inviteForm.data.name}
                            onChange={(e) =>
                                inviteForm.setData('name', e.target.value)
                            }
                            disabled={inviteForm.processing}
                            required
                        />
                        <InputError message={inviteForm.errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="partner-email">Email</Label>
                        <Input
                            id="partner-email"
                            type="email"
                            value={inviteForm.data.email}
                            onChange={(e) =>
                                inviteForm.setData('email', e.target.value)
                            }
                            disabled={inviteForm.processing}
                            required
                        />
                        <InputError message={inviteForm.errors.email} />
                    </div>
                    <Button type="submit" disabled={inviteForm.processing}>
                        {inviteForm.processing ? 'Inviting…' : 'Invite partner'}
                    </Button>
                    <InputError
                        role="alert"
                        className="sm:col-span-3"
                        message={inviteForm.refusal}
                    />
                </form>
            )}

            {!partners.data.length ? (
                <EmptyState
                    title="No partners yet"
                    description="Invite a partner above to assign properties."
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Partner</th>
                                <th className="px-4 py-3">Email</th>
                                <th className="px-4 py-3">Properties</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {partners.data.map((partner) => (
                                <tr key={partner.id}>
                                    <td className="px-4 py-3 font-medium">
                                        {partner.name}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {partner.email ?? '—'}
                                        {partner.invitationExpiresAt && (
                                            <div className="text-xs">
                                                Expires{' '}
                                                <DateText
                                                    value={
                                                        partner.invitationExpiresAt
                                                    }
                                                />
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 tabular-nums">
                                        {partner.propertyCount}
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusBadge
                                            tone={
                                                partner.status === 'active'
                                                    ? 'success'
                                                    : partner.status ===
                                                        'suspended'
                                                      ? 'danger'
                                                      : 'warning'
                                            }
                                        >
                                            {partner.status}
                                        </StatusBadge>
                                    </td>
                                    <td className="px-4 py-3">
                                        {!locked && (
                                            <div className="flex flex-wrap justify-end gap-2">
                                                {partner.status ===
                                                    'invited' && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            busyId ===
                                                            partner.id
                                                        }
                                                        onClick={() =>
                                                            resendInvite(
                                                                partner.id,
                                                            )
                                                        }
                                                    >
                                                        Resend invite
                                                    </Button>
                                                )}
                                                {partner.status ===
                                                    'active' && (
                                                    <ConfirmButton
                                                        size="sm"
                                                        variant="destructive"
                                                        disabled={
                                                            busyId ===
                                                            partner.id
                                                        }
                                                        title={`Suspend ${partner.name}?`}
                                                        description="Suspends partner portal access and blocks support access until reactivated."
                                                        confirmLabel="Suspend"
                                                        onConfirm={() =>
                                                            updatePartnerStatus(
                                                                partner.id,
                                                                'suspended',
                                                            )
                                                        }
                                                    >
                                                        Suspend
                                                    </ConfirmButton>
                                                )}
                                                {partner.status ===
                                                    'suspended' && (
                                                    <ConfirmButton
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            busyId ===
                                                            partner.id
                                                        }
                                                        title={`Reactivate ${partner.name}?`}
                                                        description="Restores partner portal access."
                                                        confirmLabel="Activate"
                                                        onConfirm={() =>
                                                            updatePartnerStatus(
                                                                partner.id,
                                                                'active',
                                                            )
                                                        }
                                                    >
                                                        Activate
                                                    </ConfirmButton>
                                                )}
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <nav
                aria-label="Partners pagination"
                className="flex flex-wrap items-center justify-between gap-3 text-sm"
            >
                {partners.prev_page_url ? (
                    <Link className="underline" href={partners.prev_page_url}>
                        Previous
                    </Link>
                ) : (
                    <span />
                )}
                <span className="text-muted-foreground">
                    Page {partners.current_page} of {partners.last_page} ·{' '}
                    {partners.total} partners
                </span>
                {partners.next_page_url ? (
                    <Link className="underline" href={partners.next_page_url}>
                        Next
                    </Link>
                ) : (
                    <span />
                )}
            </nav>
        </div>
    );
}
