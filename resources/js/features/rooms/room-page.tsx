import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/app/page-header';
import { useRoomAccess } from '@/features/rooms/use-room-access';

export function RoomPage({
    title,
    description,
    actions,
    children,
}: {
    title: string;
    description: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
}) {
    const { locked } = useRoomAccess();
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 grid-cols-1 gap-6 px-4 py-6 sm:p-8">
            <Head title={title} />
            <PageHeader
                title={title}
                description={description}
                actions={actions}
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            {children}
        </div>
    );
}
