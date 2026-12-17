const fs = require('node:fs');
const path = require('node:path');

const root = path.join(__dirname, '..');

/** Third-party files served from our own domain (the CSP only allows 'self'). */
const copies = [
    [require.resolve('bootstrap/dist/css/bootstrap.min.css'), 'public/assets/css/bootstrap.min.css'],
    [path.join(root, 'node_modules/chart.js/dist/chart.umd.min.js'), 'public/assets/vendor/chart.umd.min.js'],
    [path.join(path.join(root, 'node_modules/@fontsource-variable/inter'), 'files/inter-latin-wght-normal.woff2'), 'public/assets/fonts/inter-latin-wght-normal.woff2'],
    [path.join(path.join(root, 'node_modules/@fontsource-variable/inter'), 'files/inter-latin-ext-wght-normal.woff2'), 'public/assets/fonts/inter-latin-ext-wght-normal.woff2'],
];

for (const [source, target] of copies) {
    const destination = path.join(root, target);
    fs.mkdirSync(path.dirname(destination), { recursive: true });
    fs.copyFileSync(source, destination);
    console.log(`Built ${target}`);
}

// Lucide icon map for resources/views/partials/icons.php.
require('./build-icons.js');
