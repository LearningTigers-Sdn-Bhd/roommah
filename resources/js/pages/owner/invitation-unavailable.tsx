import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { login } from '@/routes';

export default function OwnerInvitationUnavailable() {
    return (
        <AuthLayout
            title="Invitation unavailable"
            description="This owner invitation link has expired, been used or was revoked."
        >
            <Head title="Invitation unavailable" />
            <div className="grid gap-4 text-sm text-muted-foreground">
                <p>
                    Contact the property team to request a fresh invitation link
                    if you still need access.
                </p>
                <Button asChild>
                    <Link href={login()}>Go to sign in</Link>
                </Button>
            </div>
        </AuthLayout>
    );
}
