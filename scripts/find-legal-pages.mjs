import fs from 'fs';
const c = fs.readFileSync('public/index.php', 'utf8');
for (const p of ["pageParam === 'privasi'", "pageParam === 'syarat'", "pageParam === 'pedoman'"]) {
  let idx = 0;
  while ((idx = c.indexOf(p, idx)) !== -1) {
    console.log(p, 'at:', idx);
    idx += p.length;
  }
}
