import { Link, router } from '@inertiajs/react';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/guests';

export type GuestFilterProps = {
    filters: { search: string; status: string; tag: string; contact: string };
    statuses: EnumOption[];
    tags: App.Data.Guests.TagData[];
    contactOptions: EnumOption[];
};

export function GuestFilters({
    property,
    filters,
    statuses,
    tags,
    contactOptions,
}: GuestFilterProps & { property: string }) {
    const controls = [
        {
            key: 'status',
            label: 'Status',
            placeholder: 'Active directory',
            options: statuses,
        },
        {
            key: 'tag',
            label: 'Tag',
            placeholder: 'All tags',
            options: tags.map((tag) => ({
                value: String(tag.id),
                label: tag.name,
            })),
        },
        {
            key: 'contact',
            label: 'Contact details',
            placeholder: 'All contact details',
            options: contactOptions,
        },
    ] as const;
    return (
        <div className="flex flex-wrap items-center gap-2">
            {controls.map(({ key, label, placeholder, options }) => (
                <EnumSelect
                    key={key}
                    aria-label={label}
                    className="w-full min-w-0 sm:w-auto sm:max-w-64"
                    options={[{ value: 'all', label: placeholder }, ...options]}
                    value={filters[key] || 'all'}
                    onValueChange={(value) =>
                        router.visit(
                            index(property, {
                                mergeQuery: {
                                    ['filter[' + key + ']']:
                                        value === 'all' ? null : value,
                                    page: 1,
                                },
                            }),
                            { preserveScroll: true, preserveState: true },
                        )
                    }
                />
            ))}
            {Object.values(filters).some(Boolean) && (
                <Button asChild variant="ghost" size="sm">
                    <Link
                        href={index(property, {
                            mergeQuery: { filter: null, page: 1 },
                        })}
                        preserveScroll
                    >
                        Clear filters
                    </Link>
                </Button>
            )}
        </div>
    );
}
