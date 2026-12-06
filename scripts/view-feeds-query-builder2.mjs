import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print lines around 218000 to 224000
console.log(content.slice(218000, 224000));
