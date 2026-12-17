import { router, usePage } from '@inertiajs/react';
import { Combobox } from '@/components/ui/combobox';
import { useInitials } from '@/hooks/use-initials';
import { dashboard as groupDashboard } from '@/routes/group';
import { dashboard } from '@/routes/property';

/** `card` shows the open property's name and ID, for the bottom of a sidebar. */
export function WorkspaceSwitcher({ card = false }: { card?: boolean }) {
    const { props } = usePage<{ group?: { id: number } }>();
    const { accessibleProperties, accessibleGroups, currentProperty, group } =
        props;
    const getInitials = useInitials();
    if (accessibleProperties.length === 0) return null;
    return (
        <Combobox
            label="Property"
            placeholder="Choose property"
            value={group ? `group:${group.id}` : currentProperty?.code}
            options={[
                ...accessibleGroups.map((item) => ({
                    value: `group:${item.id}`,
                    label: item.name,
                    group: 'All properties',
                })),
                ...accessibleProperties.map((property) => ({
                    value: property.code,
                    label: property.name + ' · ' + property.code,
                    group: 'Switch property',
                })),
            ]}
            onValueChange={(value) =>
                router.visit(
                    value.startsWith('group:')
                        ? groupDashboard(Number(value.slice(6)))
                        : dashboard(value),
                )
            }
            className={
                card
                    ? 'h-12 w-full gap-2.5 border-0 bg-sidebar-accent px-2 text-sidebar-accent-foreground shadow-none hover:bg-sidebar-accent/70 hover:text-sidebar-accent-foreground'
                    : undefined
            }
        >
            {card && currentProperty ? (
                <>
                    <span
                        aria-hidden
                        className="grid size-8 shrink-0 place-items-center rounded-md bg-sidebar-primary text-xs font-semibold text-sidebar-primary-foreground"
                    >
                        {getInitials(currentProperty.name)}
                    </span>
                    <span className="min-w-0 flex-1 text-left leading-tight">
                        <span className="block truncate font-semibold">
                            {currentProperty.name}
                        </span>
                        <span className="text-xs font-normal opacity-70">
                            ID {currentProperty.code}
                        </span>
                    </span>
                </>
            ) : undefined}
        </Combobox>
    );
}
