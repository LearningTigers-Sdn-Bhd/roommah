import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    History,
    IdCard,
    StickyNote,
    UserRound,
} from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { SectionTabs } from '@/components/app/section-tabs';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import type { DocumentFormOptions } from '@/features/guests/document-dialog';
import {
    GuestDetailsForm,
    type GuestFormOptions,
} from '@/features/guests/guest-details-form';
import { GuestDocuments } from '@/features/guests/guest-documents';
import { GuestDuplicates } from '@/features/guests/guest-duplicates';
import { GuestNotes } from '@/features/guests/guest-notes';
import { GuestRail } from '@/features/guests/guest-rail';
import { GuestReadDetails } from '@/features/guests/guest-read-details';
import { GuestStays } from '@/features/guests/guest-stays';
import { usePermissions } from '@/hooks/use-permissions';
import { index, show } from '@/routes/guests';
import documentRoutes from '@/routes/guests/documents';
import notesRoutes from '@/routes/guests/notes';
import staysRoutes from '@/routes/guests/stays';

type Props = {
    guest: App.Data.Guests.GuestData;
    canViewDocuments: boolean;
    canMerge: boolean;
    staySummary: App.Data.Guests.GuestStaySummaryData | null;
} & (
    | {
          tab: 'details';
          formOptions: GuestFormOptions | null;
          documentFormOptions?: DocumentFormOptions | null;
          documents?: App.Data.Guests.GuestIdentityDocumentData[];
          duplicates: App.Data.Guests.GuestMatchData[];
      }
    | { tab: 'notes'; notes: App.Data.Guests.GuestNoteData[] }
    | { tab: 'stays'; stays: App.Data.Guests.GuestStayData[] | null }
    | {
          tab: 'documents';
          documents: App.Data.Guests.GuestIdentityDocumentData[];
          documentFormOptions: DocumentFormOptions | null;
          retentionDays: number | null;
      }
);

export default function Show(props: Props) {
    const { guest, tab, canViewDocuments, staySummary } = props;
    const { currentProperty, propertyTimeZone } = usePage().props;
    const { can } = usePermissions();
    if (!currentProperty) return null;
    const property = currentProperty.code;
    const params = { property, guest: guest.id };
    setLayoutProps({
        breadcrumbs: [{ title: guest.fullName, href: show(params) }],
    });
    const tabs = [
        {
            value: 'details',
            label: 'Details',
            icon: UserRound,
            href: show(params),
            allowed: true,
        },
        {
            value: 'notes',
            label: 'Notes',
            icon: StickyNote,
            href: notesRoutes.index(params),
            allowed: true,
        },
        {
            value: 'stays',
            label: 'Stays',
            icon: History,
            href: staysRoutes.index(params),
            allowed: can('reservations.view') && !guest.anonymizedAt,
        },
        {
            value: 'documents',
            label: 'ID documents',
            icon: IdCard,
            href: documentRoutes.index(params),
            allowed: canViewDocuments && !guest.anonymizedAt,
        },
    ]
        .filter((item) => item.allowed)
        .map(({ label, icon, href, value }) => ({
            label,
            icon,
            href,
            active: tab === value,
        }));

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-4 px-4 py-6 wrap-anywhere sm:p-8">
            <Head title={guest.fullName} />
            <Button
                asChild
                variant="outline"
                className="group w-fit rounded-full pl-1.5 shadow-xs"
            >
                <Link href={index(property)}>
                    <span className="grid size-6 place-items-center rounded-full bg-primary/10 text-primary transition-transform group-hover:-translate-x-0.5 motion-reduce:transition-none">
                        <ArrowLeft aria-hidden className="size-3.5" />
                    </span>
                    All guests
                </Link>
            </Button>
            <div className="grid min-w-0 gap-8 lg:grid-cols-[18rem_minmax(0,1fr)]">
                <GuestRail
                    property={property}
                    guest={guest}
                    summary={staySummary}
                />
                <div className="grid min-w-0 content-start gap-4">
                    {guest.blacklistedAt && (
                        <Alert variant="destructive">
                            <AlertTitle>
                                Blacklisted on{' '}
                                <DateText value={guest.blacklistedAt} />
                            </AlertTitle>
                            <AlertDescription className="whitespace-pre-wrap">
                                {guest.blacklistReason}
                            </AlertDescription>
                        </Alert>
                    )}
                    {guest.anonymizedAt && (
                        <Alert>
                            <AlertTitle>Archived</AlertTitle>
                            <AlertDescription>
                                Personal details were removed on{' '}
                                <DateText value={guest.anonymizedAt} />.
                                Financial history is kept.
                            </AlertDescription>
                        </Alert>
                    )}
                    <SectionTabs label="Guest profile" items={tabs} />
                    {props.tab === 'details' && (
                        <div className="grid min-w-0 gap-3">
                            <GuestDuplicates
                                property={property}
                                guest={guest}
                                duplicates={props.duplicates}
                                canMerge={props.canMerge}
                            />
                            {props.formOptions ? (
                                <GuestDetailsForm
                                    key={guest.id}
                                    property={property}
                                    guest={guest}
                                    options={props.formOptions}
                                    identity={
                                        canViewDocuments &&
                                        props.documentFormOptions
                                            ? {
                                                  types: props
                                                      .documentFormOptions
                                                      .types,
                                                  documents:
                                                      props.documents ?? [],
                                              }
                                            : null
                                    }
                                />
                            ) : (
                                !guest.anonymizedAt && (
                                    <GuestReadDetails guest={guest} />
                                )
                            )}
                        </div>
                    )}
                    {props.tab === 'notes' && (
                        <GuestNotes
                            property={property}
                            guest={guest.id}
                            notes={props.notes}
                            propertyTimeZone={propertyTimeZone!}
                            canAdd={can('guests.manage') && !guest.anonymizedAt}
                        />
                    )}
                    {props.tab === 'stays' && (
                        <GuestStays
                            property={property}
                            stays={props.stays ?? []}
                            summary={staySummary}
                        />
                    )}
                    {props.tab === 'documents' && (
                        <GuestDocuments
                            property={property}
                            guest={guest}
                            documents={props.documents}
                            formOptions={props.documentFormOptions}
                            retentionDays={props.retentionDays}
                        />
                    )}
                </div>
            </div>
        </div>
    );
}
