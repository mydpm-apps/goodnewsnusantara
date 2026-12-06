import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 122000 to 127000 (search bar implementation)
console.log(content.slice(122000, 127000));
