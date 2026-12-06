import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 52500 to 53500
console.log(content.slice(52500, 53500));
