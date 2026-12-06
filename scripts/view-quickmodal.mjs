import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 818400 to 822500 (modalGentQuick)
console.log(content.slice(818400, 822500));
