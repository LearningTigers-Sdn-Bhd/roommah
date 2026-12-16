import { usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useEffect } from 'react';
import { guestNav } from '@/layouts/guest/nav';
import type { AppLayoutProps } from '@/types/ui';
export default function GuestLayout({ children }: AppLayoutProps) {
    const { property, stay } = usePage<{
        property: App.Data.SelfCheckIn.GuestPropertyData;
        stay?: App.Data.SelfCheckIn.GuestStayData;
    }>().props;
    const [{ icon: Icon, title }] = guestNav(property.code, Boolean(stay));
    useEffect(() => {
        const restore = (event: PageTransitionEvent) => {
            if (event.persisted) location.reload();
        };
        window.addEventListener('pageshow', restore);
        return () => window.removeEventListener('pageshow', restore);
    }, []);
    return (
        <div className="min-h-dvh bg-muted/50 text-foreground">
            <div className="mx-auto grid w-full max-w-2xl min-w-0 grid-cols-1 gap-6 p-4 pb-12 wrap-anywhere sm:p-8">
                <header className="flex items-center gap-3 border-b pb-5">
                    {Icon && (
                        <span className="rounded-2xl bg-primary p-3 text-primary-foreground">
                            <Icon aria-hidden />
                        </span>
                    )}
                    <div>
                        <p className="text-xs font-medium tracking-widest text-muted-foreground uppercase">
                            {title}
                        </p>
                        <p className="text-lg font-semibold">{property.name}</p>
                    </div>
                </header>
                <main className="grid min-w-0 grid-cols-1 gap-5 text-sm [&_button]:min-h-11 [&_input]:text-base [&_input:not([type=checkbox])]:min-h-11 [&_select]:min-h-11">
                    {children}
                </main>
                <footer className="flex items-center justify-center gap-2 text-xs text-muted-foreground">
                    <ShieldCheck className="size-4" />
                    For your privacy, use your own device.
                </footer>
            </div>
        </div>
    );
}
