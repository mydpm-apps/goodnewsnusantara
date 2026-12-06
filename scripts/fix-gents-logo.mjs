import fs from 'fs';
let c = fs.readFileSync('public/index.php', 'utf8');
const target = "$isGnnOnly = $brand['is_gnn_only'];";
if (c.includes(target) && !c.includes("stripos($_SERVER['HTTP_HOST'] ?? '', 'gents.my.id')")) {
  c = c.replace(target, target + "\nif (stripos($_SERVER['HTTP_HOST'] ?? '', 'gents.my.id') !== false) { $isGnnOnly = false; }");
  fs.writeFileSync('public/index.php', c, 'utf8');
  console.log('Forced $isGnnOnly = false on gents.my.id');
}
