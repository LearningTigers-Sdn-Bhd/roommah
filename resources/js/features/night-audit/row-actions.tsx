import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { mainAction } from '@/features/night-audit/row-action';
import { cn } from '@/lib/utils';

export type Choice = {
    key: string;
    label: string;
    icon: LucideIcon;
} & ({ onSelect: () => void } | { href: string });

/** A row's choices joined side by side. The first one given is the main one and sits furthest right. */
export function RowActions({ choices }: { choices: Choice[] }) {
    if (!choices.length) return null;

    return (
        <div
            role="group"
            className="flex [&>*]:rounded-none [&>*]:shadow-none [&>*+*]:-ml-px [&>*:first-child]:rounded-l-md [&>*:last-child]:rounded-r-md"
        >
            {[...choices].reverse().map((choice) => {
                const main = choice === choices[0];
                const content = (
                    <>
                        <choice.icon aria-hidden />
                        {choice.label}
                    </>
                );
                const props = {
                    size: 'sm' as const,
                    variant: main ? undefined : ('outline' as const),
                    className: cn(
                        'relative focus-visible:z-10',
                        main && mainAction,
                    ),
                };

                return 'href' in choice ? (
                    <Button key={choice.key} {...props} asChild>
                        <Link href={choice.href}>{content}</Link>
                    </Button>
                ) : (
                    <Button
                        key={choice.key}
                        {...props}
                        onClick={choice.onSelect}
                    >
                        {content}
                    </Button>
                );
            })}
        </div>
    );
}
