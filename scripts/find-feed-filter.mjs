import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Find feedFilter logic and where feeds query is built
let idx = 0;
while ((idx = content.indexOf('$feedFilter', idx)) !== -1) {
  console.log('$feedFilter at:', idx);
  console.log(content.slice(Math.max(0, idx - 50), idx + 250));
  idx += 11;
}
