import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 374000 to 379000
console.log(content.slice(374000, 379000));
