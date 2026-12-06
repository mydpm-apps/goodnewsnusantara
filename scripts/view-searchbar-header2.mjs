import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 110000 to 116000
console.log(content.slice(110000, 116000));
