import { Printer } from 'lucide-react';
import { receipts } from '@/actions/App/Http/Controllers/FrontDesk/GroupCheckOutController';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import type { CheckOutResultData } from '@/features/reservations/check-out-types';

export function CheckOutResult({
    property,
    reservationId,
    result,
    currency,
    decimals,
    canPrintReceipts,
}: {
    property: string;
    reservationId: number;
    result: CheckOutResultData;
    currency: string;
    decimals: number;
    canPrintReceipts: boolean;
}) {
    return (
        <Card className="min-w-0 gap-3 border-emerald-500/40 p-4 text-sm">
            <div role="status" className="flex flex-wrap items-center gap-2">
                <StatusBadge tone="success">Check-out complete</StatusBadge>
                <span>
                    {result.checked_out_unit_ids.length}{' '}
                    {result.checked_out_unit_ids.length === 1
                        ? 'room'
                        : 'rooms'}{' '}
                    checked out · Collected{' '}
                    <MoneyText
                        amount={result.collected_total}
                        currency={currency}
                        decimals={decimals}
                    />
                </span>
            </div>
            {canPrintReceipts && result.payment_ids.length > 0 && (
                <div>
                    <Button asChild size="sm" variant="outline">
                        <a
                            href={receipts.url(
                                { property, reservation: reservationId },
                                {
                                    query: {
                                        payment_ids: result.payment_ids,
                                    },
                                },
                            )}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Printer />
                            Print combined receipts
                        </a>
                    </Button>
                </div>
            )}
        </Card>
    );
}
