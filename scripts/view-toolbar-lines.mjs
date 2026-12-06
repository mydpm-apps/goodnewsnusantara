import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Lines 4270 to 4330
const lines = content.split('\n');
console.log(lines.slice(4265, 4325).join('\n'));
