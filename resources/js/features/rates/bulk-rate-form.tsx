import { useEffect, useState } from 'react';
import { router, useForm, http } from '@inertiajs/react';
import { addMonths, subDays, format, parseISO } from 'date-fns';
import {
    Dialog,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogContent,
    DialogFooter,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';

import { DateRangePicker } from '@/components/app/date-range-picker';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import {
    preview,
    updateOne,
    saveMany,
} from '@/actions/App/Http/Controllers/Rates/RateBulkController';
import {
    BulkPicker,
    BulkRestrictions,
    restrictions,
    type Rules,
} from './bulk-controls';
import { BulkPlanPrices, type BulkPlan } from './bulk-plan-prices';
import { BulkWeek } from './bulk-week';
import { BulkShortcuts } from './bulk-shortcuts';
import {
    stayProblem,
    toggleAdults,
    bulkChanges,
    columns,
    remapWeekend,
    week,
    type Draft,
    type Saved,
} from './bulk-changes';

type Props = {
    property: string;
    currency: string;
    decimals: number;
    today: string;
    from: string;
    to: string;
    weekend: number[];
    initialPlan: number;
    initialRoom: number;
    onClose: (saved?: boolean) => void;
};

export function BulkRateForm({
    property,
    currency,
    decimals,
    today,
    from: start,
    to: end,
    weekend,
    initialPlan,
    initialRoom,
    onClose,
}: Props) {
    const [from, setFrom] = useState(start);
    const [to, setTo] = useState(end);
    const [plans, setPlans] = useState<BulkPlan[]>([]);
    const [saved, setSaved] = useState<Saved>({});
    const [loaded, setLoaded] = useState('');
    const [failed, setFailed] = useState('');
    const [retry, setRetry] = useState(0);
    const [ids, setIds] = useState<number[] | null>(null);
    const [rooms, setRooms] = useState<number[] | null>(
        initialRoom ? [initialRoom] : null,
    );
    const [view, setView] = useState('split');
    const [split, setSplit] = useState(weekend);
    const [days, setDays] = useState(week);
    const [calculating, setCalculating] = useState(false);
    const [discard, setDiscard] = useState(false);
    const [amounts, setAmounts] = useState<Draft>({});
    const [rules, setRules] = useState<Rules>({});
    const form = useForm({});
    const range = from + '|' + to + '|' + retry;
    const ready = loaded === range;
    const needPlans = !plans.length;
    useEffect(() => {
        if (!from || !to || ready) return;
        const controller = new AbortController();
        http.getClient()
            .request({
                ...preview(property),
                headers: { Accept: 'application/json' },
                data: { from, to, mode: needPlans ? 'load' : 'saved' },
                signal: controller.signal,
            })
            .then((response) => {
                if (controller.signal.aborted) return;
                const data = JSON.parse(response.data) as {
                    plans?: BulkPlan[];
                    saved: Saved;
                };
                if (data.plans)
                    setPlans(data.plans.filter((p) => p.roomTypes.length));
                setSaved(data.saved);
                setLoaded(range);
            })
            .catch(() => {
                if (!controller.signal.aborted) setFailed(range);
            });
        return () => controller.abort();
    }, [from, to, property, range, needPlans, ready]);
    const first =
        plans.find((p) => p.id === initialPlan) ??
        plans.find((p) => p.roomTypes.some((r) => r.id === initialRoom)) ??
        plans[0];
    const chosen = ids ?? (first ? [first.id] : []);
    const active = plans.filter((p) => chosen.includes(p.id));
    const options = [
        ...new Map(
            active.flatMap((p) => p.roomTypes.map((r) => [r.id, r] as const)),
        ).values(),
    ];
    const roomIds = rooms ?? options.map((r) => r.id);
    const selected = active
        .map((p) => ({
            ...p,
            roomTypes: p.roomTypes.filter((r) => roomIds.includes(r.id)),
        }))
        .filter((p) => p.roomTypes.length);
    const hourly = active.find((p) => p.pricingBasis === 'day_use');
    const groups = columns(view, split, days);
    const [expanded, setExpanded] = useState<string[]>([]);
    const problem = hourly ? null : stayProblem(rules);
    const changesToRules = restrictions(rules, !!hourly);
    const { changes, missingPrice } = bulkChanges(
        selected,
        amounts,
        days,
        !!Object.keys(changesToRules).length,
    );
    const pairCount = new Set(
        changes.flatMap((p) => p.room_types.map((r) => r.room_type_id)),
    ).size;
    const [viewError, setViewError] = useState('');
    function changeView(next: string) {
        const target = columns(next, split, days);
        const keys = Object.keys(amounts).filter((key) =>
            selected.some((p) =>
                p.roomTypes.some((r) =>
                    key.startsWith(p.id + '|' + r.id + ':'),
                ),
            ),
        );
        if (
            keys.some((key) =>
                target.some(
                    (group) =>
                        new Set(
                            group.map(
                                (d) => amounts[key.slice(0, -1) + d] ?? '',
                            ),
                        ).size > 1,
                ),
            )
        ) {
            setViewError(
                'Some prices differ within the new groups. Match them or clear them before grouping days.',
            );
            return;
        }
        setViewError('');
        setView(next);
    }
    const dirty =
        from !== start ||
        to !== end ||
        !!problem ||
        Object.values(amounts).some(Boolean) ||
        !!Object.keys(restrictions(rules, false)).length;
    const guard = useUnsavedChanges(dirty && !form.processing);
    function close() {
        if (!form.processing) {
            if (dirty) setDiscard(true);
            else onClose();
        }
    }
    function fill(draft: Draft) {
        setViewError('');
        form.clearErrors();
        setAmounts((prev) => ({ ...prev, ...draft }));
    }
    function dates(a: string, z: string) {
        setFrom(a);
        setTo(z);
    }
    function choose(id: number, on: boolean) {
        const day = plans.find((p) => p.id === id)?.pricingBasis === 'day_use';
        setIds(
            !on
                ? chosen.filter((i) => i !== id)
                : day || hourly
                  ? [id]
                  : [...chosen, id],
        );
    }
    const disabled =
        calculating ||
        !ready ||
        !!problem ||
        !!missingPrice ||
        !changes.length ||
        form.processing;
    function save() {
        if (disabled) return;
        form.transform(() => ({
            from,
            to,
            ...(hourly
                ? { room_types: changes[0].room_types }
                : { plans: changes }),
            ...(Object.keys(changesToRules).length
                ? { restrictions: changesToRules }
                : {}),
        }));
        form.submit(
            hourly
                ? updateOne({ property, ratePlan: hourly.id })
                : saveMany(property),
            {
                preserveScroll: true,
                onSuccess: () => {
                    router.flushByCacheTags(['rates']);
                    onClose(true);
                    if (guard.dialogOpen) guard.confirmDiscard();
                },
            },
        );
    }
    return (
        <Dialog
            open
            onOpenChange={(v) => {
                if (!v) close();
            }}
        >
            <DialogContent className="grid max-h-[92dvh] grid-rows-[auto_minmax(0,1fr)_auto] gap-0 overflow-hidden sm:max-w-5xl">
                <DialogHeader>
                    <DialogTitle>Bulk edit rates</DialogTitle>
                    <DialogDescription>
                        Review the draft before saving. Only selected plans and
                        rooms will change.
                    </DialogDescription>
                </DialogHeader>
                <div
                    inert={calculating || form.processing}
                    className="-mx-5 min-w-0 space-y-4 overflow-y-auto px-5 py-4 text-sm"
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <DateRangePicker
                            label="Bulk edit date range"
                            businessDate={today}
                            value={from ? { from, to: to || null } : null}
                            onValueChange={(v) =>
                                dates(v?.from ?? '', v?.to ?? '')
                            }
                        />
                        <span className="text-xs text-muted-foreground">
                            From today
                        </span>
                        {[1, 3, 6, 12].map((n) => (
                            <Button
                                key={n}
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    dates(
                                        today,
                                        format(
                                            subDays(
                                                addMonths(parseISO(today), n),
                                                1,
                                            ),
                                            'yyyy-MM-dd',
                                        ),
                                    )
                                }
                            >
                                {n} {n === 1 ? 'month' : 'months'}
                            </Button>
                        ))}
                    </div>
                    {!ready ? (
                        <p role="status">
                            {!to ? (
                                'Choose an end date.'
                            ) : failed === range ? (
                                <>
                                    Could not load prices. Check the date range
                                    (up to 731 days).{' '}
                                    <Button
                                        variant="outline"
                                        onClick={() => setRetry(retry + 1)}
                                    >
                                        Retry
                                    </Button>
                                </>
                            ) : (
                                'Loading prices…'
                            )}
                        </p>
                    ) : !plans.length ? (
                        <p>Link a room type to an active rate plan first.</p>
                    ) : (
                        <>
                            <div className="grid gap-2 sm:grid-cols-2">
                                <BulkPicker
                                    label="Rate plans"
                                    items={plans}
                                    ids={chosen}
                                    onToggle={choose}
                                />
                                <BulkPicker
                                    label="Room types"
                                    items={options}
                                    ids={roomIds}
                                    onToggle={(id, on) =>
                                        setRooms(
                                            on
                                                ? [...roomIds, id]
                                                : roomIds.filter(
                                                      (i) => i !== id,
                                                  ),
                                        )
                                    }
                                />
                            </div>
                            {hourly && (
                                <p>Day use is edited one plan at a time.</p>
                            )}
                            {!selected.length ? (
                                <p>Choose a plan and a linked room type.</p>
                            ) : (
                                <>
                                    {selected.some(
                                        (p) =>
                                            !p.derived &&
                                            p.pricingBasis !== 'package',
                                    ) && (
                                        <>
                                            <BulkWeek
                                                view={view}
                                                split={split}
                                                weekend={weekend}
                                                days={days}
                                                setView={changeView}
                                                setDays={setDays}
                                                setSplit={(next) => {
                                                    setAmounts(
                                                        remapWeekend(
                                                            amounts,
                                                            split,
                                                            next,
                                                            days,
                                                        ),
                                                    );
                                                    setSplit(next);
                                                }}
                                            />
                                            {viewError && (
                                                <p
                                                    role="alert"
                                                    className="text-destructive"
                                                >
                                                    {viewError}
                                                </p>
                                            )}
                                            {groups.length ? (
                                                <BulkShortcuts
                                                    everyDay={view === 'all'}
                                                    onBusy={setCalculating}
                                                    key={JSON.stringify([
                                                        view,
                                                        chosen,
                                                        roomIds,
                                                        groups,
                                                    ])}
                                                    plans={selected}
                                                    groups={groups}
                                                    property={property}
                                                    from={from}
                                                    to={to}
                                                    currency={currency}
                                                    decimals={decimals}
                                                    onFill={fill}
                                                />
                                            ) : (
                                                <p>
                                                    Select weekdays to edit
                                                    prices.
                                                </p>
                                            )}
                                            <p className="text-xs text-muted-foreground">
                                                Blank base prices stay
                                                unchanged. Entering a price
                                                replaces adult or hourly options
                                                for that day. Switch to each
                                                weekday to inspect mixed values.
                                            </p>
                                        </>
                                    )}
                                    {groups.length > 0 &&
                                        selected.map((plan) => (
                                            <BulkPlanPrices
                                                key={plan.id}
                                                plan={plan}
                                                expanded={expanded}
                                                onToggle={(id) => {
                                                    const open =
                                                        expanded.includes(id);
                                                    setExpanded(
                                                        open
                                                            ? expanded.filter(
                                                                  (i) =>
                                                                      i !== id,
                                                              )
                                                            : [...expanded, id],
                                                    );
                                                    setAmounts(
                                                        toggleAdults(
                                                            amounts,
                                                            id,
                                                            plan.pricingBasis,
                                                            open,
                                                        ),
                                                    );
                                                    form.clearErrors();
                                                }}
                                                groups={groups}
                                                currency={currency}
                                                decimals={decimals}
                                                amounts={amounts}
                                                saved={saved}
                                                onFill={fill}
                                            />
                                        ))}
                                    <BulkRestrictions
                                        hourly={!!hourly}
                                        rules={rules}
                                        onChange={(next) => {
                                            form.clearErrors();
                                            setRules(next);
                                        }}
                                    />
                                </>
                            )}
                        </>
                    )}
                </div>
                <DialogFooter className="flex-row flex-wrap items-center max-sm:justify-end max-sm:py-2">
                    {missingPrice || Object.keys(form.errors).length > 0 ? (
                        <p
                            role="alert"
                            className="mr-auto text-sm text-destructive"
                        >
                            {missingPrice ||
                                String(Object.values(form.errors)[0])}
                        </p>
                    ) : (
                        <span className="mr-auto text-xs text-muted-foreground">
                            {changes.length}{' '}
                            {changes.length === 1 ? 'plan' : 'plans'} ·{' '}
                            {pairCount}{' '}
                            {pairCount === 1 ? 'room type' : 'room types'}{' '}
                            across plans
                        </span>
                    )}
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        onClick={close}
                    >
                        Cancel
                    </Button>
                    <Button disabled={disabled} onClick={save}>
                        {form.processing ? 'Saving…' : 'Save changes'}
                    </Button>
                </DialogFooter>
            </DialogContent>
            <UnsavedChangesDialog
                onSave={save}
                saveDisabled={disabled}
                open={discard || guard.dialogOpen}
                onOpenChange={(v) => {
                    setDiscard(v);
                    guard.setDialogOpen(v);
                }}
                onDiscard={
                    guard.dialogOpen ? guard.confirmDiscard : () => onClose()
                }
            />
        </Dialog>
    );
}
