import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');
const lines = content.split('\n');
console.log('LIMIT 50 line:', lines[3260]);
