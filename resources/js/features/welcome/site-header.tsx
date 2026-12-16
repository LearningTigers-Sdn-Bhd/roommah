import { Menu, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { RoommahWordmark } from '@/components/app/roommah-wordmark';
import { AccountLink } from './account-link';

const sections = [
    ['Overview', 'overview'],
    ['Properties', 'properties'],
    ['Features', 'features'],
    ['Channels', 'channels'],
    ['FAQ', 'faq'],
];

export function SiteHeader() {
    const [open, setOpen] = useState(false);
    const toggle = useRef<HTMLButtonElement>(null);
    return (
        <header
            className="border-b border-primary/15 text-primary"
            onKeyDown={(event) => {
                if (event.key === 'Escape' && open) {
                    setOpen(false);
                    toggle.current?.focus();
                }
            }}
        >
            <a href="#overview" className="sr-only focus:not-sr-only focus:p-3">
                Skip to content
            </a>
            <div className="horizon-wrap flex flex-wrap items-center gap-2 py-4 lg:py-5">
                <RoommahWordmark />
                <div className="ml-auto flex items-center gap-2 md:order-last md:ml-0">
                    <AccountLink />
                    <button
                        ref={toggle}
                        type="button"
                        aria-controls="sections"
                        aria-expanded={open}
                        aria-label={open ? 'Close menu' : 'Open menu'}
                        className="grid size-11 place-items-center md:hidden"
                        onClick={() => setOpen(!open)}
                    >
                        {open ? <X /> : <Menu />}
                    </button>
                </div>
                <nav
                    id="sections"
                    aria-label="Main"
                    className={`mx-auto w-full flex-col text-sm font-medium md:flex md:w-auto md:flex-row md:gap-5 lg:gap-10 ${open ? 'flex' : 'hidden'}`}
                >
                    {sections.map(([label, id]) => (
                        <a
                            key={id}
                            href={'#' + id}
                            onClick={() => setOpen(false)}
                            className="py-3 hover:underline hover:underline-offset-8"
                        >
                            {label}
                        </a>
                    ))}
                </nav>
            </div>
        </header>
    );
}
