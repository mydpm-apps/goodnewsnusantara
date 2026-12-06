import fs from 'fs';
const c = fs.readFileSync('public/index.php', 'utf8');
const i = c.indexOf('foreach ($feedsList');
console.log('Index:', i);
if (i !== -1) console.log(c.slice(i - 500, i + 100));
