import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 262000 to 264000
console.log(content.slice(262000, 264000));
