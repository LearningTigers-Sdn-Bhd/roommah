import {
    Globe,
    CalendarDays,
    MapPin,
    Mail,
    Phone,
    Building2,
    FileText,
    Fingerprint,
    type LucideIcon,
} from 'lucide-react';
import { ActivityTimeline } from './activity-timeline';
import type { OverviewProps } from './property-overview';
function Field({
    icon: Icon,
    label,
    value,
}: {
    icon: LucideIcon;
    label: string;
    value?: string | null;
}) {
    return (
        <div className="min-w-0">
            <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                <Icon className="size-3.5" />
                {label}
            </dt>
            <dd className="mt-1 wrap-anywhere">
                {value || (
                    <span className="text-muted-foreground">Not set</span>
                )}
            </dd>
        </div>
    );
}

export function PropertyDetails({
    property: p,
    overview: data,
    settings,
    licences,
    photos,
}: Pick<
    OverviewProps,
    'property' | 'overview' | 'settings' | 'licences' | 'photos'
>) {
    return (
        <div className="grid min-w-0 gap-5">
            <section>
                <h2 className="mb-2 text-base font-semibold">
                    Property details
                </h2>
                <div className="divide-y rounded-xl border bg-card">
                    <div className="grid gap-3 p-4 @2xl:grid-cols-[6rem_1fr]">
                        <h3 className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Profile
                        </h3>
                        <dl className="grid grid-cols-2 gap-3">
                            <Field
                                icon={Globe}
                                label="Country"
                                value={p.country_code}
                            />
                            <Field
                                icon={CalendarDays}
                                label="Business date"
                                value={new Intl.DateTimeFormat('en-GB', {
                                    dateStyle: 'medium',
                                    timeZone: 'UTC',
                                }).format(new Date(data.businessDate))}
                            />
                        </dl>
                    </div>
                    <div className="grid gap-3 p-4 @2xl:grid-cols-[6rem_1fr]">
                        <h3 className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Contact
                        </h3>
                        <dl className="grid gap-4 @lg:grid-cols-2">
                            <div className="col-span-full">
                                <Field
                                    icon={MapPin}
                                    label="Address"
                                    value={[
                                        p.address_line1,
                                        p.address_line2,
                                        p.city,
                                        p.state_code,
                                        p.postal_code,
                                        p.country_code,
                                    ]
                                        .filter(Boolean)
                                        .join(', ')}
                                />
                            </div>
                            <Field
                                icon={Mail}
                                label="Contact email"
                                value={p.contact_email}
                            />
                            <Field
                                icon={Phone}
                                label="Phone"
                                value={p.contact_phone}
                            />
                        </dl>
                    </div>
                    <div className="grid gap-3 p-4 @2xl:grid-cols-[6rem_1fr]">
                        <h3 className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            Legal
                        </h3>
                        <dl className="grid gap-4 @lg:grid-cols-2">
                            <Field
                                icon={Building2}
                                label="Legal name"
                                value={p.legal_name}
                            />
                            <Field
                                icon={FileText}
                                label="Registration number"
                                value={p.registration_number}
                            />
                            <Field
                                icon={Fingerprint}
                                label="Tax identification number"
                                value={p.tin}
                            />
                            <Field
                                icon={FileText}
                                label="Licences"
                                value={licences
                                    .map((l) => l.label + ' · ' + l.number)
                                    .join(', ')}
                            />
                        </dl>
                    </div>
                </div>
            </section>
            {photos.length > 0 && (
                <div className="pt-2">
                    <p className="mb-2 text-xs text-muted-foreground">
                        Photos ({photos.length})
                    </p>
                    <div className="grid grid-cols-3 gap-2">
                        {photos.slice(0, 6).map((photo) => (
                            <img
                                key={photo.id}
                                src={photo.url}
                                alt={photo.name}
                                className="aspect-video w-full rounded border object-cover"
                            />
                        ))}
                    </div>
                </div>
            )}
            <ActivityTimeline
                activity={data.activity}
                timeZone={settings?.time_zone ?? 'UTC'}
            />
        </div>
    );
}
