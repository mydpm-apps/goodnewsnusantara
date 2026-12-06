import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 353400 to 358000
console.log(content.slice(353400, 358000));
