import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');
const lines = content.split('\n');
// Find feeds routing in the PHP - the actual router section
console.log(lines.slice(480, 560).join('\n'));
