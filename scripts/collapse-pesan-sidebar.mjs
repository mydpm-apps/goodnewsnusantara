import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

// When $viewParam === 'messages', collapse the left sidebar labels to icon-only so DM columns 2 & 3 fit comfortably
const oldSidebar = `<aside class="hidden md:block md:col-span-2 lg:col-span-3">`;
const newSidebar = `<aside class="hidden md:block <?= ($viewParam === 'messages') ? 'md:col-span-1 lg:col-span-1' : 'md:col-span-2 lg:col-span-3' ?>">`;

if (c.includes(oldSidebar)) {
  c = c.replace(oldSidebar, newSidebar);
  // Also hide text labels inside that sidebar when $viewParam === 'messages'
  c = c.replaceAll(
    '<span class="hidden lg:inline">',
    '<span class="<?= ($viewParam === \'messages\') ? \'hidden\' : \'hidden lg:inline\' ?>">'
  );
  console.log('Collapsed left sidebar to icon-only on /pesan.');
} else {
  console.log('oldSidebar not found, skipping.');
}

fs.writeFileSync('public/index.php', c, 'utf8');
