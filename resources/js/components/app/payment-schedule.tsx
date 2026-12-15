import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';

export type PaymentScheduleDetails = {
    deposit_percent: number;
    paid: string;
    left: string;
    stages: {
        label: string;
        amount: string;
        due_at: string;
        status: string;
    }[];
};

export function PaymentSchedule({
    schedule,
    money,
    timeZone,
}: {
    schedule: PaymentScheduleDetails;
    money: { currency: string; decimals: number };
    timeZone?: string;
}) {
    return (
        <section className="space-y-3">
            <h3 className="font-semibold">
                Payment schedule · {schedule.deposit_percent}% deposit
            </h3>
            <p>
                Paid <MoneyText amount={schedule.paid} {...money} /> · Remaining{' '}
                <MoneyText amount={schedule.left} {...money} />
            </p>
            {schedule.stages.map((stage) => (
                <div key={stage.label} className="grid gap-1">
                    <div className="flex flex-wrap justify-between gap-2">
                        <span>{stage.label}</span>
                        <MoneyText amount={stage.amount} {...money} />
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2 text-muted-foreground">
                        <DateText value={stage.due_at} timeZone={timeZone} />
                        <StatusBadge
                            tone={
                                stage.status === 'overdue'
                                    ? 'danger'
                                    : stage.status === 'paid'
                                      ? 'success'
                                      : 'neutral'
                            }
                        >
                            {stage.status === 'proof'
                                ? 'Proof sent'
                                : stage.status}
                        </StatusBadge>
                    </div>
                </div>
            ))}
        </section>
    );
}
