import { Link, router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/guests';

export type GuestFilterProps = {
    filters: {
        search: string;
        status: string;
        tag: string;
        contact: string;
        source: string;
        returning: string;
    };
    tags: App.Data.Guests.TagData[];
    contactOptions: EnumOption[];
    sources: EnumOption[];
    returningOptions: EnumOption[];
};

export function GuestFilters({
    property,
    filters,
    tags,
    contactOptions,
    sources,
    returningOptions,
}: GuestFilterProps & { property: string }) {
    const controls = [
        {
            key: 'tag',
            label: 'Tag',
            all: 'All tags',
            options: tags.map((tag) => ({
                value: String(tag.id),
                label: tag.name,
            })),
        },
        {
            key: 'source',
            label: 'Source',
            all: 'All sources',
            options: sources,
        },
        {
            key: 'returning',
            label: 'Stay history',
            all: 'Any stay count',
            options: returningOptions,
        },
        {
            key: 'contact',
            label: 'Contact details',
            all: 'Any contact',
            options: contactOptions,
        },
    ] as const;

    return (
        <>
            {controls
                .filter((control) => control.options.length > 0)
                .map(({ key, label, all, options }) => (
                    <EnumSelect
                        key={key}
                        aria-label={label}
                        className="w-full min-w-0 sm:w-auto sm:max-w-64"
                        options={[{ value: 'all', label: all }, ...options]}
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
            {[
                filters.search,
                filters.tag,
                filters.source,
                filters.returning,
                filters.contact,
            ].some(Boolean) && (
                <Button asChild variant="ghost" size="sm">
                    <Link
                        href={index(property, {
                            query: filters.status
                                ? { 'filter[status]': filters.status }
                                : {},
                        })}
                        preserveScroll
                    >
                        <X /> Reset filters
                    </Link>
                </Button>
            )}
        </>
    );
}
