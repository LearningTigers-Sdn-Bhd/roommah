import { Link2, ListChecks, ListX, Webhook } from 'lucide-react';
import InputError from '@/components/app/input-error';
import { SelectBox } from '@/components/app/select-box';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { PartnerField as IconField } from '@/features/admin/partner-field';
import type { Endpoint } from '@/features/admin/webhook-endpoint';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update } from '@/routes/admin/webhooks';

type Option = { value: string; label: string };
export function WebhookEndpointDialog({
    endpoint,
    properties,
    events,
    onClose,
}: {
    /** Edits this endpoint. Without it, a new one is added. */
    endpoint?: Endpoint;
    properties: Option[];
    events: Option[];
    onClose: () => void;
}) {
    const form = useRefusableForm({
        property_id: '',
        name: endpoint?.name ?? '',
        url: endpoint?.url ?? '',
        events: endpoint?.events ?? [],
        is_active: endpoint?.isActive ?? true,
    });
    const toggle = (value: string, checked: boolean) =>
        form.setData(
            'events',
            checked
                ? [...form.data.events, value]
                : form.data.events.filter((event) => event !== value),
        );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
                <DialogHeader icon={<Webhook />}>
                    <DialogTitle>
                        {endpoint ? `Edit ${endpoint.name}` : 'Add endpoint'}
                    </DialogTitle>
                    <DialogDescription>
                        Roommah posts signed JSON to this URL when an event it
                        hears happens.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.send(
                            endpoint ? update(endpoint.id) : store(),
                            onClose,
                        );
                    }}
                >
                    <IconField
                        id="webhook-name"
                        label="Name"
                        icon={Webhook}
                        placeholder="n8n – Accounting"
                        maxLength={100}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        error={form.errors.name}
                    />
                    <div className="grid gap-1.5">
                        <IconField
                            id="webhook-url"
                            label="URL"
                            icon={Link2}
                            type="url"
                            placeholder="https://n8n.example.com/webhook/…"
                            value={form.data.url}
                            onChange={(event) =>
                                form.setData('url', event.target.value)
                            }
                            error={form.errors.url}
                        />
                        <p className="text-xs text-muted-foreground">
                            Use the production URL of the receiving system.
                            HTTPS only.
                        </p>
                    </div>
                    {!endpoint && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="webhook-property">Property</Label>
                            <SelectBox
                                id="webhook-property"
                                value={form.data.property_id}
                                onChange={(event) =>
                                    form.setData(
                                        'property_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">All properties</option>
                                {properties.map((property) => (
                                    <option
                                        key={property.value}
                                        value={property.value}
                                    >
                                        {property.label}
                                    </option>
                                ))}
                            </SelectBox>
                            <InputError message={form.errors.property_id} />
                        </div>
                    )}
                    <fieldset className="grid gap-2">
                        <div className="flex items-center justify-between gap-2">
                            <legend className="float-left text-sm font-medium">
                                Events
                            </legend>
                            <div className="flex gap-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        form.setData(
                                            'events',
                                            events.map((event) => event.value),
                                        )
                                    }
                                >
                                    <ListChecks />
                                    Select all
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => form.setData('events', [])}
                                >
                                    <ListX />
                                    None
                                </Button>
                            </div>
                        </div>
                        <p className="text-sm font-medium text-muted-foreground">
                            E-invoices
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {events.map((event) => (
                                <label
                                    key={event.value}
                                    className="flex items-start gap-2 text-sm"
                                >
                                    <Checkbox
                                        className="mt-0.5"
                                        checked={form.data.events.includes(
                                            event.value,
                                        )}
                                        onCheckedChange={(checked) =>
                                            toggle(
                                                event.value,
                                                checked === true,
                                            )
                                        }
                                    />
                                    <span>
                                        {event.label}
                                        <span className="block font-mono text-xs text-muted-foreground">
                                            {event.value}
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.events} />
                    </fieldset>
                    {!endpoint && (
                        <label className="flex items-start gap-2 text-sm">
                            <Checkbox
                                className="mt-0.5"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', checked === true)
                                }
                            />
                            <span>
                                Active
                                <span className="block text-xs text-muted-foreground">
                                    Send events as soon as it is saved.
                                </span>
                            </span>
                        </label>
                    )}
                    <InputError role="alert" message={form.refusal} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Saving…'
                                : endpoint
                                  ? 'Save endpoint'
                                  : 'Add endpoint'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
