import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 279500 to 284000
console.log(content.slice(279500, 284000));
