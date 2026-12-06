import fs from 'fs';
let c = fs.readFileSync('public/index.php', 'utf8');
const target = "'Gastronomi', ";
if (!c.includes(target)) {
  console.error('Gastronomi not found!');
  process.exit(1);
}
c = c.replace(target, '');
fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Removed Gastronomi from $navbarCategories');
