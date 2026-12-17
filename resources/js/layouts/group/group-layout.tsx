import { usePage } from '@inertiajs/react';
import { AppShell } from '@/components/app/app-shell';
import { WorkspaceSwitcher } from '@/components/app/workspace-switcher';
import { groupNav } from '@/layouts/group/nav';
import type { AppLayoutProps } from '@/types/ui';
export default function GroupLayout(layout: AppLayoutProps) {
    const { props } = usePage<{ group?: { id: number; name: string } }>();
    return (
        <AppShell
            {...layout}
            portal={props.group?.name ?? 'Property groups'}
            items={groupNav(props.group?.id)}
            header={<WorkspaceSwitcher />}
        />
    );
}
