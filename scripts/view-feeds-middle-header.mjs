import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print lines around 300000 to 308000
console.log(content.slice(300000, 308000));
