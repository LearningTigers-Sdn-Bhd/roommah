import { Chat } from '@/features/self-check-in/chat';
import { Head } from '@inertiajs/react';
import { AccessForm } from '@/features/self-check-in/access-form';
import { WalkIn } from '@/features/self-check-in/walk-in';
export default function Entry({
    aiAssistant,
    property,
    walkIn,
}: {
    aiAssistant: boolean;
    property: App.Data.SelfCheckIn.GuestPropertyData;
    walkIn: boolean;
}) {
    return (
        <>
            <Head title="Welcome" />
            <div>
                <h1 className="text-3xl font-semibold tracking-tight">
                    Welcome
                </h1>
                <p className="mt-2 text-muted-foreground">
                    Find your booking to get ready for arrival or manage your
                    stay.
                </p>
            </div>
            <AccessForm property={property.code} />
            {walkIn && <WalkIn property={property.code} />}
            {aiAssistant && <Chat property={property.code} inStay={false} />}
        </>
    );
}
