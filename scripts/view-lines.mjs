import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print lines 4110 to 4180
const lines = content.split('\n');
console.log(lines.slice(4105, 4175).join('\n'));
