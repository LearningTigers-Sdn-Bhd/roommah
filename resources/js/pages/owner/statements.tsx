import { Head, Link, usePage } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { forecast } from '@/routes/owner';
import { pdf, show } from '@/routes/owner/statements';

type Props = {
    statements: {
        month: string;
        revision: number;
        ownerAmount: string;
        currency: string;
        issuedAt: string;
        payment: {
            status: string;
            amount: string | null;
            paidOn: string | null;
            method: string | null;
            reference: string | null;
        };
    }[];
    forecastEnabled: boolean;
};

export default function OwnerStatements({
    statements,
    forecastEnabled,
}: Props) {
    const propertyCode = usePage().props.currentProperty?.code ?? '';

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title="Owner statements" />
            <PageHeader
                title="Issued statements"
                description="Finalized monthly statements for your owned units."
                actions={
                    forecastEnabled && propertyCode ? (
                        <Button asChild size="sm" variant="outline">
                            <Link href={forecast(propertyCode)}>
                                View 12-month forecast
                            </Link>
                        </Button>
                    ) : null
                }
            />

            {!statements.length ? (
                <EmptyState
                    title="No statements issued yet"
                    description="Issued monthly statements will appear here as soon as the property finalizes them."
                />
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Month</th>
                                <th className="px-4 py-3">Issued</th>
                                <th className="px-4 py-3 text-right">
                                    Owner amount
                                </th>
                                <th className="px-4 py-3">Payment</th>
                                <th className="px-4 py-3 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {statements.map((s) => (
                                <tr key={s.month}>
                                    <td className="px-4 py-3 font-medium">
                                        {s.month}{' '}
                                        {s.revision > 1 && (
                                            <span className="text-xs text-muted-foreground">
                                                (Rev {s.revision})
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        <DateText value={s.issuedAt} />
                                    </td>
                                    <td className="px-4 py-3 text-right font-semibold">
                                        <MoneyText
                                            amount={s.ownerAmount}
                                            currency={s.currency}
                                            decimals={2}
                                        />
                                    </td>
                                    <td className="px-4 py-3">
                                        <StatusBadge
                                            tone={
                                                s.payment.status === 'paid'
                                                    ? 'success'
                                                    : 'warning'
                                            }
                                        >
                                            {s.payment.status.replaceAll(
                                                '_',
                                                ' ',
                                            )}
                                        </StatusBadge>
                                        {s.payment.paidOn && (
                                            <span className="ml-2 text-xs text-muted-foreground">
                                                <DateText
                                                    value={s.payment.paidOn}
                                                />
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {propertyCode && (
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={show({
                                                            property:
                                                                propertyCode,
                                                            month: s.month,
                                                        })}
                                                    >
                                                        View
                                                    </Link>
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="ghost"
                                                >
                                                    <a
                                                        href={pdf.url({
                                                            property:
                                                                propertyCode,
                                                            month: s.month,
                                                        })}
                                                    >
                                                        PDF
                                                    </a>
                                                </Button>
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
