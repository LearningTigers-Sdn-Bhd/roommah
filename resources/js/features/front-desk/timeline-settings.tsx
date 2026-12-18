import { router, usePage } from '@inertiajs/react';
import { EnumSelect, type EnumOption } from '@/components/app/enum-select';
import { useState } from 'react';
import {
    ArrowUpRight,
    ChevronsDownUp,
    ChevronsUpDown,
    PanelTop,
    PanelBottom,
    Rows2,
    Rows4,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetDescription,
    SheetFooter,
} from '@/components/ui/sheet';
import { calendar } from '@/routes/rates';
import { update } from '@/routes/settings/timeline';
import type { Props, TimelineView } from './use-timeline-view';
function Toggle({
    title,
    hint,
    value,
    change,
}: {
    title: string;
    hint: string;
    value: boolean;
    change: (value: boolean) => void;
}) {
    return (
        <label className="flex cursor-pointer items-center justify-between gap-4 py-3">
            <span className="grid gap-0.5">
                <span className="text-sm font-medium">{title}</span>
                <span className="text-xs leading-5 text-muted-foreground">
                    {hint}
                </span>
            </span>
            <Switch
                checked={value}
                onCheckedChange={change}
                aria-label={title}
            />
        </label>
    );
}
function RateOptions({ view, data }: { view: TimelineView; data: Props }) {
    const { currentProperty, supportAccess } = usePage().props;
    const code = currentProperty!.code;
    const { from, to } = data.window;
    return (
        <div>
            <Toggle
                title="Nightly rates"
                hint="Show prices for each room type."
                value={view.rates}
                change={view.setRates}
            />
            {view.rates && (
                <div className="mb-3 grid gap-3 rounded-lg border p-3">
                    <div className="flex items-center justify-between text-xs font-medium">
                        Rate plans for this visit
                        <button
                            className="text-primary hover:underline"
                            onClick={() => view.setSelected(null)}
                        >
                            Use default
                        </button>
                    </div>
                    {view.plans.map((p) => {
                        const checked = view.visible.includes(p.id);
                        return (
                            <label
                                key={p.id}
                                className="flex items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    checked={checked}
                                    disabled={
                                        checked && view.visible.length === 1
                                    }
                                    onCheckedChange={(on) =>
                                        view.setSelected(
                                            on
                                                ? [...view.visible, p.id]
                                                : view.visible.filter(
                                                      (id) => id !== p.id,
                                                  ),
                                        )
                                    }
                                />
                                {p.name}
                            </label>
                        );
                    })}
                    {data.permissions.can_edit_rates && !supportAccess && (
                        <Button variant="outline" size="sm" asChild>
                            <a
                                target="_blank"
                                rel="noopener noreferrer"
                                href={calendar.url(code, {
                                    query: { from, to },
                                })}
                            >
                                Edit in rate calendar
                                <ArrowUpRight />
                            </a>
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}

function Choice({
    label,
    options,
    value,
    change,
}: {
    label: string;
    options: EnumOption[];
    value: string;
    change: (value: string) => void;
}) {
    return (
        <div role="group" aria-label={label} className="grid gap-2">
            <span className="text-sm font-medium">{label}</span>
            <div className="flex gap-1 rounded-lg bg-muted p-1">
                {options.map((o) => {
                    const Icon =
                        o.value === 'top'
                            ? PanelTop
                            : o.value === 'bottom'
                              ? PanelBottom
                              : o.value === 'compact'
                                ? Rows4
                                : Rows2;
                    return (
                        <Button
                            key={o.value}
                            type="button"
                            variant="ghost"
                            size="sm"
                            aria-pressed={value === o.value}
                            onClick={() => change(o.value)}
                            className="flex-1 aria-pressed:bg-card aria-pressed:shadow-xs"
                        >
                            <Icon />
                            {o.label}
                        </Button>
                    );
                })}
            </div>
        </div>
    );
}

export function Settings({
    data,
    view,
    groups,
    close,
}: {
    data: Props;
    view: TimelineView;
    groups: string[];
    close: () => void;
}) {
    const { currentProperty, propertyFeatures, supportAccess } =
        usePage().props;
    const code = currentProperty!.code;
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const manage =
        data.permissions.can_manage_timeline_settings && !supportAccess;
    const defaults = data.timelineSettings;
    function save<K extends keyof Props['timelineSettings']>(
        field: K,
        value: Props['timelineSettings'][K],
    ) {
        if (!manage || saving || defaults[field] === value) return;
        const next = { ...defaults, [field]: value };
        setError('');
        setSaving(true);
        function failed() {
            setError(
                'The property setting could not be saved. Check your connection and try again.',
            );
            return false;
        }
        router
            .optimistic<Pick<Props, 'timelineSettings'>>(() => ({
                timelineSettings: next,
            }))
            .put(update.url(code), next, {
                only: ['timelineSettings'],
                preserveState: true,
                preserveScroll: true,
                onSuccess: () => {
                    if (field === 'default_rate_plan_id')
                        view.setSelected(null);
                },
                onError: (errors) => setError(Object.values(errors).join(' ')),
                onNetworkError: failed,
                onHttpException: failed,
                onFinish: () => setSaving(false),
            });
    }
    function dismiss() {
        if (!saving) close();
    }
    return (
        <Sheet
            open
            onOpenChange={(open) => {
                if (!open) dismiss();
            }}
        >
            <SheetContent className="w-full gap-0 sm:max-w-[420px]">
                <SheetHeader className="border-b px-5 py-5">
                    <SheetTitle>Timeline settings</SheetTitle>
                    <SheetDescription>
                        Display preferences are remembered on this browser.
                    </SheetDescription>
                </SheetHeader>
                <div className="min-h-0 flex-1 overflow-y-auto px-5 py-5">
                    <Choice
                        label="Layout"
                        value={view.compact ? 'compact' : 'normal'}
                        change={(v) => view.setCompact(v === 'compact')}
                        options={[
                            { value: 'normal', label: 'Normal' },
                            { value: 'compact', label: 'Compact' },
                        ]}
                    />
                    <div className="mt-3 divide-y">
                        <Toggle
                            title="Room status"
                            hint="Show housekeeping and do not disturb."
                            value={view.status}
                            change={view.setStatus}
                        />
                        {view.plans.length > 0 && (
                            <RateOptions view={view} data={data} />
                        )}
                        {propertyFeatures?.facilities &&
                            data.permissions.can_view_reservations && (
                                <Toggle
                                    title="Facilities"
                                    hint="Include the facilities section below rooms."
                                    value={view.facilities}
                                    change={view.setFacilities}
                                />
                            )}
                    </div>
                    <div className="mt-2 flex gap-2">
                        <Button
                            variant="outline"
                            className="flex-1"
                            disabled={!groups.length}
                            onClick={() => view.setFolds(groups)}
                        >
                            <ChevronsDownUp />
                            Collapse rooms
                        </Button>
                        <Button
                            variant="outline"
                            className="flex-1"
                            disabled={!view.folds.length}
                            onClick={() => view.setFolds([])}
                        >
                            <ChevronsUpDown />
                            Expand rooms
                        </Button>
                    </div>
                    {manage && (
                        <section className="mt-6 grid gap-4 border-t pt-5">
                            <div>
                                <h3 className="font-semibold">
                                    Property defaults
                                </h3>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Changes save automatically for everyone at
                                    this property.
                                </p>
                            </div>
                            <fieldset
                                disabled={saving}
                                className="grid min-w-0 gap-4"
                            >
                                <Choice
                                    label="Occupancy position"
                                    value={defaults.occupancy_position}
                                    options={data.occupancyPositionOptions}
                                    change={(v) =>
                                        save('occupancy_position', v)
                                    }
                                />
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Occupancy rows
                                    <EnumSelect
                                        value={defaults.occupancy_rows}
                                        options={data.occupancyRowsOptions}
                                        onValueChange={(v) =>
                                            save('occupancy_rows', v)
                                        }
                                    />
                                </label>
                                {view.plans.length > 0 && (
                                    <label className="grid gap-1.5 text-sm font-medium">
                                        Default rate plan
                                        <EnumSelect
                                            value={String(
                                                defaults.default_rate_plan_id ??
                                                    'all',
                                            )}
                                            options={[
                                                {
                                                    value: 'all',
                                                    label: 'All plans',
                                                },
                                                ...view.plans.map((p) => ({
                                                    label: p.name,
                                                    value: String(p.id),
                                                })),
                                            ]}
                                            onValueChange={(v) =>
                                                save(
                                                    'default_rate_plan_id',
                                                    v === 'all'
                                                        ? null
                                                        : Number(v),
                                                )
                                            }
                                        />
                                    </label>
                                )}
                            </fieldset>
                        </section>
                    )}
                </div>
                <SheetFooter className="border-t px-5">
                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}
                    <Button onClick={dismiss} disabled={saving}>
                        {saving ? 'Saving…' : 'Done'}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
