import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const startIdx = c.indexOf('Daftar Halaman');
const endIdx = c.indexOf('<footer', startIdx);

if (startIdx !== -1 && endIdx !== -1) {
  let legalSection = c.slice(startIdx, endIdx);

  legalSection = legalSection.replaceAll('border-l-4 border-red-600', 'border-b border-zinc-200 dark:border-zinc-800 pb-4');
  legalSection = legalSection.replaceAll('rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800/40', 'py-3 border-b border-zinc-100 dark:border-zinc-800/80');
  legalSection = legalSection.replaceAll('rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900', 'py-3 border-b border-zinc-100 dark:border-zinc-800/80');
  legalSection = legalSection.replaceAll('rounded-2xl border border-zinc-100 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-800/30', 'py-3 border-b border-zinc-100 dark:border-zinc-800/80');
  legalSection = legalSection.replaceAll('rounded-2xl border border-zinc-200/80 dark:border-zinc-800', 'py-3 border-b border-zinc-100 dark:border-zinc-800/80');

  c = c.slice(0, startIdx) + legalSection + c.slice(endIdx);
  fs.writeFileSync('public/index.php', c, 'utf8');
  console.log('Successfully flattened all inner card boxes in legal pages.');
} else {
  console.error('Bounds not found:', startIdx, endIdx);
  process.exit(1);
}
