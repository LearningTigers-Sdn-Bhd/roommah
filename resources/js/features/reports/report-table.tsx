import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { PageLinks } from '@/components/app/page-links';
import { PropertyMoney } from '@/components/app/property-money';
import {
    Table,
    TableHeader,
    TableHead,
    TableRow,
    TableBody,
    TableCell,
    TableFooter,
} from '@/components/ui/table';
import type { Column, Report } from '@/features/reports/types';
import { useReportFile } from '@/features/reports/use-report-file';
import {
    guestList,
    nightAuditPacket,
    show,
    pdf,
    spreadsheet,
} from '@/routes/reports';
const align = { left: 'text-left', right: 'text-right', center: 'text-center' };
function cell(column: Column, text: string) {
    return column.money && /^-?\d+(\.\d+)?$/.test(text) ? (
        <PropertyMoney amount={text} />
    ) : (
        text
    );
}
export function ReportTable({
    args,
    data,
    guestTab,
    canExport,
}: {
    args: { property: string; report: string };
    data: Report;
    guestTab?: string;
    canExport: boolean;
}) {
    const { rows, columns, pagination, filters, sort, totals } = data;
    const [selected, setSelected] = useState<(string | number)[]>([]);
    const file = useReportFile();
    function href(page: number, order = sort) {
        const query = { ...filters, page, sort: order };
        return guestTab
            ? guestList.url(args.property, {
                  query: { ...query, tab: guestTab },
              })
            : show.url(args, { query });
    }
    function download(format: string) {
        const isPdf = format === 'pdf';
        file.download(
            isPdf ? pdf.url(args) : spreadsheet.url(args),
            {
                ...filters,
                sort,
                rowKeys: selected,
                ...(isPdf ? {} : { format }),
            },
            args.report + '-' + (filters.from ?? filters.date) + '.' + format,
        );
    }
    return (
        <section className="grid min-w-0 grid-cols-1 gap-4">
            {canExport && rows.length > 0 && (
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <span className="mr-auto">
                        {selected.length
                            ? selected.length + ' selected on this page'
                            : 'Export all ' +
                              pagination.total +
                              ' matching rows'}
                    </span>
                    {['pdf', 'csv', 'xlsx'].map((format) => (
                        <ConfirmButton
                            key={format}
                            variant="outline"
                            size="sm"
                            disabled={file.busy}
                            title={'Export ' + data.title + '?'}
                            description={
                                'Download ' +
                                (selected.length || pagination.total) +
                                ' rows. Keep guest data private. Exports are logged.'
                            }
                            confirmLabel="Download"
                            onConfirm={() => download(format)}
                        >
                            {format === 'xlsx' ? 'Excel' : format.toUpperCase()}
                        </ConfirmButton>
                    ))}
                </div>
            )}
            <InputError message={file.error} role="alert" />
            {rows.length === 0 ? (
                <EmptyState
                    title="No matching rows"
                    description="Try a different business date or date range."
                />
            ) : (
                <div className="min-w-0 overflow-hidden rounded-xl border bg-card">
                    <Table aria-label={data.title}>
                        <TableHeader>
                            <TableRow>
                                {canExport && (
                                    <TableHead>
                                        <input
                                            type="checkbox"
                                            aria-label="Select this page for export"
                                            checked={
                                                selected.length === rows.length
                                            }
                                            onChange={(e) =>
                                                setSelected(
                                                    e.target.checked
                                                        ? rows.map((r) => r.key)
                                                        : [],
                                                )
                                            }
                                        />
                                    </TableHead>
                                )}
                                {columns.map((c) => {
                                    const direction =
                                        sort === c.key
                                            ? 'ascending'
                                            : sort === '-' + c.key
                                              ? 'descending'
                                              : 'none';
                                    return (
                                        <TableHead
                                            key={c.key}
                                            className={align[c.align]}
                                            aria-sort={
                                                data.fixedOrder
                                                    ? undefined
                                                    : direction
                                            }
                                        >
                                            {data.fixedOrder ? (
                                                c.label
                                            ) : (
                                                <Link
                                                    preserveScroll
                                                    href={href(
                                                        1,
                                                        sort === c.key
                                                            ? '-' + c.key
                                                            : c.key,
                                                    )}
                                                    className="hover:underline"
                                                >
                                                    {c.label}{' '}
                                                    {direction === 'ascending'
                                                        ? '↑'
                                                        : direction ===
                                                            'descending'
                                                          ? '↓'
                                                          : '↕'}
                                                </Link>
                                            )}
                                        </TableHead>
                                    );
                                })}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((row, i) => (
                                <TableRow key={row.key}>
                                    {canExport && (
                                        <TableCell>
                                            <input
                                                type="checkbox"
                                                aria-label={
                                                    'Select row ' + (i + 1)
                                                }
                                                checked={selected.includes(
                                                    row.key,
                                                )}
                                                onChange={(e) =>
                                                    setSelected(
                                                        e.target.checked
                                                            ? [
                                                                  ...selected,
                                                                  row.key,
                                                              ]
                                                            : selected.filter(
                                                                  (key) =>
                                                                      key !==
                                                                      row.key,
                                                              ),
                                                    )
                                                }
                                            />
                                        </TableCell>
                                    )}
                                    {columns.map((c) => (
                                        <TableCell
                                            className={align[c.align]}
                                            key={c.key}
                                        >
                                            {c.key === 'date' &&
                                            row.cells.packet_date ? (
                                                <a
                                                    className="underline"
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    href={
                                                        nightAuditPacket({
                                                            property:
                                                                args.property,
                                                            date: row.cells
                                                                .packet_date,
                                                        }).url
                                                    }
                                                    aria-label={`Open the night audit packet for ${row.cells.date}`}
                                                >
                                                    {row.cells.date}
                                                </a>
                                            ) : (
                                                cell(c, row.cells[c.key])
                                            )}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))}
                        </TableBody>
                        {totals && (
                            <TableFooter>
                                <TableRow>
                                    {canExport && <TableCell />}
                                    {columns.map((c) => (
                                        <TableCell
                                            className={align[c.align]}
                                            key={c.key}
                                        >
                                            {cell(c, totals[c.key])}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            </TableFooter>
                        )}
                    </Table>
                </div>
            )}
            <PageLinks pagination={pagination} href={href} />
        </section>
    );
}
