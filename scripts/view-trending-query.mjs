import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 360000 to 365000 (trending24h query)
const pos = content.indexOf('$trending24h = [];');
console.log(content.slice(pos, pos + 2200));
