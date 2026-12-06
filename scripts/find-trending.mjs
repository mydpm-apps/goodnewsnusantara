import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Find TRENDING section
let idx = 0;
while ((idx = content.indexOf('TRENDING', idx)) !== -1) {
  console.log('TRENDING at:', idx);
  console.log(content.slice(Math.max(0, idx - 100), idx + 400));
  idx += 8;
}
