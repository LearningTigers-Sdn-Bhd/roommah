import type { Page } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { Ban, ShieldCheck, Star, StarOff, UserX, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { ConfirmDialog } from '@/features/guests/confirm-dialog';
import bulk from '@/routes/guests/bulk';

type Action = App.Enums.Guests.GuestBulkAction;

const actions = {
    'mark-vip': { route: bulk.markVip, icon: Star },
    'unmark-vip': { route: bulk.unmarkVip, icon: StarOff },
    blacklist: { route: bulk.blacklist, icon: Ban },
    unblacklist: { route: bulk.unblacklist, icon: ShieldCheck },
    anonymize: { route: bulk.anonymize, icon: UserX },
} satisfies Record<Action, unknown>;

export function GuestBulkBar({
    property,
    ids,
    options,
    onClear,
    onDone,
}: {
    property: string;
    ids: number[];
    options: { value: Action; label: string }[];
    onClear: () => void;
    /** The guests the server skipped stay selected. */
    onDone: (skipped: number[]) => void;
}) {
    const [asking, setAsking] = useState<Action | null>(null);
    const [busy, setBusy] = useState(false);
    const count = ids.length + (ids.length === 1 ? ' guest' : ' guests');

    const done = (page: Page) =>
        onDone((page.flash.guestBulkSkipped as number[] | undefined) ?? []);

    function run(action: Action) {
        if (action !== 'mark-vip' && action !== 'unmark-vip') {
            setAsking(action);
            return;
        }
        router.visit(actions[action].route(property), {
            data: { guest_ids: ids },
            preserveScroll: true,
            onStart: () => setBusy(true),
            onSuccess: done,
            onFinish: () => setBusy(false),
        });
    }

    return (
        <>
            {ids.length > 0 && (
                <div
                    role="region"
                    aria-label="Actions for selected guests"
                    className="sticky bottom-4 z-10 mx-auto flex w-fit max-w-full flex-wrap items-center justify-center gap-1 rounded-2xl border bg-secondary p-2 text-secondary-foreground shadow-xl"
                >
                    <p
                        className="flex items-center gap-2 pr-1 pl-2 text-sm font-medium"
                        aria-live="polite"
                    >
                        <span
                            aria-hidden
                            className="grid h-6 min-w-6 place-items-center rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground tabular-nums"
                        >
                            {ids.length}
                        </span>
                        <span className="sr-only">{count} </span>
                        selected
                    </p>
                    <Button
                        size="icon"
                        variant="ghost"
                        aria-label="Clear selection"
                        className="size-8 rounded-full hover:bg-background hover:text-foreground"
                        onClick={onClear}
                    >
                        <X />
                    </Button>
                    <span
                        aria-hidden
                        className="mx-1 hidden h-6 w-px bg-foreground/20 sm:block"
                    />
                    {options.map(({ value, label }) => {
                        const Icon = actions[value].icon;
                        return (
                            <Button
                                key={value}
                                size="sm"
                                variant={
                                    value === 'anonymize'
                                        ? 'destructive'
                                        : 'ghost'
                                }
                                className={
                                    value === 'anonymize'
                                        ? 'ml-1'
                                        : 'hover:bg-background hover:text-foreground'
                                }
                                disabled={busy}
                                onClick={() => run(value)}
                            >
                                <Icon /> {label}
                            </Button>
                        );
                    })}
                </div>
            )}
            {asking && (
                <ConfirmDialog
                    open
                    onClose={() => setAsking(null)}
                    onDone={done}
                    data={{ guest_ids: ids }}
                    route={actions[asking].route(property)}
                    reason={asking === 'blacklist'}
                    typed={asking === 'anonymize'}
                    destructive={asking !== 'unblacklist'}
                    title={
                        asking === 'blacklist'
                            ? 'Blacklist ' + count + '?'
                            : asking === 'unblacklist'
                              ? 'Remove ' + count + ' from the blacklist?'
                              : 'Archive ' + count + '?'
                    }
                    description={
                        asking === 'blacklist'
                            ? 'The same reason applies to each guest. Guests already blacklisted keep their reason.'
                            : asking === 'unblacklist'
                              ? 'Their reasons are cleared. Each change stays in the activity log.'
                              : 'Personal details, notes and ID documents are deleted for good. Stays and payments are kept. Guests in house or with a balance are skipped. This cannot be undone.'
                    }
                    confirm={
                        options.find((item) => item.value === asking)?.label ??
                        'Confirm'
                    }
                />
            )}
        </>
    );
}
