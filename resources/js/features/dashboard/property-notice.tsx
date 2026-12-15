import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PropertyStatus } from '@/features/dashboard/property-status';
import { dashboard } from '@/routes';
import { show } from '@/routes/property/onboarding';

export function PropertyNotice({
    property,
    onboardingUrl,
    title,
    message,
}: {
    property: App.Data.Property.CurrentPropertyData;
    onboardingUrl?: string | null;
    title: string;
    message: string;
}) {
    return (
        <div className="mx-auto my-10 grid w-full max-w-xl gap-5 px-5 sm:my-20">
            <Head title={title} />
            <div className="flex flex-wrap items-center gap-3">
                <PropertyStatus status={property.status} />
                <span className="text-sm wrap-anywhere text-muted-foreground">
                    {property.name} · {property.code}
                </span>
            </div>
            <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
            <p className="text-muted-foreground">{message}</p>
            <div className="flex flex-wrap gap-3">
                {onboardingUrl && (
                    <Button asChild>
                        <Link href={show({ property: property.code })}>
                            View setup
                        </Link>
                    </Button>
                )}
                <Button asChild variant="outline">
                    <Link href={dashboard()}>All properties</Link>
                </Button>
            </div>
        </div>
    );
}
