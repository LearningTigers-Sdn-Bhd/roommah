import { Link } from '@inertiajs/react';
import { ArrowLeft, Mail } from 'lucide-react';
import type { ReactNode } from 'react';
import { DateText } from '@/components/app/date-text';
import { Button } from '@/components/ui/button';
import { MailStatus } from '@/features/admin/mail-status';
import { typeLabel } from '@/features/admin/mail-type';
import { SystemPage } from '@/features/admin/system-page';
import { index } from '@/routes/admin/mail-log';
import { show } from '@/routes/admin/properties';

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-1 py-3 text-sm @lg:grid-cols-[11rem_minmax(0,1fr)] @lg:gap-6">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="min-w-0 wrap-anywhere">{children}</dd>
        </div>
    );
}

const outcomes = {
    sent: 'Roommah sent the email. Delivery has yet to be confirmed.',
    delivered: 'The receiving mail server accepted the email.',
    bounced: 'The email was returned. Check the recipient address.',
    failed: 'The email could not be sent.',
    suppressed: 'The email provider blocked this send.',
    complained: 'The recipient reported this email as spam.',
};

export default function MailDetails({
    event,
}: {
    event: App.Data.Notifications.AdminMailEventData;
}) {
    const more = event.recipientCount - 1;

    return (
        <SystemPage
            title="Delivery details"
            parent={{ title: 'Mail log', href: index() }}
            description="Review who triggered this email and its delivery status."
            leading={
                <Button asChild variant="outline" size="icon">
                    <Link
                        href={index()}
                        aria-label="Back to mail log"
                        title="Back to mail log"
                    >
                        <ArrowLeft />
                    </Link>
                </Button>
            }
        >
            <article className="min-w-0 overflow-hidden rounded-xl border bg-card">
                <header className="flex items-center gap-3 border-b bg-muted/30 p-4 @lg:px-6">
                    <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary">
                        <Mail aria-hidden className="size-5" />
                    </span>
                    <h2 className="min-w-0 flex-1 text-base font-semibold wrap-anywhere">
                        <span className="sr-only">Subject: </span>
                        {event.subject || 'No subject'}
                    </h2>
                    <MailStatus event={event} />
                </header>
                <dl className="divide-y divide-border/50 px-4 py-1 @lg:px-6">
                    <Field label="Recipient">
                        {event.recipient}
                        {more > 0 && (
                            <span className="text-muted-foreground">
                                {' '}
                                (+{more} more)
                            </span>
                        )}
                    </Field>
                    <Field label="Sent (MYT)">
                        <DateText value={event.sentAt} />
                    </Field>
                    <Field label="Triggered by">
                        {event.actorName
                            ? `${event.actorName} · ${event.actorTypeLabel}`
                            : event.actorTypeLabel}
                    </Field>
                    <Field label="Property">
                        {event.propertyCode ? (
                            <Link
                                className="font-medium underline underline-offset-4"
                                href={show(event.propertyCode)}
                            >
                                {event.propertyName} · {event.propertyCode}
                            </Link>
                        ) : (
                            'Platform'
                        )}
                    </Field>
                    <Field label="Message type">
                        {typeLabel(event.notificationType)}
                        {event.notificationType &&
                            event.notificationType !==
                                typeLabel(event.notificationType) && (
                                <code className="ml-2 text-xs text-muted-foreground">
                                    {event.notificationType}
                                </code>
                            )}
                    </Field>
                    <Field label="Delivery">{outcomes[event.status]}</Field>
                    <Field label="Provider message ID">
                        {event.providerMessageId ? (
                            <code className="text-xs">
                                {event.providerMessageId}
                            </code>
                        ) : (
                            <span className="text-muted-foreground">
                                Not recorded
                            </span>
                        )}
                    </Field>
                    <Field label="Error">
                        {event.error ? (
                            <span className="text-destructive">
                                {event.error}
                            </span>
                        ) : (
                            <span className="text-muted-foreground">
                                None recorded
                            </span>
                        )}
                    </Field>
                </dl>
            </article>
        </SystemPage>
    );
}
