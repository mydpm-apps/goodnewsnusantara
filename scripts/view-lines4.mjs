import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print lines 4520 to 4620
const lines = content.split('\n');
console.log(lines.slice(4520, 4620).join('\n'));
