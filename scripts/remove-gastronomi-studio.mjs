import fs from 'fs';
let c = fs.readFileSync('public/studio/index.php', 'utf8');
if (c.includes("'Gastronomi', ")) {
  c = c.replaceAll("'Gastronomi', ", '');
  fs.writeFileSync('public/studio/index.php', c, 'utf8');
  console.log('Removed Gastronomi from public/studio/index.php');
} else if (c.includes('"Gastronomi"')) {
  c = c.replaceAll('"Gastronomi", ', '').replaceAll('"Gastronomi"', '');
  fs.writeFileSync('public/studio/index.php', c, 'utf8');
  console.log('Removed "Gastronomi" from public/studio/index.php');
} else {
  console.log('Gastronomi not found in public/studio/index.php');
}
