// The server stores decimal:2 even for currencies with no fractional unit.
export function moneyValue(amount: string, decimals: number) {
    const [whole, fraction = ''] = amount.split('.');
    const digits = fraction.replace(/0+$/, '').padEnd(decimals, '0');
    return digits ? whole + '.' + digits : whole;
}

export function formatMoney(
    amount: string,
    currency: string,
    decimals: number,
) {
    const [whole, fraction] = moneyValue(amount, decimals).split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+$)/g, ',');
    return currency + ' ' + grouped + (fraction ? '.' + fraction : '');
}
