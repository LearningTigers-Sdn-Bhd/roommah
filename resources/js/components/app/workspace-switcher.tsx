import { router, usePage } from '@inertiajs/react';
import { Combobox } from '@/components/ui/combobox';
import { dashboard as groupDashboard } from '@/routes/group';
import { dashboard } from '@/routes/property';

export function WorkspaceSwitcher() {
    const { props } = usePage<{ group?: { id: number } }>();
    const { accessibleProperties, accessibleGroups, currentProperty, group } =
        props;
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
        />
    );
}
