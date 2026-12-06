import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

const filterBlock = `          <!-- Filter Sub-Tab (Pill Buttons: Untuk Anda, Terbaru, Populer, Semua ∨) -->
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <a href="/gents?filter=untuk_anda" class="px-4 py-2 rounded-full text-xs font-black transition <?= ($feedFilter === 'untuk_anda' || empty($feedFilter)) ? 'bg-[#CC0000] text-white shadow-xs' : 'bg-white dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50' ?>">
                Untuk Anda
              </a>
              <a href="/gents?filter=terbaru" class="px-4 py-2 rounded-full text-xs font-black transition <?= ($feedFilter === 'terbaru') ? 'bg-[#CC0000] text-white shadow-xs' : 'bg-white dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50' ?>">
                Terbaru
              </a>
              <a href="/gents?filter=populer" class="px-4 py-2 rounded-full text-xs font-black transition <?= ($feedFilter === 'populer') ? 'bg-[#CC0000] text-white shadow-xs' : 'bg-white dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50' ?>">
                Populer
              </a>
            </div>

            <!-- Dropdown Filter Semua / Topik -->
            <div class="relative" x-data="{ open: false }">
              <a href="/gents" class="px-3.5 py-2 rounded-full text-xs font-bold bg-white dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 flex items-center gap-1.5 transition">
                <span><?= !empty($feedTopicFilter) ? htmlspecialchars('#' . $feedTopicFilter) : 'Semua' ?></span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
              </a>
            </div>
          </div>`;

console.log('Filter block exists:', content.includes(filterBlock));

if (content.includes(filterBlock)) {
  content = content.replace(filterBlock + '\n\n', '');
  // fallback if newline differs
  if (content.includes(filterBlock)) {
    content = content.replace(filterBlock, '');
  }
  fs.writeFileSync('public/index.php', content, 'utf8');
  console.log('✅ Filter sub-tab removed successfully');
} else {
  console.error('❌ Could not find exact filter block to remove');
  process.exit(1);
}
