import assert from 'node:assert/strict';
import { test } from 'node:test';
import { importEligibility } from './import-eligibility.ts';

const access = { manageGuests: true, changePrice: true, manualFolio: false };
const booking = { can_import: true, rows: [{ outcome: 'booking' }] };

await test('a past stay anywhere in the file needs manual folio access and a reason', () => {
    for (const outcome of ['past_in_house', 'past_checked_out']) {
        const mixed = { ...booking, rows: [...booking.rows, { outcome }] };
        const authorized = importEligibility(mixed, {
            ...access,
            manualFolio: true,
        });

        assert.equal(importEligibility(mixed, access).canCommit, false);
        assert.equal(authorized.canCommit, true);
        assert.equal(authorized.requiresReason, true);
    }
});

await test('preview approval and both guest and price permissions are needed even for ordinary bookings', () => {
    const refused = { ...booking, can_import: false };

    assert.equal(importEligibility(refused, access).canCommit, false);
    assert.equal(
        importEligibility(booking, { ...access, manageGuests: false })
            .canCommit,
        false,
    );
    assert.equal(
        importEligibility(booking, { ...access, changePrice: false }).canCommit,
        false,
    );
    assert.equal(importEligibility(booking, access).canCommit, true);
    assert.equal(importEligibility(booking, access).requiresReason, false);
});
