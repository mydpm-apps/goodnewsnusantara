import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print lines 4340 to 4420
const lines = content.split('\n');
console.log(lines.slice(4340, 4420).join('\n'));
