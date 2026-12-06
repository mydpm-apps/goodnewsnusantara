import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 116000 to 122000
console.log(content.slice(116000, 122000));
