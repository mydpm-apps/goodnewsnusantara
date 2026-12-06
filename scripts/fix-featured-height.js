import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

const oldLeft = `<div class="md:col-span-6">
                    <a href="<?= getArticleUrl($ktFeatured) ?>" class="group relative block w-full h-full min-h-[280px] sm:min-h-[380px] rounded-xl overflow-hidden bg-zinc-900 shadow-sm">`;

const newLeft = `<div class="md:col-span-6 relative min-h-[260px]">
                    <a href="<?= getArticleUrl($ktFeatured) ?>" class="group relative md:absolute md:inset-0 block w-full h-full rounded-xl overflow-hidden bg-zinc-900 shadow-sm">`;

const oldLeftLing = `<div class="md:col-span-6">
                    <a href="<?= getArticleUrl($lingFeatured) ?>" class="group relative block w-full h-full min-h-[280px] sm:min-h-[380px] rounded-xl overflow-hidden bg-zinc-900 shadow-sm">`;

const newLeftLing = `<div class="md:col-span-6 relative min-h-[260px]">
                    <a href="<?= getArticleUrl($lingFeatured) ?>" class="group relative md:absolute md:inset-0 block w-full h-full rounded-xl overflow-hidden bg-zinc-900 shadow-sm">`;

let changed = 0;
if (content.includes(oldLeft)) {
  content = content.replace(oldLeft, newLeft);
  changed++;
}
if (content.includes(oldLeftLing)) {
  content = content.replace(oldLeftLing, newLeftLing);
  changed++;
}

console.log('Replaced sections:', changed);
if (changed === 0) process.exit(1);

fs.writeFileSync('public/index.php', content, 'utf8');
