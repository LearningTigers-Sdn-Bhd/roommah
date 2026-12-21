import { router } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { Collection } from '@/features/night-audit/check-in-money';
import { store } from '@/routes/reservations/tax-waivers';

/** Stops charging a tax someone else already collected, for the ticked units that are charged it. */
export function TaxPaidElsewhere({
    property,
    reservation,
    units,
    onSaved,
}: {
    property: string;
    reservation: number;
    units: { unitId: number; collection: Collection | null }[];
    onSaved: () => void;
}) {
    const [taxId, setTaxId] = useState<number>();
    const [reason, setReason] = useState('paid_elsewhere');
    const [paidTo, setPaidTo] = useState('');
    const [reference, setReference] = useState('');
    const [error, setError] = useState<string>();
    const [saving, setSaving] = useState(false);
    const elsewhere = reason === 'paid_elsewhere';

    const charged = (id: number) =>
        units.filter((unit) =>
            unit.collection?.taxes.some(
                (tax) => tax.taxId === id && tax.waivable,
            ),
        );
    const taxes = new Map(
        units
            .flatMap((unit) => unit.collection?.taxes ?? [])
            .filter((tax) => tax.waivable)
            .map((tax) => [tax.taxId, tax.name]),
    );
    if (!taxes.size) return null;

    const save = () =>
        router.post(
            store({ property, reservation }),
            {
                unit_ids: charged(taxId!).map((unit) => unit.unitId),
                tax_id: taxId,
                reason,
                paid_to: elsewhere ? paidTo : null,
                reference,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: (errors) => setError(Object.values(errors).join(' ')),
                onSuccess: () => {
                    setTaxId(undefined);
                    setError(undefined);
                    onSaved();
                },
            },
        );

    if (taxId === undefined)
        return (
            <div className="flex flex-wrap gap-x-4 text-sm">
                {[...taxes].map(([id, name]) => (
                    <Button
                        key={id}
                        type="button"
                        variant="link"
                        className="h-auto px-0"
                        onClick={() => setTaxId(id)}
                    >
                        {name} paid elsewhere?
                    </Button>
                ))}
            </div>
        );

    return (
        <fieldset className="grid gap-2 rounded-lg border p-3 text-sm">
            <legend className="px-1 font-medium">
                {taxes.get(taxId)} paid elsewhere
            </legend>
            <p className="text-muted-foreground">
                Stops charging it for the ticked units. Tax already posted on
                their nights is reversed.
            </p>
            <select
                aria-label="Paid by"
                className="h-9 rounded-md border bg-background px-3"
                value={reason}
                onChange={(event) => setReason(event.target.value)}
            >
                <option value="paid_elsewhere">OTA or agent</option>
                <option value="guest_receipt">Guest receipt</option>
            </select>
            {elsewhere && (
                <label className="grid gap-1">
                    Paid to
                    <Input
                        maxLength={120}
                        value={paidTo}
                        onChange={(event) => setPaidTo(event.target.value)}
                    />
                </label>
            )}
            <label className="grid gap-1">
                {elsewhere ? 'Booking number' : 'Receipt number'}
                <Input
                    maxLength={120}
                    value={reference}
                    onChange={(event) => setReference(event.target.value)}
                />
            </label>
            <InputError role="alert" message={error} />
            <div className="flex justify-end gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={saving}
                    onClick={() => setTaxId(undefined)}
                >
                    Back
                </Button>
                <Button
                    type="button"
                    size="sm"
                    disabled={
                        saving ||
                        !reference.trim() ||
                        (elsewhere && !paidTo.trim())
                    }
                    onClick={save}
                >
                    {saving ? 'Saving…' : 'Mark as paid'}
                </Button>
            </div>
        </fieldset>
    );
}
