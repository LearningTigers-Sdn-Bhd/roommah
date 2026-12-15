import assert from 'node:assert/strict';
import { test } from 'node:test';
import { formatMoney, moneyValue } from './format-money.ts';
import { formatDate } from './format-date.ts';

await test('money preserves exact digits and removes only insignificant currency zeros', () => {
    assert.equal(
        formatMoney('9007199254740993.01', 'MYR', 2),
        'MYR 9,007,199,254,740,993.01',
    );
    assert.equal(formatMoney('-1234.5', 'USD', 2), 'USD -1,234.50');
    assert.equal(moneyValue('5400.00', 0), '5400');
    assert.equal(formatMoney('1234.5000', 'CLF', 4), 'CLF 1,234.5000');
    assert.equal(moneyValue('0.50', 0), '0.5');
});

await test('stay dates remain civil dates; timestamps cross midnight in the property zone', () => {
    assert.equal(formatDate('2026-07-01'), '1 Jul 2026');
    assert.match(
        formatDate('2026-07-01T18:00:00Z', 'Asia/Kuala_Lumpur'),
        /2 Jul 2026.*02:00/,
    );
    assert.throws(() => formatDate('2026-07-01T18:00:00Z'), RangeError);
});
