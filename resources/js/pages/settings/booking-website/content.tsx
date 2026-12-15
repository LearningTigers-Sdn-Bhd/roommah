import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import {
    edit as contentEdit,
    update,
} from '@/actions/App/Http/Controllers/BookingEngine/BookingContentSettingsController';
import { edit as generalEdit } from '@/actions/App/Http/Controllers/BookingEngine/BookingSiteSettingsController';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { RowErrors } from '@/components/app/row-errors';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type FaqItem = {
    id?: number;
    topic: string | null;
    question: string;
    answer: string;
    active: boolean;
};

type TopicItem = {
    id?: number;
    title: string;
    body: string;
    active: boolean;
};

type TransportDetails = {
    directions?: string | null;
    nearest_transit_stop?: string | null;
    parking_notes?: string | null;
    transport_notes?: string | null;
    airport_transfer_offered?: boolean;
};

type Props = {
    faqs: FaqItem[];
    topics: TopicItem[];
    nearby_places: unknown[];
    approved_places: unknown[];
    transport: TransportDetails | null;
};

function BookingWebsiteContentForm({ faqs, topics, transport }: Props) {
    const { propertyCode, locked, editable } = useSetupAccess(
        'booking-website.manage',
    );

    const form = useForm({
        faqs: faqs.map((f) => ({
            ...(f.id ? { id: f.id } : {}),
            topic: f.topic ?? '',
            question: f.question,
            answer: f.answer,
            active: f.active,
        })),
        topics: topics.map((t) => ({
            ...(t.id ? { id: t.id } : {}),
            title: t.title,
            body: t.body,
            active: t.active,
        })),
        transport: {
            directions: transport?.directions ?? '',
            nearest_transit_stop: transport?.nearest_transit_stop ?? '',
            parking_notes: transport?.parking_notes ?? '',
            transport_notes: transport?.transport_notes ?? '',
            airport_transfer_offered:
                transport?.airport_transfer_offered ?? false,
        },
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Booking website content" />
            <PropertySettingsNav />
            <PageHeader
                title="Booking website content"
                description="Manage FAQs, property information topics and arrival directions."
            />
            <div className="flex flex-wrap gap-1.5">
                <Link
                    href={generalEdit.url(propertyCode)}
                    className="rounded-md border border-border bg-background px-3 py-1.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                >
                    General
                </Link>
                <Link
                    href={contentEdit.url(propertyCode)}
                    aria-current="page"
                    className="rounded-md border border-primary bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground"
                >
                    Content
                </Link>
            </div>
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}

            <form
                noValidate
                className="grid gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || form.processing) return;
                    form.transform((data) => ({
                        faqs: data.faqs.map((f) => ({
                            ...(f.id ? { id: f.id } : {}),
                            topic: f.topic.trim() || null,
                            question: f.question,
                            answer: f.answer,
                            active: f.active,
                        })),
                        topics: data.topics.map((t) => ({
                            ...(t.id ? { id: t.id } : {}),
                            title: t.title,
                            body: t.body,
                            active: t.active,
                        })),
                        transport: {
                            directions:
                                data.transport.directions.trim() || null,
                            nearest_transit_stop:
                                data.transport.nearest_transit_stop.trim() ||
                                null,
                            parking_notes:
                                data.transport.parking_notes.trim() || null,
                            transport_notes:
                                data.transport.transport_notes.trim() || null,
                            airport_transfer_offered:
                                data.transport.airport_transfer_offered,
                        },
                    }));
                    form.submit(update(propertyCode), { preserveScroll: true });
                }}
            >
                <FormSection title="Frequently asked questions">
                    <div className="space-y-3">
                        {form.data.faqs.map((faq, idx) => (
                            <div
                                key={faq.id ?? `faq-${idx}`}
                                className="grid gap-3 rounded-md border p-3"
                            >
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field>
                                        <FieldLabel>Question</FieldLabel>
                                        <Input
                                            disabled={!editable}
                                            aria-label={`Question ${idx + 1}`}
                                            value={faq.question}
                                            onChange={(e) =>
                                                form.setData(
                                                    'faqs',
                                                    form.data.faqs.map((f, i) =>
                                                        i === idx
                                                            ? {
                                                                  ...f,
                                                                  question:
                                                                      e.target
                                                                          .value,
                                                              }
                                                            : f,
                                                    ),
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field>
                                        <FieldLabel>
                                            Topic (optional)
                                        </FieldLabel>
                                        <Input
                                            disabled={!editable}
                                            aria-label={`Topic ${idx + 1}`}
                                            value={faq.topic}
                                            onChange={(e) =>
                                                form.setData(
                                                    'faqs',
                                                    form.data.faqs.map((f, i) =>
                                                        i === idx
                                                            ? {
                                                                  ...f,
                                                                  topic: e
                                                                      .target
                                                                      .value,
                                                              }
                                                            : f,
                                                    ),
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                                <Field>
                                    <FieldLabel>Answer</FieldLabel>
                                    <Textarea
                                        rows={2}
                                        disabled={!editable}
                                        aria-label={`Answer ${idx + 1}`}
                                        value={faq.answer}
                                        onChange={(e) =>
                                            form.setData(
                                                'faqs',
                                                form.data.faqs.map((f, i) =>
                                                    i === idx
                                                        ? {
                                                              ...f,
                                                              answer: e.target
                                                                  .value,
                                                          }
                                                        : f,
                                                ),
                                            )
                                        }
                                    />
                                </Field>
                                <RowErrors
                                    errors={form.errors}
                                    row={`faqs.${idx}`}
                                />
                                <div className="flex items-center justify-between">
                                    <label className="flex items-center gap-2 text-sm">
                                        <Switch
                                            disabled={!editable}
                                            checked={faq.active}
                                            onCheckedChange={(v) =>
                                                form.setData(
                                                    'faqs',
                                                    form.data.faqs.map((f, i) =>
                                                        i === idx
                                                            ? {
                                                                  ...f,
                                                                  active: v,
                                                              }
                                                            : f,
                                                    ),
                                                )
                                            }
                                        />
                                        <span>Visible</span>
                                    </label>
                                    {editable && !faq.id && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                form.setData(
                                                    'faqs',
                                                    form.data.faqs.filter(
                                                        (_, i) => i !== idx,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            Remove
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))}
                        {editable && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    form.setData('faqs', [
                                        ...form.data.faqs,
                                        {
                                            topic: '',
                                            question: '',
                                            answer: '',
                                            active: true,
                                        },
                                    ])
                                }
                            >
                                <Plus />
                                Add FAQ
                            </Button>
                        )}
                        <InputError message={form.errors.faqs} />
                    </div>
                </FormSection>

                <FormSection title="Information topics">
                    <div className="space-y-3">
                        {form.data.topics.map((topic, idx) => (
                            <div
                                key={topic.id ?? `topic-${idx}`}
                                className="grid gap-3 rounded-md border p-3"
                            >
                                <Field>
                                    <FieldLabel>Title</FieldLabel>
                                    <Input
                                        disabled={!editable}
                                        aria-label={`Title ${idx + 1}`}
                                        value={topic.title}
                                        onChange={(e) =>
                                            form.setData(
                                                'topics',
                                                form.data.topics.map((t, i) =>
                                                    i === idx
                                                        ? {
                                                              ...t,
                                                              title: e.target
                                                                  .value,
                                                          }
                                                        : t,
                                                ),
                                            )
                                        }
                                    />
                                </Field>
                                <Field>
                                    <FieldLabel>Details</FieldLabel>
                                    <Textarea
                                        rows={2}
                                        disabled={!editable}
                                        aria-label={`Details ${idx + 1}`}
                                        value={topic.body}
                                        onChange={(e) =>
                                            form.setData(
                                                'topics',
                                                form.data.topics.map((t, i) =>
                                                    i === idx
                                                        ? {
                                                              ...t,
                                                              body: e.target
                                                                  .value,
                                                          }
                                                        : t,
                                                ),
                                            )
                                        }
                                    />
                                </Field>
                                <RowErrors
                                    errors={form.errors}
                                    row={`topics.${idx}`}
                                />
                                <div className="flex items-center justify-between">
                                    <label className="flex items-center gap-2 text-sm">
                                        <Switch
                                            disabled={!editable}
                                            checked={topic.active}
                                            onCheckedChange={(v) =>
                                                form.setData(
                                                    'topics',
                                                    form.data.topics.map(
                                                        (t, i) =>
                                                            i === idx
                                                                ? {
                                                                      ...t,
                                                                      active: v,
                                                                  }
                                                                : t,
                                                    ),
                                                )
                                            }
                                        />
                                        <span>Visible</span>
                                    </label>
                                    {editable && !topic.id && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                form.setData(
                                                    'topics',
                                                    form.data.topics.filter(
                                                        (_, i) => i !== idx,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            Remove
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))}
                        {editable && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    form.setData('topics', [
                                        ...form.data.topics,
                                        { title: '', body: '', active: true },
                                    ])
                                }
                            >
                                <Plus />
                                Add topic
                            </Button>
                        )}
                        <InputError message={form.errors.topics} />
                    </div>
                </FormSection>

                <FormSection title="Arrival & transport notes">
                    <div className="grid gap-4">
                        <Field>
                            <FieldLabel htmlFor="bw-directions">
                                Directions
                            </FieldLabel>
                            <Textarea
                                id="bw-directions"
                                rows={3}
                                disabled={!editable}
                                value={form.data.transport.directions}
                                onChange={(e) =>
                                    form.setData('transport', {
                                        ...form.data.transport,
                                        directions: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="bw-transit">
                                Nearest transit stop
                            </FieldLabel>
                            <Input
                                id="bw-transit"
                                disabled={!editable}
                                value={form.data.transport.nearest_transit_stop}
                                onChange={(e) =>
                                    form.setData('transport', {
                                        ...form.data.transport,
                                        nearest_transit_stop: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="bw-parking">
                                Parking notes
                            </FieldLabel>
                            <Textarea
                                id="bw-parking"
                                rows={2}
                                disabled={!editable}
                                value={form.data.transport.parking_notes}
                                onChange={(e) =>
                                    form.setData('transport', {
                                        ...form.data.transport,
                                        parking_notes: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="bw-transport-notes">
                                Other transport notes
                            </FieldLabel>
                            <Textarea
                                id="bw-transport-notes"
                                rows={2}
                                disabled={!editable}
                                value={form.data.transport.transport_notes}
                                onChange={(e) =>
                                    form.setData('transport', {
                                        ...form.data.transport,
                                        transport_notes: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <RowErrors errors={form.errors} row="transport" />
                        <div className="flex items-center justify-between">
                            <FieldLabel htmlFor="bw-transfer">
                                Offer airport transfer
                            </FieldLabel>
                            <Switch
                                id="bw-transfer"
                                disabled={!editable}
                                checked={
                                    form.data.transport.airport_transfer_offered
                                }
                                onCheckedChange={(v) =>
                                    form.setData('transport', {
                                        ...form.data.transport,
                                        airport_transfer_offered: v,
                                    })
                                }
                            />
                        </div>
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

/** Starts again from the saved rows when a save adds some, so the next save updates them instead of adding copies. */
export default function SettingsBookingWebsiteContent(props: Props) {
    const savedRows = [...props.faqs, ...props.topics].map((row) => row.id);

    return <BookingWebsiteContentForm key={savedRows.join()} {...props} />;
}
