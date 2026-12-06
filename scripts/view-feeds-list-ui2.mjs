import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print lines around 325000 to 335000
console.log(content.slice(325000, 335000));
