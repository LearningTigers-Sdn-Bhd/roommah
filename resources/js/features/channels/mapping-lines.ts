export type MapRow = {
    key: string;
    roomCode: string;
    roomTitle: string;
    rateCode: string;
    rateTitle: string;
    occupancy: number | null;
    ratePlanMappingId: string | null;
    isPrimary: boolean;
    rateType: string | null;
};

export type MapOption = {
    value: string;
    roomTypeId: number;
    roomType: string;
    ratePlan: string;
    perRoom: boolean;
    occupancies: number[];
};

const groupOf = (row: MapRow) => `${row.roomCode}|${row.rateCode}`;

/** A plan sold per room takes any guest count, one sold per person only a count it has. */
export const choicesFor = (row: MapRow, options: MapOption[]) =>
    options.filter(
        (option) =>
            row.occupancy === null ||
            option.perRoom ||
            option.occupancies.includes(row.occupancy),
    );

/** Each OTA room and rate with mapped lines has one primary. Rows come highest guest count first, like the server's rule. */
export function withPrimaries(rows: MapRow[]): MapRow[] {
    const primary = new Set(
        rows
            .filter((row) => row.ratePlanMappingId && row.isPrimary)
            .map(groupOf),
    );
    return rows.map((row) => {
        if (!row.ratePlanMappingId) return { ...row, isPrimary: false };
        if (primary.has(groupOf(row))) return row;
        primary.add(groupOf(row));
        return { ...row, isPrimary: true };
    });
}

export const makePrimary = (rows: MapRow[], target: MapRow) =>
    rows.map((row) =>
        groupOf(row) === groupOf(target)
            ? { ...row, isPrimary: row.key === target.key }
            : row,
    );

/** An OTA rate without a guest count takes the plan's top occupancy. A lower one would send that guest count's price. */
export const toLines = (rows: MapRow[], options: MapOption[]) =>
    rows
        .filter((row) => row.ratePlanMappingId)
        .map((row) => ({
            rate_plan_mapping_id: Number(row.ratePlanMappingId),
            occupancy:
                row.occupancy ??
                Math.max(
                    1,
                    ...(options.find(
                        (option) => option.value === row.ratePlanMappingId,
                    )?.occupancies ?? []),
                ),
            ota: `${row.roomCode}|${row.rateCode}`,
            is_primary: row.isPrimary,
            rate_type: row.rateType || null,
        }));
