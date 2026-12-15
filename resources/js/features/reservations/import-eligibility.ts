import type { ArrivalPreview } from '@/features/reservations/import-preview';

export function importEligibility(
    preview: ArrivalPreview,
    access: {
        manageGuests: boolean;
        changePrice: boolean;
        manualFolio: boolean;
    },
) {
    const requiresReason = preview.rows.some(
        (row) =>
            row.outcome === 'past_in_house' ||
            row.outcome === 'past_checked_out',
    );
    const missing = [];
    if (!access.manageGuests) missing.push('manage guests');
    if (!access.changePrice) missing.push('change reservation prices');
    if (requiresReason && !access.manualFolio)
        missing.push('use the manual folio editor');
    return {
        canCommit: preview.can_import && !missing.length,
        requiresReason,
        missing,
    };
}
