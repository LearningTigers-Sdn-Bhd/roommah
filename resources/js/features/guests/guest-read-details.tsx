import { Contact, MapPin, Tags, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import { DateText } from '@/components/app/date-text';
import { Badge } from '@/components/ui/badge';
import { SectionCard } from '@/features/guests/section-card';

function Values({ items }: { items: Record<string, ReactNode> }) {
    return (
        <dl className="grid gap-4 sm:grid-cols-2">
            {Object.entries(items).map(([label, value]) => (
                <div className="min-w-0" key={label}>
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="mt-1 font-medium wrap-anywhere">
                        {value || '—'}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** The Details tab for staff who may look but not edit. */
export function GuestReadDetails({
    guest,
}: {
    guest: App.Data.Guests.GuestData;
}) {
    return (
        <div className="grid items-start gap-4 text-sm xl:grid-cols-2">
            <div className="grid min-w-0 gap-4">
                <SectionCard
                    title="Contact"
                    description="How to reach the guest."
                    icon={Contact}
                >
                    <Values
                        items={{ Phone: guest.phone, Email: guest.email }}
                    />
                </SectionCard>
                <SectionCard
                    title="Personal"
                    description="Used for registration and messages."
                    icon={UserRound}
                >
                    <Values
                        items={{
                            Nationality: guest.nationalityName,
                            'Date of birth': guest.dateOfBirth && (
                                <DateText value={guest.dateOfBirth} />
                            ),
                            Gender: guest.genderLabel,
                            'Preferred language': guest.preferredLocaleLabel,
                        }}
                    />
                </SectionCard>
            </div>
            <div className="grid min-w-0 gap-4">
                <SectionCard
                    title="Address"
                    description="Home or billing address."
                    icon={MapPin}
                >
                    <Values
                        items={{
                            Street: [guest.addressLine1, guest.addressLine2]
                                .filter(Boolean)
                                .join(', '),
                            City: [guest.postalCode, guest.city]
                                .filter(Boolean)
                                .join(' '),
                            State: guest.state,
                            Country: guest.countryName,
                        }}
                    />
                </SectionCard>
                <SectionCard
                    title="Tags"
                    description="Short labels to find and group guests."
                    icon={Tags}
                    className="flex flex-wrap gap-1"
                >
                    {guest.tags.length
                        ? guest.tags.map((tag) => (
                              <Badge key={tag.id} variant="outline">
                                  {tag.name}
                              </Badge>
                          ))
                        : 'No tags'}
                </SectionCard>
            </div>
        </div>
    );
}
