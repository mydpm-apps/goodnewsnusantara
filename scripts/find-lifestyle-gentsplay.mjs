import fs from 'fs';
const c = fs.readFileSync('public/index.php', 'utf8');

const i1 = c.indexOf('Lifestyle');
console.log('=== Lifestyle ===');
console.log(c.slice(Math.max(0, i1 - 100), i1 + 400));

const i2 = c.indexOf('gentsPlay');
console.log('=== gentsPlay ===');
console.log(c.slice(Math.max(0, i2 - 100), i2 + 800));
