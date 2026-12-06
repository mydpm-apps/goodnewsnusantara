import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Lines 4240 to 4270
const lines = content.split('\n');
console.log(lines.slice(4240, 4270).join('\n'));
