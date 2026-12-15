import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { OfficeField } from '@/components/app/office-field';
import { Button } from '@/components/ui/button';
import {
    companyFields,
    billingFields,
    portalFields,
    valuesFor,
} from '@/features/city-ledger/company-fields';
import type { CompanyOptions } from '@/features/city-ledger/company-types';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store } from '@/routes/finance/city-ledger/companies/bulk';
export function BulkCompanies({
    property,
    choices,
}: {
    property: string;
    choices: CompanyOptions;
}) {
    const fields = [
        ...companyFields(choices),
        ...portalFields,
        ...billingFields,
    ];
    const form = useRefusableForm({ rows: [valuesFor(fields)] });
    const rows = form.data.rows;
    return (
        <form className="grid gap-5" onSubmit={(e) => e.preventDefault()}>
            {rows.map((row, i) => (
                <fieldset
                    key={i}
                    className="grid min-w-0 gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-3"
                    disabled={form.processing}
                >
                    <legend className="font-medium">Company {i + 1}</legend>
                    {fields.map((field) => (
                        <OfficeField
                            key={field.name}
                            field={field}
                            value={row[field.name]}
                            error={form.errors[`rows.${i}.${field.name}`]}
                            change={(v) =>
                                form.setData(
                                    'rows',
                                    rows.map((r, j) =>
                                        i === j ? { ...r, [field.name]: v } : r,
                                    ),
                                )
                            }
                        />
                    ))}
                    <InputError message={form.errors[`rows.${i}`]} />
                    {rows.length > 1 && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                form.clearErrors();
                                form.setData(
                                    'rows',
                                    rows.filter((_, j) => i !== j),
                                );
                            }}
                        >
                            Remove company {i + 1}
                        </Button>
                    )}
                </fieldset>
            ))}
            <InputError
                role="alert"
                message={form.refusal || form.errors.rows}
            />
            <div className="flex flex-wrap gap-3">
                <Button
                    type="button"
                    variant="outline"
                    disabled={rows.length >= 200 || form.processing}
                    onClick={() =>
                        form.setData('rows', [...rows, valuesFor(fields)])
                    }
                >
                    Add row
                </Button>
                <ConfirmButton
                    title="Create companies?"
                    description={
                        'Create ' +
                        rows.length +
                        ' accounts and invite supplied portal logins.'
                    }
                    confirmLabel="Create"
                    disabled={form.processing}
                    onConfirm={() => form.send(store(property))}
                >
                    Create companies
                </ConfirmButton>
            </div>
        </form>
    );
}
