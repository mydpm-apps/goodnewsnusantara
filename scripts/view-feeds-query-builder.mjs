import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print lines around 211800 to 218000
console.log(content.slice(211800, 218000));
