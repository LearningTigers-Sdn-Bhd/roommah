import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';

export function AccountLink({ onNavy = false }: { onNavy?: boolean }) {
    const { auth } = usePage().props;
    return (
        <Button
            asChild
            variant={onNavy ? 'secondary' : 'default'}
            className="h-11 rounded-full has-[>svg]:px-5"
        >
            <Link href={auth.user ? dashboard() : login()}>
                {auth.user ? 'Dashboard' : 'Log in'}{' '}
                <ArrowUpRight aria-hidden />
            </Link>
        </Button>
    );
}
