import { moneyValue } from '@/lib/format-money';
export function taxFields(
    tax: App.Data.Catalogues.TaxData | undefined,
    decimals: number,
) {
    return {
        name: tax?.name ?? '',
        code: tax?.code ?? '',
        registration_number: tax?.registration_number ?? '',
        rate_type: tax?.rate_type ?? 'percent',
        rate: tax
            ? tax.rate_type === 'flat'
                ? moneyValue(tax.rate, decimals)
                : tax.rate
            : '',
        bed_rate: tax?.bed_rate ? moneyValue(tax.bed_rate, decimals) : '',
        is_inclusive: tax?.is_inclusive ?? false,
        foreign_guests_only: tax?.foreign_guests_only ?? false,
        collect_at_check_in: tax?.collect_at_check_in ?? false,
        can_be_waived: tax?.can_be_waived ?? false,
        enabled: tax?.enabled ?? true,
    };
}
export type TaxFields = ReturnType<typeof taxFields>;
