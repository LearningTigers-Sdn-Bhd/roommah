import type { ColumnDef } from '@tanstack/react-table';
import { useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Field, FieldLabel } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';

export const importFormats = {
    roommah_csv: 'Roommah CSV',
    ezee_csv: 'eZee Arrival List CSV',
};

type ImportRow = {
    line: number;
    res_no: string;
    group_no: string;
    guest: string;
    room: string | null;
    room_type: string | null;
    arrival: string | null;
    arrival_time: string | null;
    departure: string | null;
    departure_time: string | null;
    adults: number;
    children: number;
    total: string | null;
    deposit: string | null;
    source: string | null;
    company: string | null;
    status: string | null;
    notes: string | null;
    boat_in: string | null;
    boat_out: string | null;
    outcome: App.Enums.Reservations.ArrivalImportOutcome;
    outcome_label: string;
    problems: string[];
    dependencies: string[];
};

export type ArrivalPreview = {
    format: keyof typeof importFormats;
    can_import: boolean;
    importable_count: number;
    skipped_count: number;
    already_imported_count: number;
    problem_count: number;
    blocked_dependency_count: number;
    dependencies: string[];
    groups: {
        group_no: string;
        row_count: number;
        guest: string;
        imports: boolean;
    }[];
    rows: ImportRow[];
};

export function ImportPreview({
    preview,
    currency,
    decimals,
}: {
    preview: ArrivalPreview;
    currency: string;
    decimals: number;
}) {
    const [problemsOnly, setProblemsOnly] = useState(false);
    const hasProblems =
        preview.problem_count > 0 || preview.blocked_dependency_count > 0;
    const columns: ColumnDef<ImportRow>[] = [
        {
            accessorKey: 'res_no',
            header: 'Reservation',
            cell: ({ row: { original: row } }) => (
                <div className="space-y-1 lg:max-w-48">
                    <p className="text-xs text-muted-foreground">
                        Line {row.line} · {row.res_no || 'No reference'}
                    </p>
                    <p className="font-medium">{row.guest || 'No guest'}</p>
                    {row.group_no && row.group_no !== row.res_no && (
                        <p>Group: {row.group_no}</p>
                    )}
                    {row.source && <p>{row.source}</p>}
                    {row.company && <p>{row.company}</p>}
                    {row.notes && (
                        <p className="text-xs text-muted-foreground">
                            {row.notes}
                        </p>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'arrival',
            header: 'Stay',
            cell: ({ row: { original: row } }) => (
                <div className="space-y-1 tabular-nums lg:min-w-40">
                    <p>
                        In:{' '}
                        {row.arrival ? <DateText value={row.arrival} /> : '—'}{' '}
                        {row.arrival_time}
                    </p>
                    <p>
                        Out:{' '}
                        {row.departure ? (
                            <DateText value={row.departure} />
                        ) : (
                            '—'
                        )}{' '}
                        {row.departure_time}
                    </p>
                    {row.boat_in && <p>Boat in: {row.boat_in}</p>}
                    {row.boat_out && <p>Boat out: {row.boat_out}</p>}
                </div>
            ),
        },
        {
            accessorKey: 'room',
            header: 'Room and guests',
            cell: ({ row: { original: row } }) => (
                <div className="space-y-1 lg:max-w-44">
                    <p>{row.room ? 'Room ' + row.room : 'Unassigned'}</p>
                    <p>{row.room_type}</p>
                    <p className="text-xs text-muted-foreground">
                        Adults: {row.adults} · Children: {row.children}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'total',
            header: 'Total',
            cell: ({ row: { original: row } }) => (
                <div className="space-y-1">
                    <span className="lg:hidden">Total: </span>
                    {row.total !== null ? (
                        <MoneyText
                            amount={row.total}
                            currency={currency}
                            decimals={decimals}
                        />
                    ) : (
                        '—'
                    )}
                    {row.deposit !== null && (
                        <p>
                            Deposit:{' '}
                            <MoneyText
                                amount={row.deposit}
                                currency={currency}
                                decimals={decimals}
                            />
                        </p>
                    )}
                </div>
            ),
        },
        {
            accessorKey: 'outcome',
            header: 'Outcome',
            cell: ({ row: { original: row } }) => (
                <div className="space-y-1 lg:min-w-48">
                    <StatusBadge
                        tone={
                            row.problems.length
                                ? 'danger'
                                : row.outcome === 'skipped' ||
                                    row.outcome === 'already_imported'
                                  ? 'neutral'
                                  : 'success'
                        }
                    >
                        {row.outcome_label}
                    </StatusBadge>
                    {row.status && (
                        <p className="text-xs text-muted-foreground">
                            File status: {row.status}
                        </p>
                    )}
                    {row.problems.map((problem) => (
                        <InputError key={problem} message={problem} />
                    ))}
                    {row.dependencies.length > 0 && (
                        <p className="text-xs text-muted-foreground">
                            Blocked by: {row.dependencies.join(', ')}
                        </p>
                    )}
                </div>
            ),
        },
    ];
    return (
        <section aria-labelledby="preview-title" className="min-w-0 space-y-4">
            <div role="status" className="space-y-2">
                <h2 id="preview-title" className="text-lg font-semibold">
                    Preview · {importFormats[preview.format]}
                </h2>
                <dl className="grid grid-cols-2 gap-3 rounded-xl border bg-card p-4 text-sm sm:grid-cols-3 lg:grid-cols-6">
                    {[
                        ['Rows for import', preview.importable_count],
                        [
                            'Reservations',
                            preview.groups.filter((group) => group.imports)
                                .length,
                        ],
                        ['Skipped', preview.skipped_count],
                        ['Already imported', preview.already_imported_count],
                        ['Rows with problems', preview.problem_count],
                        ['Blocked rows', preview.blocked_dependency_count],
                    ].map(([label, count]) => (
                        <div key={label}>
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="text-xl font-semibold tabular-nums">
                                {count}
                            </dd>
                        </div>
                    ))}
                </dl>
                {!preview.can_import && (
                    <p className="text-sm">
                        {hasProblems
                            ? 'Fix the rows with problems or remove blocked rows, then preview the revised file.'
                            : 'No new reservations to import.'}
                    </p>
                )}
            </div>
            {hasProblems && (
                <Field orientation="horizontal">
                    <Switch
                        id="problems-only"
                        checked={problemsOnly}
                        onCheckedChange={setProblemsOnly}
                    />
                    <FieldLabel htmlFor="problems-only">
                        Only rows with problems
                    </FieldLabel>
                </Field>
            )}
            <div className="[&_[data-slot=table-container]]:max-h-[55dvh] max-lg:[&_tbody_tr]:grid max-lg:[&_tbody_tr]:py-2 [&_td]:align-top [&_td]:wrap-anywhere [&_td]:whitespace-normal max-lg:[&_td]:min-w-0 max-lg:[&_td]:py-1 max-lg:[&_thead]:sr-only lg:[&_thead]:sticky lg:[&_thead]:top-0 lg:[&_thead]:bg-muted">
                <DataTable
                    label="Arrival rows"
                    columns={columns}
                    data={
                        problemsOnly
                            ? preview.rows.filter(
                                  (row) =>
                                      row.problems.length ||
                                      row.dependencies.length,
                              )
                            : preview.rows
                    }
                    getRowId={(row) => String(row.line)}
                />
            </div>
        </section>
    );
}
