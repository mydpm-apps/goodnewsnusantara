import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Print around 295000 to 305000 (feeds search or routing)
console.log(content.slice(295000, 305000));
