import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print lines around 310000 to 325000 (feeds header, tabs, search display)
console.log(content.slice(310000, 318000));
