import { Head, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { update } from '@/actions/App/Http/Controllers/Property/PropertyAmenityController';
import { EmptyState } from '@/components/app/empty-state';
import { FormSection } from '@/components/app/form-section';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { StatusBadge } from '@/components/app/status-badge';
import { Switch } from '@/components/ui/switch';
import { useSetupAccess } from '@/hooks/use-setup-access';

type AmenityItem = {
    id: number;
    name: string;
    category_id: number;
    category: string;
    active: boolean;
};

type Props = {
    amenities: {
        amenities: AmenityItem[];
        selected_ids: number[];
    };
};

export default function PropertySettingsAmenities({ amenities }: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const [pendingId, setPendingId] = useState<number | null>(null);
    const selectedSet = useMemo(
        () => new Set(amenities.selected_ids),
        [amenities.selected_ids],
    );

    const grouped = useMemo(() => {
        const map = new Map<string, AmenityItem[]>();
        for (const item of amenities.amenities) {
            const list = map.get(item.category) ?? [];
            list.push(item);
            map.set(item.category, list);
        }
        return Array.from(map.entries());
    }, [amenities.amenities]);

    function toggleAmenity(amenityId: number, active: boolean) {
        if (!editable) return;
        setPendingId(amenityId);
        router.put(
            update.url(propertyCode),
            { amenity_id: amenityId, active },
            {
                preserveScroll: true,
                onFinish: () => setPendingId(null),
            },
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Property amenities" />
            <PropertySettingsNav />
            <PageHeader
                title="Property amenities"
                description="Toggle amenities available at this property. Changes save immediately."
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            {grouped.length === 0 ? (
                <EmptyState title="No property amenities available" />
            ) : (
                <div className="grid gap-6">
                    {grouped.map(([category, items]) => (
                        <FormSection key={category} title={category}>
                            <div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                                {items.map((item) => {
                                    const checked = selectedSet.has(item.id);
                                    return (
                                        <div
                                            key={item.id}
                                            className="flex items-center justify-between gap-3 rounded-md border p-3"
                                        >
                                            <div className="min-w-0 space-y-0.5">
                                                <p className="text-sm font-medium">
                                                    {item.name}
                                                </p>
                                                {!item.active && (
                                                    <StatusBadge>
                                                        Retired
                                                    </StatusBadge>
                                                )}
                                            </div>
                                            <Switch
                                                disabled={
                                                    !editable ||
                                                    pendingId === item.id
                                                }
                                                checked={checked}
                                                aria-label={item.name}
                                                onCheckedChange={(v) =>
                                                    toggleAmenity(item.id, v)
                                                }
                                            />
                                        </div>
                                    );
                                })}
                            </div>
                        </FormSection>
                    ))}
                </div>
            )}
        </div>
    );
}
