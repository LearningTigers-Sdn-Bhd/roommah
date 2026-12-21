import assert from 'node:assert/strict';
import test from 'node:test';
import { collectTotal } from './check-in-money.ts';

const tax = (taxId, amount, payableOnMaster = false) => ({
    taxId,
    name: 'Tax',
    amount,
    exempt: false,
    waivedBy: null,
    chargedTo: payableOnMaster ? 'On the master folio' : null,
    payableOnMaster,
    waivable: true,
});
const charge = (codeId, amount, holdsTaxes, folio = 'unit') => ({
    codeId,
    name: 'Charge',
    amount,
    holdsTaxes,
    folio,
    payable: true,
});
const unit = {
    taxes: [tax(1, '10.00'), tax(2, '5.00', true)],
    charges: [charge(7, '200.00', true), charge(8, '30.00', false, 'master')],
    chargesPaid: '50.00',
    masterOwed: '40.00',
    deposit: '100.00',
};
const ticks = (charges, taxes = {}, deposit = false) => ({
    charges,
    taxes,
    deposit,
});

await test('collect total follows what the server records', () => {
    // Master taxes are not ticked for you.
    assert.equal(collectTotal([unit], ticks([])), '10.00');
    assert.equal(collectTotal([unit], ticks([], { 2: true }, true)), '115.00');
    // A room charge holds the taxes, and what is already paid comes off.
    assert.equal(collectTotal([unit], ticks([7])), '150.00');
    // The master part never passes what the master still owes.
    assert.equal(collectTotal([unit, unit], ticks([8], { 1: false })), '40.00');
});
