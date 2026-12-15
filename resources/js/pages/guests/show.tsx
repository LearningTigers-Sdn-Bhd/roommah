import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Can } from '@/components/app/can';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { GuestBadges } from '@/features/guests/guest-badges';
import { GuestDocuments } from '@/features/guests/guest-documents';
import { GuestNotes } from '@/features/guests/guest-notes';
import { GuestProfile } from '@/features/guests/guest-profile';
import { StayHistory, type StayPage } from '@/features/guests/stay-history';
import { usePermissions } from '@/hooks/use-permissions';
import { index, show } from '@/routes/guests';
import { index as documents } from '@/routes/guests/documents';
import { index as notes } from '@/routes/guests/notes';

type Props = { guest: App.Data.Guests.GuestData; canViewDocuments: boolean } & (
    | {
          tab: 'details';
          stayHistory: StayPage | null;
          duplicates: App.Data.Guests.GuestMatchData[];
      }
    | { tab: 'notes'; notes: App.Data.Guests.GuestNoteData[] }
    | {
          tab: 'documents';
          documents: App.Data.Guests.GuestIdentityDocumentData[];
      }
);

export default function Show(props: Props) {
    const { guest, tab, canViewDocuments } = props;
    const { currentProperty, propertyTimeZone } = usePage().props;
    const { can } = usePermissions();
    if (!currentProperty) return null;
    const property = currentProperty.code;
    const params = { property, guest: guest.id };
    const viewGuest = can('guests.view');
    const viewDocuments = canViewDocuments && can('guests.view-documents');
    const tabs = [
        { value: 'details', label: 'Details', route: show, allowed: viewGuest },
        { value: 'notes', label: 'Notes', route: notes, allowed: viewGuest },
        {
            value: 'documents',
            label: 'Documents',
            route: documents,
            allowed: viewDocuments,
        },
    ].filter((item) => item.allowed);
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 wrap-anywhere sm:p-8">
            <Head title={guest.fullName} />
            <PageHeader
                title={guest.fullName}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        Guest profile
                        <GuestBadges
                            isVip={guest.isVip}
                            isBlacklisted={!!guest.blacklistedAt}
                            isAnonymized={!!guest.anonymizedAt}
                        />
                    </span>
                }
                actions={
                    viewGuest && (
                        <Button asChild variant="outline">
                            <Link href={index(property)}>
                                <ArrowLeft /> All guests
                            </Link>
                        </Button>
                    )
                }
            />
            <Tabs
                value={tab}
                activationMode="manual"
                className="min-w-0 gap-5"
                onValueChange={(value) => {
                    const next = tabs.find((item) => item.value === value);
                    if (next)
                        router.visit(next.route(params), {
                            preserveState: true,
                            preserveScroll: true,
                        });
                }}
            >
                <TabsList aria-label="Guest profile">
                    {tabs.map((item) => (
                        <TabsTrigger key={item.value} value={item.value}>
                            {item.label}
                        </TabsTrigger>
                    ))}
                </TabsList>
                <TabsContent value={tab} className="min-w-0 space-y-6">
                    {props.tab === 'details' && viewGuest && (
                        <>
                            <GuestProfile
                                guest={guest}
                                property={property}
                                duplicates={props.duplicates}
                            />
                            {props.stayHistory && (
                                <Can permission="reservations.view">
                                    <StayHistory
                                        history={props.stayHistory}
                                        property={property}
                                        guest={guest.id}
                                    />
                                </Can>
                            )}
                        </>
                    )}
                    {props.tab === 'notes' && viewGuest && propertyTimeZone && (
                        <GuestNotes
                            notes={props.notes}
                            propertyTimeZone={propertyTimeZone}
                        />
                    )}
                    {props.tab === 'documents' && viewDocuments && (
                        <GuestDocuments
                            documents={props.documents}
                            property={property}
                            guest={guest.id}
                        />
                    )}
                </TabsContent>
            </Tabs>
        </div>
    );
}
