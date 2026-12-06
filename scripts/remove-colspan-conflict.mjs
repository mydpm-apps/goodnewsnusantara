import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

c = c.replace(
  '<aside class="lg:col-span-4 xl:col-span-3 lg:sticky lg:top-20 z-10">',
  '<aside class="w-full md:sticky md:top-20 z-10">'
);
c = c.replace(
  '<main class="lg:col-span-8 xl:col-span-9 bg-white dark:bg-zinc-900',
  '<main class="w-full min-w-0 bg-white dark:bg-zinc-900'
);

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Removed conflicting col-span-4 / col-span-8 from .gnn-legal-grid children.');
