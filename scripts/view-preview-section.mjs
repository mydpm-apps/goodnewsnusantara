import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 277000 to 280000
console.log(content.slice(277000, 280000));
