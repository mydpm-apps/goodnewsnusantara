import fs from 'fs';
const c = fs.readFileSync('public/index.php', 'utf8');
const i = c.indexOf('<meta name="description"');
console.log('--- META DESCRIPTION ---');
console.log(c.slice(Math.max(0, i - 300), i + 500));
const f = c.indexOf('rel="icon"');
console.log('--- FAVICON ---');
console.log(c.slice(Math.max(0, f - 200), f + 300));
