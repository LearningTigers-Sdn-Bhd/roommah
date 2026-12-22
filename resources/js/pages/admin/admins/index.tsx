import { Form, Link, usePage } from '@inertiajs/react';
import { ShieldCheck, ShieldOff, UserMinus } from 'lucide-react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { InviteAdmin } from '@/features/admin/invite-admin';
import { SettingsLayout } from '@/features/admin/settings-layout';
import { useInitials } from '@/hooks/use-initials';
import { destroy } from '@/routes/admin/admins';
import { edit } from '@/routes/security';

export default function Admins({
    admins,
}: {
    admins: App.Data.Platform.PlatformAdminData[];
}) {
    const { auth, adminRequiresTwoFactor: locked } = usePage().props;
    const initials = useInitials();
    const active = admins.filter((admin) => !admin.isDeactivated).length;
    return (
        <SettingsLayout
            section="admins"
            description="Manage access to all properties. You can’t remove yourself or the last active administrator."
            action={!locked && <InviteAdmin />}
        >
            <div className="@container overflow-hidden rounded-xl border bg-card shadow-xs">
                <Table
                    aria-label="Administrators"
                    className="@max-3xl:[&_td]:p-0 @3xl:[&_td]:px-4 @3xl:[&_td]:py-3 [&_th]:px-4"
                >
                    <TableHeader className="bg-muted/50 @max-3xl:sr-only">
                        <TableRow>
                            <TableHead>Administrator</TableHead>
                            <TableHead>Access</TableHead>
                            <TableHead>Two-factor authentication</TableHead>
                            <TableHead>Joined</TableHead>
                            <TableHead>
                                <span className="block text-right">
                                    Actions
                                </span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {admins.map((admin) => {
                            const self = admin.id === auth.user?.id;
                            const canRemove =
                                !locked &&
                                !self &&
                                !admin.isDeactivated &&
                                active > 1;
                            const Shield = admin.hasTwoFactor
                                ? ShieldCheck
                                : ShieldOff;
                            return (
                                <TableRow
                                    key={admin.id}
                                    className="@max-3xl:grid @max-3xl:grid-cols-[1fr_auto] @max-3xl:items-center @max-3xl:gap-3 @max-3xl:p-4"
                                >
                                    <TableCell className="col-span-full">
                                        <div className="flex items-center gap-3 whitespace-normal">
                                            <span
                                                aria-hidden
                                                className="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                                            >
                                                {initials(admin.name)}
                                            </span>
                                            <div className="min-w-0 wrap-anywhere">
                                                <div className="flex flex-wrap items-center gap-2 font-medium">
                                                    {admin.name}
                                                    {self && (
                                                        <Badge variant="outline">
                                                            You
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    {admin.email}
                                                </p>
                                            </div>
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            tone={
                                                admin.isDeactivated
                                                    ? 'neutral'
                                                    : 'success'
                                            }
                                        >
                                            {admin.isDeactivated
                                                ? 'Deactivated'
                                                : 'Active'}
                                        </StatusBadge>
                                    </TableCell>
                                    <TableCell>
                                        <span className="inline-flex items-center gap-1.5 text-[13px]">
                                            <Shield
                                                aria-hidden
                                                className={
                                                    admin.hasTwoFactor
                                                        ? 'size-4 text-emerald-600 dark:text-emerald-400'
                                                        : 'size-4 text-amber-600 dark:text-amber-400'
                                                }
                                            />
                                            <span className="@3xl:hidden">
                                                2FA
                                            </span>
                                            {admin.hasTwoFactor
                                                ? 'Enabled'
                                                : 'Not set up'}
                                        </span>
                                    </TableCell>
                                    <TableCell className="col-span-full text-muted-foreground @max-3xl:text-xs">
                                        <span className="@3xl:hidden">
                                            Joined{' '}
                                        </span>
                                        {admin.createdAt ? (
                                            <DateText value={admin.createdAt} />
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    <TableCell className="col-span-full text-right @max-3xl:empty:hidden">
                                        {self && !admin.hasTwoFactor && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <Link href={edit()}>
                                                    Set up two-factor
                                                </Link>
                                            </Button>
                                        )}
                                        {canRemove && (
                                            <Form action={destroy(admin.id)}>
                                                {({ processing, submit }) => (
                                                    <ConfirmButton
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={processing}
                                                        title={`Remove access for ${admin.name}?`}
                                                        description={`This deactivates ${admin.email} and removes access to every property.`}
                                                        confirmLabel="Remove access"
                                                        onConfirm={() =>
                                                            submit()
                                                        }
                                                    >
                                                        <UserMinus /> Remove
                                                        access
                                                    </ConfirmButton>
                                                )}
                                            </Form>
                                        )}
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            </div>
        </SettingsLayout>
    );
}
