import { cn } from '@/lib/utils';

// Drawn images, because Windows has no flag emoji. Each file loads only when its flag is shown.
const flags = import.meta.glob<string>(
    '/node_modules/country-flag-icons/3x2/*.svg',
    { eager: true, import: 'default', query: '?url&no-inline' },
);
const names = new Intl.DisplayNames(['en'], { type: 'region' });

/** Decorative beside a country name. Pass `labelled` where the flag stands alone. */
export function CountryFlag({
    code,
    labelled,
    className,
}: {
    code: string | null;
    labelled?: boolean;
    className?: string;
}) {
    const region = code?.trim().toUpperCase() ?? '';
    const src = flags[`/node_modules/country-flag-icons/3x2/${region}.svg`];
    if (!src) return null;
    const name = labelled ? names.of(region) : undefined;

    return (
        <img
            src={src}
            alt={name ?? ''}
            title={name}
            loading="lazy"
            className={cn('h-3 w-[1.125rem] shrink-0 rounded-[2px]', className)}
        />
    );
}
