import { Link } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';

type Props = {
    message: string;
};

export default function InvitationUnavailableNotice({ message }: Props) {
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
