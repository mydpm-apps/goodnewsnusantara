// check_strings.js
const fs = require('fs');
const content = fs.readFileSync('public/index.php', 'utf8');

console.log('Query feedsList includes u.verified_badge:', content.includes('u.verified_badge,'));
console.log('recHandle array includes admin:', content.includes("in_array(strtolower($recHandle), ['gents', 'admin'"));
console.log('Rec query logged-in present:', content.includes("WHERE u.id != ? AND u.status IN ('active','approved','')"));
