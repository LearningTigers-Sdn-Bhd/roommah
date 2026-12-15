import { Head, http, Link, router, useForm } from '@inertiajs/react';
import { Check, Copy, KeyRound, Plus, ShieldOff, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    addresses as saveAddresses,
    edit as apiEdit,
    issue as issueToken,
    revoke as revokeToken,
} from '@/actions/App/Http/Controllers/BookingEngine/BookingApiSettingsController';
import { edit as contentEdit } from '@/actions/App/Http/Controllers/BookingEngine/BookingContentSettingsController';
import { edit as generalEdit } from '@/actions/App/Http/Controllers/BookingEngine/BookingSiteSettingsController';
import { DateText } from '@/components/app/date-text';
import { FormSection } from '@/components/app/form-section';
import { RowErrors } from '@/components/app/row-errors';
import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { StatusBadge } from '@/components/app/status-badge';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type ClientInfo = {
    id: number;
    last_used_at: string | null;
    revoked_at: string | null;
};

type Props = {
    client: ClientInfo | null;
    return_addresses: string[];
};

export default function SettingsBookingWebsiteApi({
    client,
    return_addresses,
}: Props) {
    const { propertyCode, locked, editable } = useSetupAccess(
        'booking-website.api',
    );
    const { hasPermission: canManageSite } = useSetupAccess(
        'booking-website.manage',
    );
    const [issuedToken, setIssuedToken] = useState<string | null>(null);
    const [issuing, setIssuing] = useState(false);
    const [copiedText, copy] = useClipboard();

    const form = useForm({
        urls: return_addresses.length > 0 ? return_addresses : [''],
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    function handleIssueToken() {
        if (!editable || issuing) return;
        setIssuing(true);
        void http
            .getClient()
            .request({
                ...issueToken(propertyCode),
                headers: { Accept: 'application/json' },
            })
            .then((response) => {
                const payload = JSON.parse(response.data) as { token?: string };
                if (payload.token) {
                    setIssuedToken(payload.token);
                    router.reload({ only: ['client'] });
                }
            })
            .catch(() =>
                toast.error(
                    'The token could not be issued. Reload the page and try again.',
                ),
            )
            .finally(() => setIssuing(false));
    }

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Booking website API" />
            <PropertySettingsNav />
            <PageHeader
                title="Booking API access"
                description="Issue or revoke the API token for a custom booking frontend and manage allowed return URLs."
            />
            <div className="flex flex-wrap gap-1.5">
                {canManageSite && (
                    <>
                        <Link
                            href={generalEdit.url(propertyCode)}
                            className="rounded-md border border-border bg-background px-3 py-1.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            General
                        </Link>
                        <Link
                            href={contentEdit.url(propertyCode)}
                            className="rounded-md border border-border bg-background px-3 py-1.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            Content
                        </Link>
                    </>
                )}
                <Link
                    href={apiEdit.url(propertyCode)}
                    aria-current="page"
                    className="rounded-md border border-primary bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground"
                >
                    API access
                </Link>
            </div>
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}

            {issuedToken && (
                <Alert>
                    <KeyRound className="size-4" />
                    <AlertTitle>
                        Copy your new API token now — it will not be shown again
                    </AlertTitle>
                    <AlertDescription className="mt-2 flex flex-wrap items-center gap-2">
                        <code className="rounded bg-muted px-2 py-1 font-mono text-xs break-all">
                            {issuedToken}
                        </code>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => void copy(issuedToken)}
                        >
                            {copiedText === issuedToken ? (
                                <Check className="size-4" />
                            ) : (
                                <Copy className="size-4" />
                            )}
                            {copiedText === issuedToken ? 'Copied' : 'Copy'}
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            <FormSection
                title="API token"
                description="Stored tokens are never displayed again after creation."
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="space-y-1 text-sm">
                        {client && !client.revoked_at ? (
                            <>
                                <StatusBadge tone="success">
                                    Active token
                                </StatusBadge>
                                <p className="text-xs text-muted-foreground">
                                    {client.last_used_at ? (
                                        <>
                                            Last used{' '}
                                            <DateText
                                                value={client.last_used_at}
                                            />
                                        </>
                                    ) : (
                                        'Never used yet'
                                    )}
                                </p>
                            </>
                        ) : (
                            <StatusBadge>No active token</StatusBadge>
                        )}
                    </div>
                    {editable && (
                        <div className="flex flex-wrap gap-2">
                            {client && !client.revoked_at ? (
                                <ConfirmButton
                                    size="sm"
                                    disabled={issuing}
                                    title="Rotate the API token?"
                                    description="The current token stops working at once. Update your booking site with the new token."
                                    confirmLabel="Rotate token"
                                    onConfirm={handleIssueToken}
                                >
                                    <KeyRound className="size-4" />
                                    Rotate token
                                </ConfirmButton>
                            ) : (
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={issuing}
                                    onClick={handleIssueToken}
                                >
                                    <KeyRound className="size-4" />
                                    Issue token
                                </Button>
                            )}
                            {client && !client.revoked_at && (
                                <ConfirmButton
                                    size="sm"
                                    variant="destructive"
                                    title="Revoke the API token?"
                                    description="Your custom booking site stops working until you issue a new token."
                                    confirmLabel="Revoke token"
                                    onConfirm={() => {
                                        setIssuedToken(null);
                                        router.delete(
                                            revokeToken.url(propertyCode),
                                            { preserveScroll: true },
                                        );
                                    }}
                                >
                                    <ShieldOff className="size-4" />
                                    Revoke
                                </ConfirmButton>
                            )}
                        </div>
                    )}
                </div>
            </FormSection>

            <form
                noValidate
                className="grid gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || form.processing) return;
                    form.submit(saveAddresses(propertyCode), {
                        preserveScroll: true,
                    });
                }}
            >
                <FormSection title="Allowed return URLs">
                    <div className="space-y-2.5">
                        {form.data.urls.map((url, idx) => (
                            <div
                                key={idx}
                                className="flex flex-wrap items-center gap-2"
                            >
                                <Input
                                    type="url"
                                    className="min-w-0 flex-1"
                                    aria-label={`Return URL ${idx + 1}`}
                                    disabled={!editable}
                                    placeholder="https://yourhotel.com/booking/return"
                                    value={url}
                                    onChange={(e) =>
                                        form.setData(
                                            'urls',
                                            form.data.urls.map((u, i) =>
                                                i === idx ? e.target.value : u,
                                            ),
                                        )
                                    }
                                />
                                {editable && (
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        aria-label="Remove URL"
                                        onClick={() =>
                                            form.setData(
                                                'urls',
                                                form.data.urls.filter(
                                                    (_, i) => i !== idx,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                )}
                                <RowErrors
                                    errors={form.errors}
                                    row={`urls.${idx}`}
                                />
                            </div>
                        ))}
                        {editable && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    form.setData('urls', [
                                        ...form.data.urls,
                                        '',
                                    ])
                                }
                            >
                                <Plus />
                                Add URL
                            </Button>
                        )}
                        <InputError message={form.errors.urls} />
                    </div>
                </FormSection>
                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        onCancel={() => form.reset()}
                    />
                )}
            </form>

            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
