/** Display only: the server works out each unit's amounts again on submit. Follows CheckInAndCollect. */
export type Tax = {
    taxId: number;
    name: string;
    amount: string;
    exempt: boolean;
    waivedBy: string | null;
    chargedTo: string | null;
    payableOnMaster: boolean;
    waivable: boolean;
};

export type Charge = {
    codeId: number;
    name: string;
    amount: string;
    holdsTaxes: boolean;
    folio: string;
    payable: boolean;
};

export type Collection = {
    taxes: Tax[];
    charges: Charge[];
    chargesPaid: string;
    masterOwed: string | null;
    deposit: string | null;
};

export type Ticks = {
    taxes: Record<number, boolean>;
    charges: number[];
    deposit: boolean;
};

export const cents = (amount: string) => Math.round(Number(amount) * 100);

export const money = (value: number) => (value / 100).toFixed(2);

export const isCollectable = (tax: Tax) =>
    tax.waivedBy === null &&
    !tax.exempt &&
    (tax.chargedTo === null || tax.payableOnMaster) &&
    cents(tax.amount) > 0;

/** A tax paid into the Master folio is never ticked for you. */
export const isTicked = (tax: Tax, ticks: Ticks['taxes']) =>
    ticks[tax.taxId] ?? !tax.payableOnMaster;

/** One row per tax or charge over the picked units, with the amounts added up. */
export function rows(collections: Collection[]) {
    const taxes = new Map<number, Tax>();
    const charges = new Map<number, Charge>();
    for (const tax of collections.flatMap((one) => one.taxes)) {
        if (!isCollectable(tax)) continue;
        const seen = taxes.get(tax.taxId);
        taxes.set(tax.taxId, {
            ...tax,
            amount: money(cents(seen?.amount ?? '0') + cents(tax.amount)),
        });
    }
    for (const charge of collections.flatMap((one) => one.charges)) {
        if (!charge.payable) continue;
        const seen = charges.get(charge.codeId);
        charges.set(charge.codeId, {
            ...charge,
            amount: money(cents(seen?.amount ?? '0') + cents(charge.amount)),
        });
    }

    return { taxes: [...taxes.values()], charges: [...charges.values()] };
}

export function collectTotal(collections: Collection[], ticks: Ticks): string {
    let total = 0;
    let master = 0;
    for (const one of collections) {
        const ticked = one.charges.filter(
            (charge) => charge.payable && ticks.charges.includes(charge.codeId),
        );
        const sum = (list: Charge[], folio: string) =>
            list
                .filter((charge) => charge.folio === folio)
                .reduce((value, charge) => value + cents(charge.amount), 0);
        const unitAll = sum(
            one.charges.filter((charge) => charge.payable),
            'unit',
        );
        total += Math.min(
            sum(ticked, 'unit'),
            Math.max(0, unitAll - cents(one.chargesPaid)),
        );
        master += sum(ticked, 'master');
        // A ticked room charge that holds the taxes already includes them.
        if (!ticked.some((charge) => charge.holdsTaxes))
            for (const tax of one.taxes)
                if (isCollectable(tax) && isTicked(tax, ticks.taxes))
                    total += cents(tax.amount);
        if (ticks.deposit && one.deposit) total += cents(one.deposit);
    }
    const owed = collections.find((one) => one.masterOwed !== null)?.masterOwed;

    return money(total + Math.min(master, cents(owed ?? '0')));
}
