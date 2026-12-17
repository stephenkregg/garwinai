// One-time migration used to make the legacy stylesheet (public/assets/css/app.css) theme-aware.
//
// Every hard-coded colour in a background, border or text declaration becomes
//     color-mix(in srgb, <original> var(--lm), <dark equivalent>)
// --lm is 100% in the light theme (so the original colour is used unchanged) and 0% in the
// dark theme (so the computed dark equivalent is used). See docs/design-system.md.
//
// Usage: node scripts/theme-codemod.js public/assets/css/app.css
// Already-migrated colours are skipped, so running it twice is safe. New CSS should use the
// design tokens (var(--onslo-*)) directly instead of relying on this script.
const fs = require('node:fs');

const file = process.argv[2];
if (!file) {
    console.error('Usage: node scripts/theme-codemod.js <css file>');
    process.exit(1);
}

const DARK = {
    card: [0x11, 0x17, 0x22],
    page: [0x08, 0x0c, 0x13],
    border: [0x25, 0x2f, 0x3d],
    text: [0xf4, 0xf7, 0xfb],
    text2: [0x9a, 0xa8, 0xb8],
};

const hex2 = (n) => Math.round(Math.max(0, Math.min(255, n))).toString(16).padStart(2, '0');
const toHex = ([r, g, b]) => `#${hex2(r)}${hex2(g)}${hex2(b)}`;
const mix = (a, b, t) => a.map((v, i) => v * (1 - t) + b[i] * t); // t = weight of b

function parse(token) {
    const named = { white: [255, 255, 255, 1], black: [0, 0, 0, 1] };
    if (named[token.toLowerCase()]) return named[token.toLowerCase()];
    let h = token.slice(1);
    if (h.length === 3 || h.length === 4) h = [...h].map((c) => c + c).join('');
    const n = (i) => parseInt(h.slice(i, i + 2), 16);
    return [n(0), n(2), n(4), h.length === 8 ? n(6) / 255 : 1];
}

function hsl([r, g, b]) {
    r /= 255; g /= 255; b /= 255;
    const max = Math.max(r, g, b), min = Math.min(r, g, b);
    const l = (max + min) / 2;
    const d = max - min;
    const s = d === 0 ? 0 : d / (1 - Math.abs(2 * l - 1));
    let h = 0;
    if (d !== 0) {
        if (max === r) h = ((g - b) / d) % 6;
        else if (max === g) h = (b - r) / d + 2;
        else h = (r - g) / d + 4;
        h *= 60;
        if (h < 0) h += 360;
    }
    return [h, s, l];
}

function fromHsl(h, s, l) {
    const c = (1 - Math.abs(2 * l - 1)) * s;
    const x = c * (1 - Math.abs(((h / 60) % 2) - 1));
    const m = l - c / 2;
    const [r, g, b] = h < 60 ? [c, x, 0] : h < 120 ? [x, c, 0] : h < 180 ? [0, c, x] : h < 240 ? [0, x, c] : h < 300 ? [x, 0, c] : [c, 0, x];
    return [(r + m) * 255, (g + m) * 255, (b + m) * 255];
}

const vivid = (rgb) => {
    const [h, s] = hsl(rgb);
    return fromHsl(h, Math.min(1, Math.max(s, 0.65)), 0.55);
};

/** Dark equivalent of a colour in a given role, or null to leave it alone. */
function darkFor(role, rgba) {
    const [r, g, b, a] = rgba;
    if (a < 1) return null; // translucent overlays and shadows already work on dark surfaces
    const rgb = [r, g, b];
    const [, s, l] = hsl(rgb);
    const neutral = s < 0.18 || l > 0.97;

    if (role === 'bg') {
        if (l < 0.55) return null; // buttons, chips and dark panels keep their colour
        if (neutral) {
            // Whites become cards; light greys become slightly raised surfaces.
            const t = Math.min(1, (1 - l) / 0.45);
            return toHex(mix(DARK.card, [0x34, 0x40, 0x52], t));
        }
        return toHex(mix(DARK.card, vivid(rgb), 0.16));
    }
    if (role === 'border') {
        if (l < 0.55) return null;
        if (neutral) return toHex(mix(DARK.border, [0x3a, 0x47, 0x59], Math.min(1, (1 - l) / 0.45)));
        return toHex(mix(DARK.card, vivid(rgb), 0.45));
    }
    // text
    if (l >= 0.75) return null; // light text sits on coloured backgrounds
    if (neutral) {
        if (l < 0.3) return toHex(mix(DARK.text, [0xd5, 0xde, 0xe9], l / 0.3));
        return toHex(mix(DARK.text2, [0x6f, 0x7d, 0x8f], Math.min(1, (l - 0.3) / 0.45)));
    }
    const [h, sat] = hsl(rgb);
    return l < 0.6 ? toHex(fromHsl(h, Math.min(1, sat), 0.66)) : null;
}

function roleOf(property) {
    if (property.startsWith('--')) {
        // Component-level surface variables (e.g. --gd-surface, --alert-soft) behave like backgrounds.
        // The core variables in :root (--surface, --page, ...) are redefined in onslo.css instead.
        return /^--[a-z0-9]+-(surface|hover|active|soft|bg)$/.test(property) ? 'bg' : null;
    }
    if (/^background/.test(property) || property === 'box-shadow' || property === 'accent-color') return 'bg';
    if (/^(border|outline|column-rule|text-decoration-color)/.test(property)) return 'border';
    if (/^(color|fill|stroke|caret-color|-webkit-text-fill-color)$/.test(property)) return 'text';
    return null;
}

const COLOR = /#[0-9a-fA-F]{8}\b|#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3,4}\b|\b(?:white|black)\b/g;
const DECLARATION = /([{;]\s*)([-a-z]+)(\s*:\s*)([^;{}]*)(?=[;}])/g;

let changed = 0;
const css = fs.readFileSync(file, 'utf8');
const output = css.replace(DECLARATION, (whole, lead, property, colon, value) => {
    const role = roleOf(property);
    if (!role || value.includes('color-mix(') || value.includes('url(')) return whole;
    const next = value.replace(COLOR, (token) => {
        const dark = darkFor(role, parse(token));
        if (!dark) return token;
        changed++;
        return `color-mix(in srgb, ${token} var(--lm), ${dark})`;
    });
    return lead + property + colon + next;
});
fs.writeFileSync(file, output);
console.log(`Theme-aware colours: ${changed}`);
