import { Combobox } from '@/components/ui/combobox';

export type CompanyOption = {
    id: number;
    name: string;
    market?: string | null;
};

export function CompanySelect({
    label = 'Company',
    placeholder = 'Select a company',
    companies,
    value,
    allowNone = true,
    onValueChange,
}: {
    label?: string;
    placeholder?: string;
    companies: CompanyOption[];
    value: string;
    allowNone?: boolean;
    onValueChange: (value: string) => void;
}) {
    const options = companies.map((company) => ({
        value: String(company.id),
        label: company.market
            ? `${company.name} (${company.market})`
            : company.name,
    }));

    if (allowNone) {
        options.unshift({ value: 'none', label: 'No company' });
    }

    return (
        <Combobox
            label={label}
            placeholder={placeholder}
            value={value || (allowNone ? 'none' : '')}
            options={options}
            onValueChange={(next) => onValueChange(next === 'none' ? '' : next)}
        />
    );
}
