import { Link } from '@inertiajs/react';
import { Monitor, Moon, Sun } from 'lucide-react';
import AppLogoIcon from '@/components/app/app-logo-icon';
import { NavUser } from '@/components/app/nav-user';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';
import type { NavItem } from '@/types/navigation';
import type { StaffSection } from './sections';

// The rail is solid theme colour, so its states invert. Dark mode keeps the quiet sidebar
// colours: a theme's primary is very light there.
const inverted =
    'bg-sidebar-primary-foreground text-sidebar-primary dark:bg-sidebar-primary dark:text-sidebar-primary-foreground';

const button = (active: boolean) =>
    cn(
        'grid size-10 shrink-0 place-items-center rounded-lg outline-hidden focus-visible:ring-2 focus-visible:ring-sidebar-primary-foreground dark:focus-visible:ring-sidebar-ring',
        active
            ? inverted
            : 'hover:bg-sidebar-primary-foreground/15 dark:hover:bg-sidebar-accent',
    );

const themeIcons = { light: Sun, dark: Moon, system: Monitor };
const nextTheme = { light: 'dark', dark: 'system', system: 'light' } as const;

export function SectionRail({
    home,
    sections,
    shown,
    onPick,
}: {
    home: NavItem['href'];
    sections: StaffSection[];
    shown?: StaffSection['key'];
    onPick: (key: StaffSection['key']) => void;
}) {
    const { appearance, updateAppearance } = useAppearance();
    const ThemeIcon = themeIcons[appearance];

    return (
        <div className="flex w-(--sidebar-width-icon) shrink-0 flex-col items-center gap-2 overflow-y-auto bg-sidebar-primary pt-2 text-sidebar-primary-foreground dark:bg-transparent dark:text-sidebar-foreground">
            {/* A short line, level with the panel title's and the page header's. */}
            <div className="relative mb-1 grid h-14 w-full shrink-0 place-items-center after:absolute after:inset-x-3 after:bottom-0 after:h-px after:bg-sidebar-primary-foreground/25 dark:after:bg-sidebar-border">
                <Link
                    href={home}
                    aria-label="Property home"
                    className={cn(
                        'grid size-9 place-items-center rounded-xl outline-hidden focus-visible:ring-2 focus-visible:ring-sidebar-ring',
                        inverted,
                    )}
                >
                    <AppLogoIcon className="size-6" />
                </Link>
            </div>
            <ul aria-label="Sections" className="grid gap-1">
                {sections.map(({ key, title, label, icon: Icon }) => (
                    <li
                        key={key}
                        // Setup sits apart from the daily sections above it.
                        className={cn(
                            key === 'settings' &&
                                'mt-1 border-t border-sidebar-primary-foreground/25 pt-2 dark:border-sidebar-border',
                        )}
                    >
                        <button
                            type="button"
                            aria-label={title}
                            aria-pressed={key === shown}
                            className={cn(
                                button(key === shown),
                                'flex size-14 flex-col items-center justify-center gap-1 text-[11px] leading-none font-medium',
                            )}
                            onClick={() => onPick(key)}
                        >
                            <Icon aria-hidden className="size-5" />
                            {label}
                        </button>
                    </li>
                ))}
            </ul>
            <button
                type="button"
                aria-label={`Theme: ${appearance}. Change theme`}
                title={`Theme: ${appearance}`}
                className={cn(button(false), 'mt-auto')}
                onClick={() => updateAppearance(nextTheme[appearance])}
            >
                <ThemeIcon aria-hidden className="size-5" />
            </button>
            {/* Same height as the panel's footer, so both lines and both centres line up. */}
            <div className="relative grid h-16 w-full shrink-0 place-items-center before:absolute before:inset-x-3 before:top-0 before:h-px before:bg-sidebar-primary-foreground/25 dark:before:bg-sidebar-border">
                <NavUser compact />
            </div>
        </div>
    );
}
