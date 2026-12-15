import { Link } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useAuthFlash } from '@/features/auth/use-auth-flash';
import { login } from '@/routes';

type Props = {
    fallbackMessage: string;
};

export default function InvitationUnavailableNotice({
    fallbackMessage,
}: Props) {
    const flash = useAuthFlash();
    const message =
        flash?.type === 'error' && flash.message
            ? flash.message
            : fallbackMessage;

    return (
        <div className="space-y-6">
            <Alert variant="destructive">
                <AlertCircle className="size-4" />
                <AlertDescription>{message}</AlertDescription>
            </Alert>

            <Button asChild className="w-full">
                <Link href={login()}>Return to log in</Link>
            </Button>
        </div>
    );
}
