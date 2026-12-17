import {
    actions,
    PropertyManagement,
    type ManagementAction,
} from './property-management';
import { useState, useRef, useLayoutEffect } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Info,
    Store,
    SlidersHorizontal,
    Bot,
    Percent,
    Network,
    Users,
    UserRound,
    ChevronDown,
    Settings2,
} from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuTrigger,
    DropdownMenuItem,
    DropdownMenuContent,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { show as owner } from '@/routes/admin/properties/owner';
import { review } from '@/routes/admin/properties/go-live';
import { OfficeTabs } from '@/components/app/office-tabs';

import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import {
    commissions as propertyCommissions,
    show,
    staff,
    features,
    otaChecklist,
    chatApi,
    index as propertiesIndex,
} from '@/routes/admin/properties';
import { show as channelsShow } from '@/routes/admin/properties/channels';
const statusTone = (status: string) =>
    status === 'live'
        ? 'success'
        : status === 'suspended'
          ? 'danger'
          : status === 'pending_approval'
            ? 'warning'
            : 'neutral';

export type Navigation = {
    code: string;
    name: string;
    city: string | null;
    type: string | null;
    status: string;
    partnerId: number | null;
    partner: string | null;
    channels: boolean;
    chatApi: boolean;
    staffCount: number;
    wentLiveAt: string | null;
    suspendedAt: string | null;
    ownerAction: string | null;
};
export function PropertyHeader({
    tab,
    logo,
}: {
    tab: string;
    logo?: { url: string } | null;
}) {
    const { propertyNav: property, adminRequiresTwoFactor: locked } = usePage<{
        propertyNav: Navigation;
        adminRequiresTwoFactor: boolean;
    }>().props;
    const { code, partner, partnerId } = property;
    const url = usePage().url;
    const [manage, setManage] = useState<ManagementAction | null>(() =>
        new URL(url, 'http://localhost').searchParams.get('manage') ===
        'support'
            ? 'support'
            : null,
    );
    const trigger = useRef<HTMLButtonElement>(null);
    const options: ManagementAction[] = ['support', 'partner'];
    if (property.status !== 'live' && property.status !== 'suspended')
        options.push('live');
    options.push(property.status === 'suspended' ? 'reactivate' : 'suspend');
    const strip = useRef<HTMLDivElement>(null);
    useLayoutEffect(() => {
        const scroller = strip.current;
        const active = scroller?.querySelector<HTMLElement>(
            '[aria-current="page"]',
        );
        if (!scroller || !active) return;
        const center = () => {
            const start =
                active.getBoundingClientRect().left -
                scroller.getBoundingClientRect().left;
            scroller.scrollLeft +=
                start + (active.offsetWidth - scroller.clientWidth) / 2;
        };
        center();
        const observer = new ResizeObserver(center);
        observer.observe(scroller);
        return () => observer.disconnect();
    }, [tab, property.channels, property.chatApi]);
    const tabs = [
        { id: 'overview', label: 'Overview', icon: Info, href: show(code) },
        {
            id: 'staff',
            label: 'Staff',
            icon: Users,
            href: staff(code),
            count: property.staffCount,
        },
        {
            id: 'features',
            label: 'Features',
            icon: SlidersHorizontal,
            href: features(code),
        },
        {
            id: 'ota',
            label: 'OTA accounts',
            icon: Store,
            href: otaChecklist(code),
        },
        ...(property.channels
            ? [
                  {
                      id: 'channels',
                      label: 'Channels',
                      icon: Network,
                      href: channelsShow(code),
                  },
              ]
            : []),
        ...(!locked && property.chatApi
            ? [
                  {
                      id: 'assistant',
                      label: 'Chat API',
                      icon: Bot,
                      href: chatApi(code),
                  },
              ]
            : []),
        ...(!locked
            ? [
                  {
                      id: 'commissions',
                      label: 'Commissions',
                      icon: Percent,
                      href: propertyCommissions(code),
                  },
              ]
            : []),
    ];
    return (
        <>
            <Head
                title={
                    property.name +
                    ' · ' +
                    (tabs.find((t) => t.id === tab)?.label ??
                        (
                            {
                                owner: 'Owner invitation',
                                review: 'Go-live review',
                            } as Record<string, string>
                        )[tab] ??
                        'Status')
                }
            />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex min-w-0 items-center gap-3">
                    <Button variant="outline" size="icon" asChild>
                        <Link
                            href={propertiesIndex()}
                            aria-label="Back to properties"
                            title="Back to properties"
                        >
                            <ArrowLeft />
                        </Link>
                    </Button>
                    {logo && (
                        <img
                            src={logo.url}
                            alt=""
                            className="size-12 rounded-lg border object-contain"
                        />
                    )}
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-[22px] font-semibold tracking-tight wrap-anywhere">
                                {property.name}
                            </h1>
                            <StatusBadge tone={statusTone(property.status)}>
                                <span className="capitalize">
                                    {property.status.replaceAll('_', ' ')}
                                </span>
                            </StatusBadge>
                        </div>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {property.code} ·{' '}
                            <span className="capitalize">
                                {property.type?.replaceAll('_', ' ') ??
                                    'Property'}
                            </span>
                            {property.city && ' · ' + property.city}
                            {' · '}
                            {partnerId
                                ? (partner ?? 'Partner managed')
                                : 'Direct property'}
                        </p>
                    </div>
                </div>
                <div className="ml-auto flex flex-wrap justify-end gap-2">
                    {property.status === 'pending_approval' &&
                        tab !== 'review' &&
                        !locked && (
                            <Button asChild size="sm">
                                <Link href={review(code)}>Review go-live</Link>
                            </Button>
                        )}
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button ref={trigger}>
                                <Settings2 />
                                Manage
                                <ChevronDown />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-56">
                            {property.ownerAction && tab !== 'owner' && (
                                <DropdownMenuItem asChild>
                                    <Link href={owner(code)}>
                                        <UserRound />
                                        {property.ownerAction}
                                    </Link>
                                </DropdownMenuItem>
                            )}
                            {options.map((action) => {
                                const { icon: Icon, title } = actions[action];
                                return (
                                    <div key={action}>
                                        {(action === 'suspend' ||
                                            action === 'reactivate') && (
                                            <DropdownMenuSeparator />
                                        )}
                                        <DropdownMenuItem
                                            className={
                                                action === 'suspend'
                                                    ? 'text-destructive focus:text-destructive [&_svg]:text-destructive'
                                                    : undefined
                                            }
                                            onSelect={() => setManage(action)}
                                        >
                                            <Icon />
                                            {action === 'partner' && partnerId
                                                ? 'Change partner'
                                                : title}
                                        </DropdownMenuItem>
                                    </div>
                                );
                            })}
                        </DropdownMenuContent>
                    </DropdownMenu>
                    {manage && (
                        <PropertyManagement
                            key={code}
                            action={manage}
                            property={property}
                            locked={locked}
                            close={() => {
                                setManage(null);
                                requestAnimationFrame(() =>
                                    trigger.current?.focus(),
                                );
                            }}
                        />
                    )}
                </div>
            </header>
            <div
                ref={strip}
                className="mb-1 min-w-0 overflow-x-auto border-b @3xl:mb-2"
            >
                <OfficeTabs
                    label="Property sections"
                    className="min-w-max flex-nowrap gap-1 border-0 pb-0"
                    itemClassName="gap-2 rounded-none border-b-2 border-transparent bg-transparent px-3.5 py-3 font-medium whitespace-nowrap transition-colors focus-visible:ring-inset text-muted-foreground hover:bg-transparent hover:text-foreground aria-[current=page]:border-primary aria-[current=page]:text-primary"
                    items={tabs.map((item) => ({
                        label: item.label,
                        icon: item.icon,
                        count: 'count' in item ? item.count : undefined,
                        active: tab === item.id,
                        href: item.href,
                    }))}
                />
            </div>
        </>
    );
}
