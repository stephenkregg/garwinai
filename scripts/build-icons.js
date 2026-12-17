// Builds resources/views/partials/icons.php from lucide-static: ONSLO icon key => Lucide icon.
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..');
const dir = path.join(root, 'node_modules/lucide-static/icons');
const map = {
  dashboard: 'layout-dashboard', assistant: 'sparkles', storage: 'hard-drive', drive: 'hard-drive',
  calendar: 'calendar', messenger: 'message-square', 'mail-new': 'mail', 'mail-read': 'mail-open',
  priority: 'flag', compose: 'pen-line', wordbase: 'file-text', spreadsheets: 'sheet', codebase: 'code-xml',
  info: 'info', upload: 'upload', check: 'check', music: 'music', video: 'video', pdf: 'file-type', archive: 'archive',
  file: 'file', cut: 'scissors', paste: 'clipboard-paste', duplicate: 'copy-plus', external: 'external-link',
  'view-list': 'list', 'view-small': 'grid-3x3', 'view-medium': 'layout-grid', 'view-large': 'grid-2x2', 'view-jumbo': 'square',
  'folder-plus': 'folder-plus', image: 'image', download: 'download', appzone: 'store', developer: 'code', app: 'app-window',
  billing: 'credit-card', settings: 'settings', help: 'circle-help', terminal: 'square-terminal', activity: 'activity',
  lock: 'shield', admin: 'shield-check', users: 'users', pin: 'pin', chevron: 'chevron-right', sidebar: 'panel-left',
  logout: 'log-out', eye: 'eye', bell: 'bell', headset: 'headset', robot: 'bot', gear: 'settings', search: 'search',
  apps: 'layout-grid', widgets: 'layout-panel-left', more: 'ellipsis-vertical', copy: 'copy', trash: 'trash-2', pencil: 'pencil',
  play: 'play', close: 'x', pages: 'files', overview: 'chart-column', clock: 'clock', weather: 'cloud-sun', note: 'sticky-note',
  window: 'app-window-mac', link: 'link', home: 'house', star: 'star', heart: 'heart', globe: 'globe', folder: 'folder',
  team: 'users-round', welcome: 'hand', up: 'chevron-up', down: 'chevron-down', resize: 'maximize-2',
  // Design-system and dashboard icons
  sun: 'sun', moon: 'moon', plus: 'plus', 'arrow-right': 'arrow-right', 'arrow-up-right': 'arrow-up-right',
  'trending-up': 'trending-up', 'trending-down': 'trending-down', 'folder-kanban': 'folder-kanban', 'calendar-clock': 'calendar-clock',
  'calendar-plus': 'calendar-plus', package: 'package', 'pie-chart': 'chart-pie', 'line-chart': 'chart-line', inbox: 'inbox',
  'alert-triangle': 'triangle-alert', 'check-circle': 'circle-check', 'x-circle': 'circle-x', filter: 'list-filter',
  'more-horizontal': 'ellipsis', 'log-in': 'log-in', 'user-plus': 'user-plus', 'menu': 'menu', 'chevron-right': 'chevron-right',
  'chevron-left': 'chevron-left', 'refresh': 'refresh-cw', 'zap': 'zap', 'layers': 'layers', 'database': 'database',
};
let out = "<?php\n\ndeclare(strict_types=1);\n\n/**\n * Stroke icons (24x24) used across ONSLO. Returns name => SVG inner markup.\n * Generated from Lucide (lucide-static, ISC licence) by scripts/build-assets.js; see docs/design-system.md.\n */\nreturn [\n";
for (const [key, lucide] of Object.entries(map)) {
  const file = path.join(dir, lucide + '.svg');
  if (!fs.existsSync(file)) { console.error('missing', lucide); process.exitCode = 1; continue; }
  const svg = fs.readFileSync(file, 'utf8');
  const inner = svg.replace(/<!--[\s\S]*?-->/g, '').replace(/^[\s\S]*?<svg[^>]*>/, '').replace(/<\/svg>[\s\S]*$/, '')
    .replace(/\s*\n\s*/g, '').replace(/'/g, "\\'");
  out += `    '${key}' => '${inner}',\n`;
}
out += "];\n";
fs.writeFileSync(path.join(root, 'resources/views/partials/icons.php'), out);
console.log('icons:', Object.keys(map).length);
