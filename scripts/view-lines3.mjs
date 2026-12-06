import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print lines 4420 to 4520
const lines = content.split('\n');
console.log(lines.slice(4420, 4520).join('\n'));
