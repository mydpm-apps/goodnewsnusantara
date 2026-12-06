import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

// Replace the .gnn-legal-grid style block with orientation-based rules
const oldStyleBlock = `<style>
  .gnn-legal-grid { display: grid; grid-template-columns: 1fr; gap: 1.5rem; align-items: start; }
  @media (min-width: 768px) {
    .gnn-legal-grid { display: grid; grid-template-columns: 280px minmax(0, 1fr); gap: 2rem; }
  }
</style>`;

const newStyleBlock = `<style>
  .gnn-legal-grid { display: grid; grid-template-columns: 1fr; gap: 1.5rem; align-items: start; }
  @media (orientation: landscape) {
    .gnn-legal-grid { grid-template-columns: 280px minmax(0, 1fr); gap: 2rem; }
  }
  @media (orientation: portrait) {
    .gnn-legal-grid { grid-template-columns: 1fr; gap: 1.5rem; }
  }
</style>`;

c = c.replace(oldStyleBlock, newStyleBlock);
// Remove inline style from .gnn-legal-grid so media queries control it cleanly
c = c.replace(
  '<div class="gnn-legal-grid" style="display:grid;grid-template-columns:280px minmax(0,1fr);gap:2rem;align-items:start;">',
  '<div class="gnn-legal-grid">'
);

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Updated .gnn-legal-grid to use orientation: landscape (desktop) / portrait (mobile).');
