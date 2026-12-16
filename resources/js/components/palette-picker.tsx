import { Check } from 'lucide-react';
import { usePalette } from '@/hooks/use-palette';
import type { Palette } from '@/hooks/use-palette';
import { pmsPalettes } from '@/lib/pms-palettes';
import { cn } from '@/lib/utils';

const choices: { id: Palette; name: string; swatches: readonly string[] }[] = [
    {
        id: 'default',
        name: 'Default',
        swatches: ['#FFFFFF', '#E5E5E5', '#171717'],
    },
    ...Object.entries(pmsPalettes).map(([id, { name, swatches }]) => ({
        id: id as Palette,
        name,
        swatches,
    })),
];

export default function PalettePicker() {
    const { palette, updatePalette } = usePalette();

    return (
        <div
            role="radiogroup"
            aria-label="Theme colour"
            className="grid grid-cols-2 gap-3 sm:grid-cols-3"
        >
            {choices.map(({ id, name, swatches }) => {
                const selected = palette === id;

                return (
                    <button
                        key={id}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        onClick={() => updatePalette(id)}
                        className={cn(
                            'grid gap-2 rounded-lg border p-3 text-left text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            selected
                                ? 'border-primary bg-accent'
                                : 'hover:bg-muted',
                        )}
                    >
                        <span className="flex h-6 overflow-hidden rounded-md border">
                            {swatches.map((hex) => (
                                <span
                                    key={hex}
                                    aria-hidden
                                    className="flex-1"
                                    style={{ backgroundColor: hex }}
                                />
                            ))}
                        </span>
                        <span className="flex items-center justify-between gap-2 font-medium">
                            {name}
                            {selected && (
                                <Check
                                    aria-hidden
                                    className="size-4 text-primary"
                                />
                            )}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}
