import { Chat } from '@/features/self-check-in/chat';
import { Head } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { Arrival } from '@/features/self-check-in/arrival';
import { Registration } from '@/features/self-check-in/registration';
import { StayBill } from '@/features/self-check-in/stay-bill';
import { StayServices } from '@/features/self-check-in/stay-services';
import { DoorPin } from '@/features/self-check-in/door-pin';
import { Departure } from '@/features/self-check-in/departure';
export default function Stay({
    aiAssistant,
    property: { code },
    stay,
    checkedIn,
    doorLocks,
}: {
    aiAssistant: boolean;
    property: App.Data.SelfCheckIn.GuestPropertyData;
    stay: App.Data.SelfCheckIn.GuestStayData;
    checkedIn: boolean;
    doorLocks: boolean;
}) {
    return (
        <>
            <Head title="My stay" />
            <div>
                <h1 className="text-3xl font-semibold tracking-tight">
                    {checkedIn ? 'Enjoy your stay' : 'Before you arrive'}
                </h1>
                <p className="mt-2 text-muted-foreground">
                    <DateText value={stay.arrivalDate} /> –{' '}
                    <DateText value={stay.departureDate} />
                </p>
            </div>
            {checkedIn && doorLocks && <DoorPin property={code} />}
            {!checkedIn && <Registration property={code} />}
            {!checkedIn && <Arrival property={code} />}
            {checkedIn && <StayServices property={code} />}
            <StayBill property={code} checkedIn={checkedIn} />
            {checkedIn && <Departure property={code} />}
            {aiAssistant && <Chat property={code} inStay={true} />}
        </>
    );
}
