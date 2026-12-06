import fs from 'fs';
let c = fs.readFileSync('public/index.php', 'utf8');
c = c.replace(
  '<div class="gnn-legal-grid">',
  '<div class="gnn-legal-grid" style="display:grid;grid-template-columns:280px minmax(0,1fr);gap:2rem;align-items:start;">'
);
fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Added inline grid style to .gnn-legal-grid');
