import { SelectBox } from '@/components/app/select-box';
import { useState } from 'react';
import {
    GripVertical,
    FileText,
    PanelsTopLeft,
    RectangleHorizontal,
    RectangleVertical,
    RotateCcw,
} from 'lucide-react';
import { useColumnDrag } from '@/features/reports/use-column-drag';
import { cn } from '@/lib/utils';
import { Hint } from '@/components/app/hint';
import { Checkbox } from '@/components/ui/checkbox';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { RowErrors } from '@/components/app/row-errors';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogFooter,
    DialogTitle,
    DialogDescription,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { Report } from '@/features/reports/types';
import { useReportFile } from '@/features/reports/use-report-file';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { destroy, preview, update } from '@/routes/reports/layout';
export function ReportLayout({
    columnScope = 'report',
    data,
    args,
}: {
    columnScope?: 'report' | 'spreadsheet';
    data: Report;
    args: { property: string; report: string };
}) {
    const [open, setOpen] = useState(false);
    const file = useReportFile();
    const form = useRefusableForm({
        orientation: data.layout.orientation,
        columns: data.layout.columns.map(({ key, visible, align }) => ({
            key,
            visible,
            align: String(align),
        })),
    });
    const columns = form.data.columns;
    const spreadsheetOnly = columnScope === 'spreadsheet';
    const visible = columns.filter((column) => column.visible).length;
    const busy = form.processing || file.busy;
    function changeColumn(
        index: number,
        change: Partial<(typeof columns)[number]>,
    ) {
        form.setData(
            'columns',
            columns.map((column, i) =>
                i === index ? { ...column, ...change } : column,
            ),
        );
    }
    const [announcement, setAnnouncement] = useState('');
    const drag = useColumnDrag((from, to) => {
        if (to < 0 || to >= columns.length || busy) return;
        const next = columns.slice();
        const [column] = next.splice(from, 1);
        next.splice(to, 0, column);
        form.setData('columns', next);
        const label = data.layout.columns.find(
            (item) => item.key === column.key,
        )!.label;
        setAnnouncement(
            label + ' moved to position ' + (to + 1) + ' of ' + columns.length,
        );
    });
    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!value) drag.cancel();
                if (!busy) setOpen(value);
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline">
                    <PanelsTopLeft aria-hidden />
                    Edit layout
                </Button>
            </DialogTrigger>
            <DialogContent
                onEscapeKeyDown={(event) => {
                    if (drag.active !== null) {
                        event.preventDefault();
                        drag.cancel();
                    }
                }}
                className="grid-rows-[auto_minmax(0,1fr)_auto] gap-4 overflow-hidden sm:max-w-xl"
            >
                <DialogHeader icon={<PanelsTopLeft />}>
                    <DialogTitle>{data.title} layout</DialogTitle>
                    <DialogDescription>
                        {spreadsheetOnly
                            ? 'Choose the PDF orientation and columns for CSV and Excel.'
                            : 'Choose the PDF orientation and arrange columns for this report and its exports.'}
                    </DialogDescription>
                </DialogHeader>
                <div
                    ref={drag.viewport}
                    className="-mx-1 grid content-start gap-4 overflow-y-auto px-1 py-1"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="text-sm font-medium">PDF orientation</h3>
                        <ToggleGroup
                            aria-label="PDF orientation"
                            variant="outline"
                            type="single"
                            value={form.data.orientation}
                            onValueChange={(value) => {
                                if (value) form.setData('orientation', value);
                            }}
                            disabled={busy}
                        >
                            {data.orientationOptions.map(({ value, label }) => {
                                const Icon =
                                    value === 'portrait'
                                        ? RectangleVertical
                                        : RectangleHorizontal;
                                return (
                                    <ToggleGroupItem
                                        key={value}
                                        value={value}
                                        className="cursor-pointer px-3 data-[state=on]:bg-primary/10 data-[state=on]:text-primary"
                                    >
                                        <Icon aria-hidden />
                                        {label}
                                    </ToggleGroupItem>
                                );
                            })}
                        </ToggleGroup>
                        <InputError
                            className="basis-full"
                            message={form.errors.orientation}
                        />
                    </div>
                    <section className="rounded-xl border">
                        <div className="flex items-center justify-between gap-2 rounded-t-xl border-b bg-muted/50 px-3 py-2.5">
                            <label className="flex cursor-pointer items-center gap-3 text-sm font-medium">
                                <Checkbox
                                    aria-label="Select all columns"
                                    checked={
                                        visible === 0
                                            ? false
                                            : visible === columns.length
                                              ? true
                                              : 'indeterminate'
                                    }
                                    disabled={busy}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'columns',
                                            columns.map((column) => ({
                                                ...column,
                                                visible: checked === true,
                                            })),
                                        )
                                    }
                                />
                                Select all
                            </label>
                            <span className="sr-only" role="status">
                                {announcement}
                            </span>
                            <span
                                className="text-xs text-muted-foreground tabular-nums"
                                aria-live="polite"
                            >
                                {visible} of {columns.length} selected
                            </span>
                        </div>
                        <ul
                            aria-label={
                                spreadsheetOnly
                                    ? 'Spreadsheet columns'
                                    : 'Report columns'
                            }
                            className="divide-y"
                        >
                            {columns.map((col, i) => {
                                const label = data.layout.columns.find(
                                    (c) => c.key === col.key,
                                )!.label;
                                return (
                                    <li
                                        key={col.key}
                                        className={cn(
                                            'flex flex-wrap items-center gap-2 px-3 py-1 text-sm',
                                            drag.active === i &&
                                                'relative z-10 rounded-lg bg-card shadow-md ring-1 ring-primary/50',
                                        )}
                                    >
                                        <label className="flex min-h-9 min-w-0 flex-1 cursor-pointer items-center gap-3 wrap-anywhere">
                                            <Checkbox
                                                checked={col.visible}
                                                disabled={busy}
                                                onCheckedChange={(checked) =>
                                                    changeColumn(i, {
                                                        visible:
                                                            checked === true,
                                                    })
                                                }
                                            />
                                            <span
                                                className={
                                                    col.visible
                                                        ? undefined
                                                        : 'text-muted-foreground'
                                                }
                                            >
                                                {label}
                                            </span>
                                        </label>
                                        {!spreadsheetOnly && (
                                            <SelectBox
                                                aria-label={
                                                    label + ' alignment'
                                                }
                                                disabled={busy}
                                                className="w-24"
                                                value={col.align}
                                                onChange={(event) =>
                                                    changeColumn(i, {
                                                        align: event.target
                                                            .value,
                                                    })
                                                }
                                            >
                                                {[
                                                    'left',
                                                    'center',
                                                    'right',
                                                ].map((a) => (
                                                    <option key={a} value={a}>
                                                        {a[0].toUpperCase() +
                                                            a.slice(1)}
                                                    </option>
                                                ))}
                                            </SelectBox>
                                        )}
                                        <Hint label="Drag to reorder or use the up and down keys">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                className="cursor-grab touch-none text-muted-foreground select-none active:cursor-grabbing"
                                                disabled={busy}
                                                aria-label={'Reorder ' + label}
                                                aria-keyshortcuts="ArrowUp ArrowDown"
                                                {...drag.handle(i)}
                                            >
                                                <GripVertical aria-hidden />
                                            </Button>
                                        </Hint>
                                        <RowErrors
                                            row={'columns.' + i}
                                            errors={form.errors}
                                        />
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                </div>
                <DialogFooter className="flex-row flex-wrap justify-end max-sm:gap-1 max-sm:[&>button]:px-2 max-sm:[&>button_svg]:hidden">
                    <InputError
                        role="alert"
                        className="w-full"
                        message={
                            visible === 0
                                ? 'Select at least one column to preview or save.'
                                : form.refusal ||
                                  form.errors.columns ||
                                  file.error
                        }
                    />
                    <ConfirmButton
                        variant="outline"
                        disabled={busy}
                        title="Reset layout?"
                        description="Remove the saved layout for this property."
                        confirmLabel="Reset"
                        onConfirm={() =>
                            form.send(destroy(args), () => {
                                form.reset();
                                setOpen(false);
                            })
                        }
                    >
                        <RotateCcw aria-hidden />
                        Reset
                    </ConfirmButton>
                    <Button
                        variant="outline"
                        disabled={busy || !visible}
                        onClick={() =>
                            file.download(
                                preview.url(args),
                                { ...data.filters, ...form.data },
                                data.report + '-preview.pdf',
                            )
                        }
                    >
                        <FileText aria-hidden />
                        Preview PDF
                    </Button>
                    <ConfirmButton
                        disabled={busy || !visible}
                        title="Save layout?"
                        description="This layout will apply to all staff at this property."
                        confirmLabel="Save"
                        onConfirm={() =>
                            form.send(update(args), () => setOpen(false))
                        }
                    >
                        Save layout
                    </ConfirmButton>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
