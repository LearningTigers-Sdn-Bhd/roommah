import { Link } from '@inertiajs/react';
import { ShieldCheck, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { edit } from '@/routes/security';

const day = 24 * 60 * 60 * 1000;

export function TwoFactorReminder({
    userId,
    locked,
}: {
    userId: number;
    locked: boolean;
}) {
    const key = `admin:two-factor-reminder:${userId}`;
    const [until, setUntil] = useState(() =>
        typeof window === 'undefined' ? 0 : Number(localStorage.getItem(key)),
    );

    useEffect(() => {
        const sync = (event: StorageEvent) => {
            if (event.key === key || event.key === null)
                setUntil(Number(event.newValue));
        };
        window.addEventListener('storage', sync);
        return () => window.removeEventListener('storage', sync);
    }, [key]);

    useEffect(() => {
        if (!until) return;
        const timer = window.setTimeout(() => setUntil(0), until - Date.now());
        return () => clearTimeout(timer);
    }, [until]);

    if (!locked && until > 0) return null;

    function snooze() {
        const expires = Date.now() + day;
        localStorage.setItem(key, String(expires));
        setUntil(expires);
    }

    return (
        <div
            className="mt-3 flex flex-wrap items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-950 sm:mt-5 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100"
            role="status"
        >
            <span className="rounded-lg bg-amber-100 p-2 dark:bg-amber-900/60">
                <ShieldCheck className="size-5" aria-hidden />
            </span>
            <div className="min-w-48 flex-1 text-sm">
                <p className="font-medium">Protect your account</p>
                <p className="text-amber-800 dark:text-amber-200/80">
                    {locked
                        ? 'Your access is read-only until you turn on two-factor authentication.'
                        : 'Two-factor authentication keeps your account safe if your password is stolen.'}
                </p>
            </div>
            <div className="ml-auto flex items-center gap-2">
                <Button asChild size="sm">
                    <Link href={edit()}>Enable two-factor</Link>
                </Button>
                {!locked && (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-8 hover:bg-amber-200/50 hover:text-inherit dark:hover:bg-amber-900"
                                aria-label="Remind me tomorrow"
                                onClick={snooze}
                            >
                                <X />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>Remind me tomorrow</TooltipContent>
                    </Tooltip>
                )}
            </div>
        </div>
    );
}
