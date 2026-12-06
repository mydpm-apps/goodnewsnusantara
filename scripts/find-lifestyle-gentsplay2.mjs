import fs from 'fs';
const c = fs.readFileSync('public/index.php', 'utf8');

const navIdx = c.indexOf('$navbarCategories =');
console.log('=== $navbarCategories ===');
console.log(c.slice(navIdx, navIdx + 900));

let idx = 0;
while ((idx = c.toLowerCase().indexOf('gentsplay', idx)) !== -1) {
  console.log(`=== gentsPlay at ${idx} ===`);
  console.log(c.slice(Math.max(0, idx - 150), idx + 450));
  idx += 9;
}
