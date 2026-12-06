import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const targetGrid = '<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 sm:gap-6 items-start">';
const newGrid = `<style>
  .gnn-legal-grid { display: grid; grid-template-columns: 1fr; gap: 1.5rem; align-items: start; }
  @media (min-width: 768px) {
    .gnn-legal-grid { display: grid; grid-template-columns: 280px minmax(0, 1fr); gap: 2rem; }
  }
</style>
<div class="gnn-legal-grid">`;

if (!c.includes(targetGrid)) {
  console.error('targetGrid NOT found!');
  process.exit(1);
}
c = c.replace(targetGrid, newGrid);

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Applied explicit CSS grid (.gnn-legal-grid) for 2-column legal layout.');
