import { useState } from 'react';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { exportKeys } from './house-status-filters';
import { kinds, type Tile } from './status-tile';
import { format, parseISO } from 'date-fns';
import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogTrigger,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
    DialogClose,
} from '@/components/ui/dialog';

import type { useReportFile } from '@/features/reports/use-report-file';
import { pdf, spreadsheet } from '@/routes/reports';

export function HouseStatusExport({
    args,
    date,
    selected,
    file,
    tiles,
    visible,
}: {
    args: { property: string; report: string };
    date: string;
    selected: string[];
    file: ReturnType<typeof useReportFile>;
    tiles: Tile[];
    visible: Tile[];
}) {
    const [scope, setScope] = useState('all');
    const matches = visible.map((t) => t.key);
    const hidden = selected.filter((key) => !matches.includes(key));
    const keys = exportKeys(scope, matches, selected);
    const options = [
        { value: 'all', label: 'Full day', count: tiles.length },
        { value: 'filtered', label: 'Filtered results', count: matches.length },
        {
            value: 'selected',
            label: 'Selected entries',
            count: selected.length,
        },
    ];
    function download(type: string) {
        if (!keys) return;
        file.download(
            type === 'pdf' ? pdf.url(args) : spreadsheet.url(args),
            {
                date,
                rowKeys: keys,
                ...(type === 'pdf' ? {} : { format: type }),
            },
            'house-status-' + date + '.' + type,
        );
    }

    return (
        <Dialog
            onOpenChange={(open) => {
                if (open)
                    setScope(
                        selected.length
                            ? 'selected'
                            : matches.length !== tiles.length
                              ? 'filtered'
                              : 'all',
                    );
            }}
        >
            <DialogTrigger asChild>
                <Button disabled={file.busy || !tiles.length}>
                    <Download />
                    {file.busy
                        ? 'Exporting…'
                        : selected.length
                          ? 'Export (' + selected.length + ')'
                          : 'Export'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader icon={<Download />}>
                    <DialogTitle>Export house status</DialogTitle>
                    <DialogDescription>
                        {format(parseISO(date), 'd MMM yyyy')} · Exports are
                        logged. Keep guest data private.
                    </DialogDescription>
                </DialogHeader>
                <RadioGroup
                    aria-label="Entries to export"
                    value={scope}
                    onValueChange={setScope}
                    className="gap-0 divide-y rounded-xl border"
                >
                    {options.map((option) => (
                        <label
                            key={option.value}
                            className="flex cursor-pointer items-center gap-3 px-3 py-3 text-sm has-disabled:cursor-default has-disabled:opacity-50"
                        >
                            <RadioGroupItem
                                value={option.value}
                                disabled={
                                    !option.count && option.value === 'selected'
                                }
                            />
                            {option.label}
                            <span className="ml-auto text-muted-foreground tabular-nums">
                                {option.count}
                            </span>
                        </label>
                    ))}
                </RadioGroup>
                {scope === 'selected' && (
                    <details className="text-sm">
                        <summary className="cursor-pointer font-medium">
                            Review selection
                            {hidden.length
                                ? ' · ' + hidden.length + ' hidden by filters'
                                : ''}
                        </summary>
                        <ul className="mt-2 max-h-40 divide-y overflow-y-auto">
                            {tiles
                                .filter((t) => selected.includes(t.key))
                                .map((t) => (
                                    <li
                                        key={t.key}
                                        className="flex justify-between gap-2 py-1.5"
                                    >
                                        {t.room} · {kinds[t.kind].label}
                                        {hidden.includes(t.key) && (
                                            <span className="text-muted-foreground">
                                                Hidden
                                            </span>
                                        )}
                                    </li>
                                ))}
                        </ul>
                    </details>
                )}
                {!keys && (
                    <p role="alert" className="text-sm text-destructive">
                        {matches.length === 0 && scope === 'filtered'
                            ? 'No entries match. Reset filters or choose Full day.'
                            : 'Choose 1 to 500 entries or export the full day.'}
                    </p>
                )}
                <DialogFooter>
                    {['csv', 'xlsx', 'pdf'].map((type) => (
                        <DialogClose asChild key={type}>
                            <Button
                                variant={type === 'pdf' ? 'default' : 'outline'}
                                disabled={!keys}
                                onClick={() => download(type)}
                            >
                                <Download />
                                {type === 'xlsx' ? 'Excel' : type.toUpperCase()}
                            </Button>
                        </DialogClose>
                    ))}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
