import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

const targetPagination = `                <!-- Paginasi Geser Kiri / Kanan -->
                <?php if ($totalPages > 1): ?>
                  <div class="mt-8 pt-5 border-t border-zinc-100 dark:border-zinc-800 flex items-center justify-between gap-3 flex-wrap">
                    <div class="text-xs font-semibold text-zinc-500">
                      Halaman <span class="font-bold text-zinc-900 dark:text-white"><?= $currentPage ?></span> dari <span class="font-bold text-zinc-900 dark:text-white"><?= $totalPages ?></span>
                      <span class="text-zinc-400 ml-1">(<?= $totalArticles ?> Total Artikel)</span>
                    </div>

                    <div class="flex items-center gap-2">
                      <!-- Tombol Geser Kiri (Sebelumnya) -->
                      <?php if ($currentPage > 1): ?>
                        <a href="<?= $authorBaseUrl ?>?tab=articles&sort=<?= urlencode($sortFilter) ?>&page=<?= $currentPage - 1 ?>" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 text-xs font-bold text-zinc-700 dark:text-zinc-200 hover:bg-zinc-50 dark:hover:bg-zinc-700 transition shadow-2xs hover:text-[#CC0000]">
                          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                          <span>Sebelumnya</span>
                        </a>
                      <?php else: ?>
                        <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-zinc-100 dark:bg-zinc-800/40 border border-zinc-200/60 dark:border-zinc-800 text-xs font-bold text-zinc-400 cursor-not-allowed opacity-60">
                          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                          <span>Sebelumnya</span>
                        </span>
                      <?php endif; ?>

                      <!-- Tombol Geser Kanan (Selanjutnya) -->
                      <?php if ($currentPage < $totalPages): ?>
                        <a href="<?= $authorBaseUrl ?>?tab=articles&sort=<?= urlencode($sortFilter) ?>&page=<?= $currentPage + 1 ?>" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 text-xs font-bold text-zinc-700 dark:text-zinc-200 hover:bg-zinc-50 dark:hover:bg-zinc-700 transition shadow-2xs hover:text-[#CC0000]">
                          <span>Selanjutnya</span>
                          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </a>
                      <?php else: ?>
                        <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-zinc-100 dark:bg-zinc-800/40 border border-zinc-200/60 dark:border-zinc-800 text-xs font-bold text-zinc-400 cursor-not-allowed opacity-60">
                          <span>Selanjutnya</span>
                          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </span>
                      <?php endif; ?>
                    </div>
                  </div>
                <?php endif; ?>`;

const enhancedPagination = `                <!-- Paginasi Geser Kiri / Kanan (10 Artikel per Halaman) -->
                <?php if ($totalPages > 1): ?>
                  <div class="mt-8 pt-5 border-t border-zinc-200 dark:border-zinc-800 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="text-xs font-medium text-zinc-500 order-2 sm:order-1 text-center sm:text-left">
                      Menampilkan <span class="font-bold text-zinc-900 dark:text-white"><?= min($totalArticles, $offset + 1) ?>-<?= min($totalArticles, $offset + count($pagedAuthorArticles)) ?></span> dari <span class="font-bold text-zinc-900 dark:text-white"><?= number_format($totalArticles) ?></span> Artikel (Hal. <span class="font-bold text-[#CC0000]"><?= $currentPage ?></span>/<?= $totalPages ?>)
                    </div>

                    <div class="flex items-center gap-2 order-1 sm:order-2">
                      <!-- Tombol Geser Kiri (Sebelumnya) -->
                      <?php if ($currentPage > 1): ?>
                        <a href="<?= $authorBaseUrl ?>?tab=articles&sort=<?= urlencode($sortFilter) ?>&page=<?= $currentPage - 1 ?>" 
                           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 text-xs font-bold text-zinc-800 dark:text-zinc-200 hover:bg-red-50 hover:border-[#CC0000] hover:text-[#CC0000] dark:hover:bg-red-950/40 transition shadow-2xs group"
                           title="Halaman Sebelumnya">
                          <svg class="w-4 h-4 stroke-[2.5] text-zinc-500 group-hover:text-[#CC0000] transition-transform group-hover:-translate-x-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                          <span>Sebelumnya</span>
                        </a>
                      <?php else: ?>
                        <span class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-zinc-100 dark:bg-zinc-800/40 border border-zinc-200 dark:border-zinc-800 text-xs font-bold text-zinc-400 cursor-not-allowed select-none opacity-50">
                          <svg class="w-4 h-4 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                          <span>Sebelumnya</span>
                        </span>
                      <?php endif; ?>

                      <!-- Indikator Halaman Pill -->
                      <div class="px-3 py-1.5 rounded-lg bg-zinc-100 dark:bg-zinc-800 text-xs font-black text-zinc-700 dark:text-zinc-200 min-w-[50px] text-center border border-zinc-200/60 dark:border-zinc-700">
                        <?= $currentPage ?> / <?= $totalPages ?>
                      </div>

                      <!-- Tombol Geser Kanan (Selanjutnya) -->
                      <?php if ($currentPage < $totalPages): ?>
                        <a href="<?= $authorBaseUrl ?>?tab=articles&sort=<?= urlencode($sortFilter) ?>&page=<?= $currentPage + 1 ?>" 
                           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 text-xs font-bold text-zinc-800 dark:text-zinc-200 hover:bg-red-50 hover:border-[#CC0000] hover:text-[#CC0000] dark:hover:bg-red-950/40 transition shadow-2xs group"
                           title="Halaman Selanjutnya">
                          <span>Selanjutnya</span>
                          <svg class="w-4 h-4 stroke-[2.5] text-zinc-500 group-hover:text-[#CC0000] transition-transform group-hover:translate-x-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </a>
                      <?php else: ?>
                        <span class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-zinc-100 dark:bg-zinc-800/40 border border-zinc-200 dark:border-zinc-800 text-xs font-bold text-zinc-400 cursor-not-allowed select-none opacity-50">
                          <span>Selanjutnya</span>
                          <svg class="w-4 h-4 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </span>
                      <?php endif; ?>
                    </div>
                  </div>
                <?php endif; ?>`;

if (content.includes(targetPagination)) {
  content = content.replace(targetPagination, enhancedPagination);
  fs.writeFileSync('public/index.php', content, 'utf8');
  console.log('SUCCESS: Enhanced pagination buttons in public/index.php');
} else {
  console.log('Notice: targetPagination not found directly, checking differences...');
}
