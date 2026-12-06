import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 308000 to 316000
console.log(content.slice(308000, 316000));
