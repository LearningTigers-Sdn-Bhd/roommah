import { useSyncExternalStore } from 'react';
import type { PmsPaletteId } from '@/lib/pms-palettes';

export type Palette = PmsPaletteId | 'default';

const listeners = new Set<() => void>();
// Read at load so the first render already shows the saved choice.
let current: Palette =
    typeof window === 'undefined'
        ? 'default'
        : ((localStorage.getItem('palette') as Palette | null) ?? 'default');

const apply = (palette: Palette): void => {
    if (palette === 'default') {
        document.documentElement.removeAttribute('data-palette');
    } else {
        document.documentElement.setAttribute('data-palette', palette);
    }
};

const store = (palette: Palette): void => {
    localStorage.setItem('palette', palette);
    // The server reads this cookie to set data-palette on first paint, so there is no flash.
    document.cookie = `palette=${palette};path=/;max-age=${365 * 24 * 60 * 60};SameSite=Lax`;
};

export function initializePalette(): void {
    if (typeof window === 'undefined') {
        return;
    }

    apply(current);
}

export function usePalette() {
    const palette = useSyncExternalStore(
        (callback) => {
            listeners.add(callback);

            return () => listeners.delete(callback);
        },
        () => current,
        () => 'default' as Palette,
    );

    const updatePalette = (next: Palette): void => {
        current = next;
        store(next);
        apply(next);
        listeners.forEach((listener) => listener());
    };

    return { palette, updatePalette } as const;
}
