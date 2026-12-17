import { Monitor, Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/hooks/use-appearance';

const icons = { light: Sun, dark: Moon, system: Monitor };

export function AppearanceMenu() {
    const { appearance, updateAppearance } = useAppearance();
    const Icon = icons[appearance];

    return (
        <div className="not-first:border-l not-first:pl-2 sm:not-first:pl-4">
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        aria-label={`Appearance: ${appearance}`}
                        className="h-10 capitalize max-lg:size-10"
                    >
                        <Icon />
                        <span className="hidden lg:inline">{appearance}</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuRadioGroup value={appearance}>
                        {(['light', 'dark', 'system'] as const).map((mode) => {
                            const ModeIcon = icons[mode];
                            return (
                                <DropdownMenuRadioItem
                                    key={mode}
                                    value={mode}
                                    onSelect={() => updateAppearance(mode)}
                                    className="capitalize"
                                >
                                    <ModeIcon /> {mode}
                                </DropdownMenuRadioItem>
                            );
                        })}
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}
