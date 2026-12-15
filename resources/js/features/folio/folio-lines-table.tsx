import { router } from '@inertiajs/react';
import { Receipt, RotateCcw, Split, Trash2 } from 'lucide-react';
import {
    destroyDiscount,
    reverse,
} from '@/actions/App/Http/Controllers/Reservations/ReservationFolioController';
import { receipt } from '@/actions/App/Http/Controllers/Reservations/ReservationFolioLifecycleController';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';

export type FolioRowAction =
    | { mode: 'split'; row: App.Data.Folio.FolioRowData }
    | { mode: 'refund'; row: App.Data.Folio.FolioRowData }
    | { mode: 'void'; row: App.Data.Folio.FolioRowData };

export function FolioLinesTable({
    property,
    reservationId,
    folioId,
    rows,
    currency,
    decimals,
    writable,
    canTransfer,
    onRowAction,
}: {
    property: string;
    reservationId: number;
    folioId: number | null;
    rows: App.Data.Folio.FolioRowData[];
    currency: string;
    decimals: number;
    writable: boolean;
    canTransfer: boolean;
    onRowAction: (action: FolioRowAction) => void;
}) {
    if (rows.length === 0) {
        return (
            <EmptyState
                title="No folio entries"
                description="Posted charges, payments, and scheduled room nights appear here."
            />
        );
    }

    return (
        <Card className="min-w-0 overflow-hidden p-0">
            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="border-b bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th className="px-4 py-2.5 font-medium">Date</th>
                            <th className="px-4 py-2.5 font-medium">
                                Description
                            </th>
                            <th className="px-4 py-2.5 font-medium">Unit</th>
                            <th className="px-4 py-2.5 text-right font-medium">
                                Amount
                            </th>
                            <th className="px-4 py-2.5 text-right font-medium">
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {rows.map((row) => {
                            const canReverse =
                                writable &&
                                folioId !== null &&
                                row.lineId !== null &&
                                row.actions.includes('reverse');
                            const canSplit =
                                writable &&
                                canTransfer &&
                                folioId !== null &&
                                row.lineId !== null &&
                                row.state === 'posted' &&
                                row.actions.includes('move');
                            const canRefundRow =
                                writable &&
                                folioId !== null &&
                                row.paymentId !== null &&
                                row.actions.includes('refund');
                            const canVoidRow =
                                writable &&
                                folioId !== null &&
                                row.paymentId !== null &&
                                row.actions.includes('void');
                            const canRemoveDiscount =
                                writable &&
                                folioId !== null &&
                                row.lineId !== null &&
                                row.actions.includes('remove_discount');

                            return (
                                <tr
                                    key={row.key}
                                    className={
                                        row.state === 'scheduled'
                                            ? 'bg-muted/20 text-muted-foreground'
                                            : undefined
                                    }
                                >
                                    <td className="px-4 py-3 whitespace-nowrap tabular-nums">
                                        {row.date ? (
                                            <DateText value={row.date} />
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td
                                        className="min-w-52 px-4 py-3 wrap-anywhere"
                                        style={{
                                            paddingLeft: `${1 + row.level * 1.25}rem`,
                                        }}
                                    >
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium text-foreground">
                                                {row.description}
                                            </span>
                                            {row.state === 'scheduled' && (
                                                <StatusBadge>
                                                    Scheduled
                                                </StatusBadge>
                                            )}
                                            {row.tags.map((tag) => (
                                                <StatusBadge
                                                    key={tag.value}
                                                    tone={
                                                        tag.tone === 'danger' ||
                                                        tag.tone ===
                                                            'warning' ||
                                                        tag.tone === 'success'
                                                            ? tag.tone
                                                            : 'neutral'
                                                    }
                                                >
                                                    {tag.label}
                                                </StatusBadge>
                                            ))}
                                        </div>
                                        {(row.reference || row.notes) && (
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {[row.reference, row.notes]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                        {row.unit ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium whitespace-nowrap tabular-nums">
                                        <MoneyText
                                            amount={row.amount}
                                            currency={currency}
                                            decimals={decimals}
                                        />
                                    </td>
                                    <td className="px-4 py-3 text-right whitespace-nowrap">
                                        <div className="inline-flex items-center gap-1">
                                            {row.canDownloadReceipt &&
                                                folioId !== null &&
                                                row.paymentId !== null && (
                                                    <Button
                                                        asChild
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label={`Download receipt for ${row.description}`}
                                                    >
                                                        <a
                                                            href={receipt.url({
                                                                property,
                                                                reservation:
                                                                    reservationId,
                                                                folio: folioId,
                                                                payment:
                                                                    row.paymentId,
                                                            })}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                        >
                                                            <Receipt className="size-4" />
                                                        </a>
                                                    </Button>
                                                )}
                                            {canSplit && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={`Split ${row.description}`}
                                                    onClick={() =>
                                                        onRowAction({
                                                            mode: 'split',
                                                            row,
                                                        })
                                                    }
                                                >
                                                    <Split className="size-4" />
                                                </Button>
                                            )}
                                            {canReverse && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={`Reverse ${row.description}`}
                                                    onClick={() =>
                                                        router.post(
                                                            reverse.url({
                                                                property,
                                                                reservation:
                                                                    reservationId,
                                                                folio: folioId!,
                                                                line: row.lineId!,
                                                            }),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <RotateCcw className="size-4" />
                                                </Button>
                                            )}
                                            {canRemoveDiscount && (
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={`Remove discount ${row.description}`}
                                                    onClick={() =>
                                                        router.delete(
                                                            destroyDiscount.url(
                                                                {
                                                                    property,
                                                                    reservation:
                                                                        reservationId,
                                                                    folio: folioId!,
                                                                    line: row.lineId!,
                                                                },
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            )}
                                            {canRefundRow && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        onRowAction({
                                                            mode: 'refund',
                                                            row,
                                                        })
                                                    }
                                                >
                                                    Refund
                                                </Button>
                                            )}
                                            {canVoidRow && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        onRowAction({
                                                            mode: 'void',
                                                            row,
                                                        })
                                                    }
                                                >
                                                    Void
                                                </Button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </Card>
    );
}
