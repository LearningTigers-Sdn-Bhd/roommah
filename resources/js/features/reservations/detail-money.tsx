import { MoneyText } from '@/components/app/money-text';
import { PaymentSchedule } from '@/components/app/payment-schedule';
import { StatusBadge } from '@/components/app/status-badge';
import { Card } from '@/components/ui/card';
import type { Detail } from '@/features/reservations/detail-access';

const totals = [
    ['room_total', 'Room total'],
    ['charged', 'Posted charges'],
    ['paid', 'Paid'],
    ['billed', 'Billed'],
    ['balance', 'Posted balance'],
    ['scheduled_total', 'Scheduled'],
    ['projected_total', 'Projected total'],
    ['projected_balance', 'Projected balance'],
] as const;
export function DetailMoney({ detail }: { detail: Detail }) {
    const { money, paymentSchedule: schedule } = detail.page;
    return (
        <Card className="min-w-0 gap-3 p-4 text-sm">
            <h2 className="text-base font-semibold">Charges and payments</h2>
            {money.projection_incomplete && (
                <div role="status" className="space-y-2">
                    <StatusBadge tone="warning">
                        Projection incomplete
                    </StatusBadge>
                    {money.projection_problems.map((problem, index) => (
                        <p key={index}>{problem.message}</p>
                    ))}
                </div>
            )}
            <dl className="space-y-2">
                {totals.map(([key, label]) => (
                    <div
                        className={
                            'flex flex-wrap justify-between gap-x-2 ' +
                            (key.endsWith('balance')
                                ? 'border-t pt-2 font-semibold'
                                : '')
                        }
                        key={key}
                    >
                        <dt>{label}</dt>
                        <dd>
                            <MoneyText amount={money[key]} {...detail.money} />
                        </dd>
                    </div>
                ))}
            </dl>
            {schedule && (
                <div className="border-t pt-3">
                    <PaymentSchedule
                        schedule={schedule}
                        money={detail.money}
                        timeZone={detail.propertyTimeZone}
                    />
                </div>
            )}
        </Card>
    );
}
