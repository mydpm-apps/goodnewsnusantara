import fs from 'fs';
let c = fs.readFileSync('public/api/write_article_form.php', 'utf8');
if (c.includes("'Gastronomi', ")) {
  c = c.replaceAll("'Gastronomi', ", '');
  fs.writeFileSync('public/api/write_article_form.php', c, 'utf8');
  console.log('Removed Gastronomi from write_article_form.php');
} else {
  console.log('Gastronomi not found in write_article_form.php');
}
