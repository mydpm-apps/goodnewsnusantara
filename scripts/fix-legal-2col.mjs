import fs from 'fs';
let c = fs.readFileSync('public/index.php', 'utf8');
c = c.replace(
  '<aside class="lg:col-span-4 xl:col-span-3 lg:sticky lg:top-20 z-10">',
  '<aside class="md:col-span-4 lg:col-span-3 md:sticky md:top-20 z-10">'
);
c = c.replace(
  '<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 sm:gap-8 items-start">',
  '<div class="grid grid-cols-1 md:grid-cols-12 gap-6 sm:gap-8 items-start">'
);
c = c.replace(
  '<div class="lg:col-span-8 xl:col-span-9',
  '<div class="md:col-span-8 lg:col-span-9'
);
fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Updated legal pages to 2-column md:grid-cols-12 layout');
