import fs from 'fs';
const c = fs.readFileSync('public/index.php', 'utf8');
let idx = 0;
while ((idx = c.indexOf('Tentang Gents Platform', idx)) !== -1) {
  console.log('At:', idx, c.slice(Math.max(0, idx - 80), idx + 80).replace(/\n/g, ' '));
  idx += 22;
}
