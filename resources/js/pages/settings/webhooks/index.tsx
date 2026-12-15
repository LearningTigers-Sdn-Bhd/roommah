import { Head, Link, router, usePage } from '@inertiajs/react';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { Check, Copy, KeyRound, Plus, RefreshCw, Send } from 'lucide-react';
import { useState } from 'react';
import { index as deliveriesRoute } from '@/actions/App/Http/Controllers/Webhooks/WebhookDeliveryController';
import {
    index as endpointsRoute,
    rotate,
    store,
    test as sendTest,
    update,
} from '@/actions/App/Http/Controllers/Webhooks/WebhookEndpointController';
import { EmptyState } from '@/components/app/empty-state';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { ConfirmButton } from '@/components/app/confirm-button';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { StatusBadge } from '@/components/app/status-badge';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useClipboard } from '@/hooks/use-clipboard';
import { useSetupAccess } from '@/hooks/use-setup-access';

type EndpointRow = {
    id: number;
    name: string;
    url: string;
    is_active: boolean;
    disabled_reason: string | null;
    events: string[];
};

type EventOption = { value: string; label: string };

type Props = {
    property: { code: string };
    endpoints: EndpointRow[];
    events: EventOption[];
};

function EndpointDialog({
    property,
    endpoint,
    events,
    onClose,
}: {
    property: string;
    endpoint?: EndpointRow;
    events: EventOption[];
    onClose: () => void;
}) {
    const form = useRefusableForm({
        name: endpoint?.name ?? '',
        url: endpoint?.url ?? '',
        events: endpoint?.events ?? [],
        is_active: endpoint?.is_active ?? true,
    });
    const [discard, setDiscard] = useState(false);

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    function toggleEvent(value: string, checked: boolean) {
        form.setData(
            'events',
            checked
                ? [...form.data.events, value]
                : form.data.events.filter((e) => e !== value),
        );
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 gap-5 overflow-y-auto pb-0 sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {endpoint ? 'Edit webhook endpoint' : 'Add webhook'}
                    </DialogTitle>
                    <DialogDescription>
                        Webhook URLs must use HTTPS. Signing secrets are shown
                        once when created or rotated.
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing) return;
                        form.send(
                            endpoint
                                ? update({
                                      property,
                                      endpoint: String(endpoint.id),
                                  })
                                : store(property),
                            onClose,
                        );
                    }}
                >
                    <Field>
                        <FieldLabel htmlFor="wh-name">Name</FieldLabel>
                        <Input
                            id="wh-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.name} />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="wh-url">HTTPS URL</FieldLabel>
                        <Input
                            id="wh-url"
                            type="url"
                            placeholder="https://example.com/webhooks/roommah"
                            value={form.data.url}
                            onChange={(e) =>
                                form.setData('url', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.url} />
                    </Field>
                    <FormSection title="Subscribed events">
                        <div className="grid gap-2">
                            {events.map((ev) => (
                                <label
                                    key={ev.value}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        checked={form.data.events.includes(
                                            ev.value,
                                        )}
                                        onCheckedChange={(v) =>
                                            toggleEvent(ev.value, v === true)
                                        }
                                    />
                                    <span>{ev.label}</span>
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.events} />
                    </FormSection>
                    {endpoint && (
                        <div className="flex items-center justify-between">
                            <FieldLabel htmlFor="wh-active">Active</FieldLabel>
                            <Switch
                                id="wh-active"
                                checked={form.data.is_active}
                                onCheckedChange={(v) =>
                                    form.setData('is_active', v)
                                }
                            />
                        </div>
                    )}
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
                        onCancel={close}
                        label={endpoint ? 'Save changes' : 'Add endpoint'}
                    />
                </form>
                <UnsavedChangesDialog
                    open={discard}
                    onOpenChange={setDiscard}
                    onDiscard={onClose}
                />
            </DialogContent>
        </Dialog>
    );
}

export default function SettingsWebhooksIndex({
    property,
    endpoints,
    events,
}: Props) {
    const webhookSecret = usePage().flash.webhookSecret as string | undefined;
    const { locked, editable } = useSetupAccess('settings.manage');
    const [dialog, setDialog] = useState<{ endpoint?: EndpointRow } | null>(
        null,
    );
    const [copiedText, copy] = useClipboard();

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Webhooks" />
            <PropertySettingsNav />
            <PageHeader
                title="Webhooks"
                description="Send signed HTTPS event notifications to external systems. Stored secrets are never shown again."
                actions={
                    editable && (
                        <Button onClick={() => setDialog({})}>
                            <Plus />
                            Add endpoint
                        </Button>
                    )
                }
            />
            <div className="flex flex-wrap gap-1.5">
                <Link
                    href={endpointsRoute.url(property.code)}
                    aria-current="page"
                    className="rounded-md border border-primary bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground"
                >
                    Endpoints
                </Link>
                <Link
                    href={deliveriesRoute.url(property.code)}
                    className="rounded-md border border-border bg-background px-3 py-1.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                >
                    Deliveries
                </Link>
            </div>
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}

            {webhookSecret && (
                <Alert>
                    <KeyRound className="size-4" />
                    <AlertTitle>
                        Copy your webhook signing secret now — it will not be
                        shown again
                    </AlertTitle>
                    <AlertDescription className="mt-2 flex flex-wrap items-center gap-2">
                        <code className="rounded bg-muted px-2 py-1 font-mono text-xs break-all">
                            {webhookSecret}
                        </code>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => void copy(webhookSecret)}
                        >
                            {copiedText === webhookSecret ? (
                                <Check className="size-4" />
                            ) : (
                                <Copy className="size-4" />
                            )}
                            {copiedText === webhookSecret ? 'Copied' : 'Copy'}
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            {endpoints.length === 0 ? (
                <EmptyState
                    title="No webhook endpoints yet"
                    description="Add an HTTPS endpoint to subscribe to property events."
                />
            ) : (
                <div className="divide-y rounded-lg border bg-card">
                    {endpoints.map((ep) => (
                        <div
                            key={ep.id}
                            className="flex flex-wrap items-start justify-between gap-4 p-4 text-sm"
                        >
                            <div className="min-w-0 space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="font-medium">{ep.name}</p>
                                    <StatusBadge
                                        tone={
                                            ep.is_active ? 'success' : 'neutral'
                                        }
                                    >
                                        {ep.is_active ? 'Active' : 'Disabled'}
                                    </StatusBadge>
                                </div>
                                <p className="font-mono text-xs break-all text-muted-foreground">
                                    {ep.url}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Events: {ep.events.join(', ')}
                                </p>
                                {ep.disabled_reason && (
                                    <p className="text-xs text-destructive">
                                        {ep.disabled_reason}
                                    </p>
                                )}
                            </div>
                            {editable && (
                                <div className="flex flex-wrap gap-1.5">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setDialog({ endpoint: ep })
                                        }
                                    >
                                        Edit
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            router.post(
                                                sendTest.url({
                                                    property: property.code,
                                                    endpoint: String(ep.id),
                                                }),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <Send className="size-3.5" />
                                        Test
                                    </Button>
                                    <ConfirmButton
                                        size="sm"
                                        variant="ghost"
                                        title={`Replace the secret for ${ep.name}?`}
                                        description="The current secret stops working at once. Update the receiving system with the new one."
                                        confirmLabel="Replace secret"
                                        onConfirm={() =>
                                            router.post(
                                                rotate.url({
                                                    property: property.code,
                                                    endpoint: String(ep.id),
                                                }),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <RefreshCw className="size-3.5" />
                                        Rotate secret
                                    </ConfirmButton>
                                </div>
                            )}
                        </div>
                    ))}
                </div>
            )}

            {editable && dialog && (
                <EndpointDialog
                    property={property.code}
                    endpoint={dialog.endpoint}
                    events={events}
                    onClose={() => setDialog(null)}
                />
            )}
        </div>
    );
}
