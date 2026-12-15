import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';

export default function PortalInvitationUnavailable() {
    setLayoutProps({
        title: 'Invitation unavailable',
        description:
            'This company portal invitation link has expired, been used or was declined.',
    });

    return (
        <>
            <Head title="Invitation unavailable" />
            <div className="grid gap-4 text-sm text-muted-foreground">
                <p>
                    Contact the property team to request a new invitation link.
                </p>
                <Button asChild>
                    <Link href={login()}>Go to sign in</Link>
                </Button>
            </div>
        </>
    );
}
