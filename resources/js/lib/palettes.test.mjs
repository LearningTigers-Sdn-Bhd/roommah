import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { pmsPalettes } from './pms-palettes.ts';

const css = readFileSync(
    new URL('../../css/palettes.css', import.meta.url),
    'utf8',
);
const channel = (c) => {
    const v = c / 255;
    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
};
const luminance = (hex) => {
    const [r, g, b] = [1, 3, 5].map((i) =>
        channel(parseInt(hex.slice(i, i + 2), 16)),
    );
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const contrast = (a, b) => {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
};
// Light mode puts white text on the primary. Dark mode puts near-black (#0a0a0a) text on it.
await test('every palette has readable light and dark primaries', () => {
    for (const id of Object.keys(pmsPalettes)) {
        const block = css.match(
            new RegExp(`\\[data-palette='${id}'\\] \\{([^}]*)\\}`),
        );
        assert.ok(block, `${id} has a CSS block`);
        const light = block[1].match(
            /--palette-primary: (#[0-9A-Fa-f]{6})/,
        )?.[1];
        const dark = block[1].match(
            /--palette-primary-dark: (#[0-9A-Fa-f]{6})/,
        )?.[1];
        assert.ok(light && dark, `${id} sets both primaries`);
        assert.ok(
            contrast(light, '#FFFFFF') >= 4.5,
            `${id} light primary ${light} needs 4.5:1 with white`,
        );
        assert.ok(
            contrast(dark, '#0A0A0A') >= 4.5,
            `${id} dark primary ${dark} needs 4.5:1 with near-black`,
        );
    }
});

await test('the CSS has no palette the catalogue does not list', () => {
    const ids = [...css.matchAll(/:root\[data-palette='([a-z-]+)'\] \{/g)].map(
        (m) => m[1],
    );
    assert.deepEqual(ids.sort(), Object.keys(pmsPalettes).sort());
});
