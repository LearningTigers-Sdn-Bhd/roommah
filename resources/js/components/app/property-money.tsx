import { usePage } from '@inertiajs/react';
import { MoneyText } from '@/components/app/money-text';
export function PropertyMoney({ amount }: { amount: string | null }) {
    const { propertyCurrency, currencyDecimals } = usePage().props;
    return amount === null ? (
        '—'
    ) : (
        <MoneyText
            amount={amount}
            currency={propertyCurrency!}
            decimals={currencyDecimals!}
        />
    );
}
