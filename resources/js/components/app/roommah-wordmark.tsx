import { Link } from '@inertiajs/react';
import { home } from '@/routes';

export function RoommahWordmark() {
    return (
        <Link
            href={home()}
            aria-label="Roommah home"
            className="inline-flex w-fit items-center gap-2 text-2xl font-semibold tracking-[-0.055em]"
        >
            <svg
                aria-hidden="true"
                viewBox="0 0 40 44"
                className="w-9"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.4"
                strokeLinecap="round"
            >
                <path d="M4 34V19a16 16 0 0 1 32 0v15M10 29V19a10 10 0 0 1 20 0v10" />
                <circle
                    cx="20"
                    cy="21"
                    r="5"
                    fill="var(--color-horizon-sand)"
                    stroke="none"
                />
                <path d="M4 34q8-5 16-1t16 1M8 39q6-3 12 0t12 0" />
            </svg>
            Roommah
        </Link>
    );
}
