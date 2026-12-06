import fs from 'fs';
const c = fs.readFileSync('public/index.php', 'utf8');

for (const term of ['$pageDesc =', '$faviconHref =', 'Redaksi Good News Nusantara']) {
  let idx = 0;
  while ((idx = c.indexOf(term, idx)) !== -1) {
    console.log(`=== ${term} at ${idx} ===`);
    console.log(c.slice(Math.max(0, idx - 80), idx + 250));
    idx += term.length;
  }
}
