import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 106000 to 110000 (Header Search button and Search Bar)
console.log(content.slice(106000, 110000));
