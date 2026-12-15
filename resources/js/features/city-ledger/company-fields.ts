import type { FieldSpec } from '@/components/app/office-field';
import type {
    CompanyOptions,
    Company,
} from '@/features/city-ledger/company-types';
import { options } from '@/lib/options';
export const portalFields: FieldSpec[] = [
    {
        name: 'portal_email',
        label: 'Portal login email',
        type: 'email',
        maxLength: 255,
    },
    {
        name: 'portal_cancel_cutoff_days',
        label: 'Cancellation cutoff (days)',
        type: 'number',
        min: 0,
        max: 365,
    },
];
export const billingFields: FieldSpec[] = [
    { name: 'brn', label: 'Business registration number' },
    { name: 'tin', label: 'Tax identification number' },
    { name: 'sst_registration_number', label: 'SST registration number' },
    { name: 'billing_address_line1', label: 'Address line 1' },
    { name: 'billing_address_line2', label: 'Address line 2' },
    { name: 'billing_city', label: 'City' },
    { name: 'billing_state_code', label: 'State code' },
    { name: 'billing_postal_code', label: 'Postal code' },
    {
        name: 'billing_country_code',
        label: 'Country code (ISO, two letters)',
        maxLength: 2,
    },
];
export function companyFields({ types, markets }: CompanyOptions): FieldSpec[] {
    return [
        { name: 'name', label: 'Company name', required: true, maxLength: 150 },
        {
            name: 'type',
            label: 'Company type',
            required: true,
            options: { '': 'Choose type', ...options(types) },
        },
        {
            name: 'market',
            label: 'Market',
            options: { '': 'Not specified', ...options(markets) },
        },
        { name: 'contact_email', type: 'email', label: 'Contact email' },
        { name: 'contact_phone', type: 'tel', label: 'Phone', maxLength: 20 },
        {
            name: 'direct_bill_enabled',
            label: 'Direct billing',
            type: 'checkbox',
        },
        {
            name: 'credit_limit',
            type: 'money',
            label: 'Credit limit',
            hint: 'Leave blank for no limit.',
        },
        {
            name: 'payment_terms_days',
            label: 'Payment terms (days)',
            type: 'number',
            min: 0,
            max: 3650,
        },
    ];
}
export const scheduleFields: FieldSpec[] = [
    {
        name: 'pays_collected_taxes',
        label: 'Company pays collected taxes',
        type: 'checkbox',
    },
    {
        name: 'payment_schedule_enabled',
        label: 'Enable payment reminders',
        type: 'checkbox',
        hint: 'For non-direct-bill bookings. Leave all three overrides blank for property defaults.',
    },
    {
        name: 'agent_deposit_percent',
        label: 'Deposit (%)',
        type: 'number',
        min: 1,
        max: 100,
    },
    {
        name: 'agent_deposit_hours',
        label: 'Deposit due within (hours)',
        type: 'number',
        min: 1,
        max: 8760,
    },
    {
        name: 'agent_full_payment_days',
        label: 'Full payment before arrival (days)',
        type: 'number',
        min: 1,
        max: 365,
    },
];
export function valuesFor(
    fields: FieldSpec[],
    company?: Company,
): Record<string, string | boolean | number> {
    return Object.fromEntries(
        fields.map((field) => {
            const key = field.name.replace(/_([a-z])/g, (_, letter: string) =>
                letter.toUpperCase(),
            ) as keyof Company;
            return [
                field.name,
                company?.[key] ?? (field.type === 'checkbox' ? false : ''),
            ];
        }),
    );
}
