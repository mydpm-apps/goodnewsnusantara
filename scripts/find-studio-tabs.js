import fs from 'fs';
const studio = fs.readFileSync('public/studio/index.php', 'utf8');
const lines = studio.split('\n');
console.log('--- Lines 7950-8000 of studio/index.php ---');
console.log(lines.slice(7930, 7980).join('\n'));
