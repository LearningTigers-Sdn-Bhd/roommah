import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { login } from '@/routes';

export default function PortalInvitationUnavailable() {
    return (
        <AuthLayout
            title="Invitation unavailable"
            description="This company portal invitation link has expired, been used or was declined."
        >
            <Head title="Invitation unavailable" />
            <div className="grid gap-4 text-sm text-muted-foreground">
                <p>
                    Contact the property team to request a new invitation link.
                </p>
                <Button asChild>
                    <Link href={login()}>Go to sign in</Link>
                </Button>
            </div>
        </AuthLayout>
    );
}
