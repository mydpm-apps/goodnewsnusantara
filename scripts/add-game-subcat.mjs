import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Add 'Game' to $navbarCategories['Lifestyle']
const oldLifestyle = `'Lifestyle'  => ['Religi', 'Pariwisata', 'Gastronomi', 'Olahraga', 'Kuliner', 'Film', 'Musik', 'Fiksi', 'Kesehatan', 'Entertainment']`;
const newLifestyle = `'Lifestyle'  => ['Religi', 'Pariwisata', 'Gastronomi', 'Olahraga', 'Kuliner', 'Film', 'Musik', 'Fiksi', 'Kesehatan', 'Entertainment', 'Game']`;
if (!content.includes(oldLifestyle)) {
  console.error('oldLifestyle NOT found!');
  process.exit(1);
}
content = content.replace(oldLifestyle, newLifestyle);

// 2. Add 'game' to Lifestyle compatibility filter
const oldCompat = `['religi', 'pariwisata', 'wisata', 'gastronomi', 'olahraga', 'kuliner', 'film', 'musik', 'fiksi', 'kesehatan', 'entertainment']`;
const newCompat = `['religi', 'pariwisata', 'wisata', 'gastronomi', 'olahraga', 'kuliner', 'film', 'musik', 'fiksi', 'kesehatan', 'entertainment', 'game']`;
if (!content.includes(oldCompat)) {
  console.error('oldCompat NOT found!');
  process.exit(1);
}
content = content.replace(oldCompat, newCompat);

// 3. Add 'game' to SECTION GENTSPLAY query
const oldGP = `(LOWER(category) IN ('film','fiksi','musik','entertainment') OR LOWER(sub_category) IN ('film','fiksi','musik','entertainment'))`;
const newGP = `(LOWER(category) IN ('film','fiksi','musik','entertainment','game') OR LOWER(sub_category) IN ('film','fiksi','musik','entertainment','game'))`;
if (!content.includes(oldGP)) {
  console.error('oldGP NOT found!');
  process.exit(1);
}
content = content.replace(oldGP, newGP);

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('Successfully added Game subcategory to Lifestyle and gentsPlay!');
