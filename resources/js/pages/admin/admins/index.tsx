import { Head, usePage, Form } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { StatusBadge } from '@/components/app/status-badge';
import { InviteAdmin } from '@/features/admin/invite-admin';
import { destroy } from '@/routes/admin/admins';
export default function Admins({
    admins,
}: {
    admins: App.Data.Platform.PlatformAdminData[];
}) {
    const { auth, adminRequiresTwoFactor: locked } = usePage().props;
    const active = admins.filter((a) => !a.isDeactivated).length;
    return (
        <main className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Administrators" />
            <PageHeader
                title="Administrators"
                description="Keep at least one active administrator. You cannot remove your own access."
            />
            {!locked && <InviteAdmin />}
            <ul className="divide-y rounded-xl border">
                {admins.map((a) => (
                    <li
                        key={a.id}
                        className="flex flex-wrap items-center gap-4 p-4 text-sm"
                    >
                        <div className="mr-auto grid min-w-0 wrap-anywhere">
                            <strong>{a.name}</strong>
                            {a.email}
                            {a.createdAt && (
                                <span className="text-muted-foreground">
                                    Joined <DateText value={a.createdAt} />
                                </span>
                            )}
                        </div>
                        <StatusBadge
                            tone={
                                a.isDeactivated
                                    ? 'danger'
                                    : a.hasTwoFactor
                                      ? 'success'
                                      : 'warning'
                            }
                        >
                            {a.isDeactivated
                                ? 'Deactivated'
                                : a.hasTwoFactor
                                  ? 'Two-factor enabled'
                                  : 'Two-factor missing'}
                        </StatusBadge>
                        {!locked &&
                            !a.isDeactivated &&
                            active > 1 &&
                            a.id !== auth.user?.id && (
                                <Form action={destroy(a.id)}>
                                    {({ processing, submit }) => (
                                        <ConfirmButton
                                            variant="outline"
                                            disabled={processing}
                                            title={'Remove ' + a.name + '?'}
                                            description="This will remove platform access and deactivate the account."
                                            confirmLabel="Remove access"
                                            onConfirm={() => submit()}
                                        >
                                            Remove
                                        </ConfirmButton>
                                    )}
                                </Form>
                            )}
                    </li>
                ))}
            </ul>
        </main>
    );
}
