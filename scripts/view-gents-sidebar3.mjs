import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 365000 to 370000
console.log(content.slice(365000, 370000));
