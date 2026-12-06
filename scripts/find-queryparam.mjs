import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Find how search queries are processed currently in index.php
let idx = 0;
while ((idx = content.indexOf('$queryParam', idx)) !== -1) {
  console.log('$queryParam at:', idx);
  console.log(content.slice(Math.max(0, idx - 50), idx + 200));
  idx += 11;
}
