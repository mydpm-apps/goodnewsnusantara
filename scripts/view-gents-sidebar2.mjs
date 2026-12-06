import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 358000 to 365000
console.log(content.slice(358000, 365000));
