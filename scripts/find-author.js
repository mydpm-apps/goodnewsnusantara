import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');
const norm = content.replace(/\r\n/g, '\n');
const idx1 = norm.indexOf('Profile Info Container');
const idx2 = norm.indexOf('<!-- Bio Quote -->');
console.log('idx1:', idx1, 'idx2:', idx2);
const slice = norm.substring(idx1, idx2);
console.log(JSON.stringify(slice));
