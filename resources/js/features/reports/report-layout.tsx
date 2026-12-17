import { SelectBox } from '@/components/app/select-box';
import { useState } from 'react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { RowErrors } from '@/components/app/row-errors';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { Report } from '@/features/reports/types';
import { useReportFile } from '@/features/reports/use-report-file';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { destroy, preview, update } from '@/routes/reports/layout';
export function ReportLayout({
    data,
    args,
}: {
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
    const busy = form.processing || file.busy;
    function move(index: number, delta: number) {
        const next = columns.slice();
        next.splice(index + delta, 0, ...next.splice(index, 1));
        form.setData('columns', next);
    }
    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!busy) setOpen(value);
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline">Edit layout</Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{data.title} layout</DialogTitle>
                    <DialogDescription>
                        Choose columns for this property’s report and exports.
                    </DialogDescription>
                </DialogHeader>
                <label className="text-sm">
                    Orientation{' '}
                    <SelectBox
                        className="rounded border bg-background p-2"
                        value={form.data.orientation}
                        onChange={(e) =>
                            form.setData('orientation', e.target.value)
                        }
                    >
                        {data.orientationOptions.map((o) => (
                            <option value={o.value} key={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </SelectBox>
                    <InputError message={form.errors.orientation} />
                </label>
                <ul className="divide-y">
                    {columns.map((col, i) => {
                        const label = data.layout.columns.find(
                            (c) => c.key === col.key,
                        )!.label;
                        return (
                            <li
                                key={col.key}
                                className="flex flex-wrap items-center gap-2 py-2 text-sm"
                            >
                                <label className="mr-auto">
                                    <input
                                        type="checkbox"
                                        checked={col.visible}
                                        onChange={(e) =>
                                            form.setData(
                                                'columns',
                                                columns.map((c) =>
                                                    c === col
                                                        ? {
                                                              ...c,
                                                              visible:
                                                                  e.target
                                                                      .checked,
                                                          }
                                                        : c,
                                                ),
                                            )
                                        }
                                    />{' '}
                                    {label}
                                </label>
                                <SelectBox
                                    aria-label={label + ' alignment'}
                                    className="rounded border bg-background p-1"
                                    value={col.align}
                                    onChange={(e) =>
                                        form.setData(
                                            'columns',
                                            columns.map((c) =>
                                                c === col
                                                    ? {
                                                          ...c,
                                                          align: e.target.value,
                                                      }
                                                    : c,
                                            ),
                                        )
                                    }
                                >
                                    {['left', 'center', 'right'].map((a) => (
                                        <option key={a}>{a}</option>
                                    ))}
                                </SelectBox>
                                <Button
                                    size="icon"
                                    variant="outline"
                                    aria-label={'Move ' + label + ' up'}
                                    disabled={!i}
                                    onClick={() => move(i, -1)}
                                >
                                    <ArrowUp />
                                </Button>
                                <Button
                                    size="icon"
                                    variant="outline"
                                    aria-label={'Move ' + label + ' down'}
                                    disabled={i === columns.length - 1}
                                    onClick={() => move(i, 1)}
                                >
                                    <ArrowDown />
                                </Button>
                                <RowErrors
                                    row={'columns.' + i}
                                    errors={form.errors}
                                />
                            </li>
                        );
                    })}
                </ul>
                <InputError
                    role="alert"
                    message={form.refusal || form.errors.columns || file.error}
                />
                <div className="flex flex-wrap gap-2">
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
                        Reset
                    </ConfirmButton>
                    <Button
                        variant="outline"
                        disabled={busy}
                        onClick={() =>
                            file.download(
                                preview.url(args),
                                { ...data.filters, ...form.data },
                                data.report + '-preview.pdf',
                            )
                        }
                    >
                        Preview PDF
                    </Button>
                    <ConfirmButton
                        disabled={busy}
                        title="Save layout?"
                        description="This changes the columns for all staff at this property."
                        confirmLabel="Save"
                        onConfirm={() =>
                            form.send(update(args), () => setOpen(false))
                        }
                    >
                        Save layout
                    </ConfirmButton>
                </div>
            </DialogContent>
        </Dialog>
    );
}
