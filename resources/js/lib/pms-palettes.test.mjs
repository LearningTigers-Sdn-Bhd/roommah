import assert from 'node:assert/strict';
import { test } from 'node:test';
import { pmsPalettes } from './pms-palettes.ts';

await test('PMS palettes have stable distinct choices separate from the public brand', () => {
    const ids = Object.keys(pmsPalettes);
    assert.equal(ids.length, 15);
    assert.ok(!ids.includes('horizon'));
    const ramps = new Set();
    for (const [id, { name, swatches }] of Object.entries(pmsPalettes)) {
        assert.equal(id, name.toLowerCase().replaceAll(' ', '-'));
        assert.ok(swatches.length >= 4 && swatches.length <= 6);
        assert.equal(new Set(swatches).size, swatches.length);
        for (const hex of swatches) {
            assert.match(hex, /^#[0-9a-f]{6}$/i);
        }
        ramps.add(swatches.join());
    }
    assert.equal(ramps.size, ids.length);
});
