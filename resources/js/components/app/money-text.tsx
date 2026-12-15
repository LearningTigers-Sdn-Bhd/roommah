import { formatMoney } from '@/lib/format-money';
export function MoneyText({
    amount,
    currency,
    decimals,
}: {
    amount: string;
    currency: string;
    decimals: number;
}) {
    return (
        <span className="whitespace-nowrap tabular-nums">
            {formatMoney(amount, currency, decimals)}
        </span>
    );
}
