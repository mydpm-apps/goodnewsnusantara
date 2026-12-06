import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Target 1: Halaman Feed / Gents Utama
const target1 = `                      <!-- Baris 1: Nama, Badge, [100k] Insight Akun, >Topik, dan Titik 3 -->
                      <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex items-center flex-wrap gap-x-2 gap-y-0.5">
                          <a href="/profil/<?= urlencode($fUser) ?>" class="font-extrabold text-[15px] text-zinc-900 dark:text-zinc-100 hover:underline truncate">
                            <?= htmlspecialchars($fAuthor) ?>
                          </a>

                          <?php if ($fAuthorBadge !== 'none'): ?>
                            <?= renderVerifiedBadge($fAuthorBadge, 'w-4 h-4') ?>
                          <?php endif; ?>

                          <!-- Pill Insight Akun Total: bling tier-based -->
                          <?php
                $pillVal = $fAuthorTotalViews ?: $fViews;
                if (function_exists('fmtViews')) {
                    $pillText = fmtViews($pillVal);
                } else {
                    $pillText = $pillVal >= 1000000 ? round($pillVal / 1000000, 1) . 'M' : ($pillVal >= 1000 ? round($pillVal / 1000, 1) . 'k' : (string)$pillVal);
                }
              ?>
              <?= renderInsightPill($pillVal, $fAuthorBadge, $pillText) ?>

                          <!-- Topik / Kategori dengan pembatas chevron abu-abu seperti Threads -->
                          <?php if (!empty($fTopic)): ?>
                            <span class="inline-flex items-center gap-1">
                              <svg class="w-3.5 h-3.5 text-zinc-400 dark:text-zinc-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                              <a href="/gents?topic=<?= urlencode($fTopic) ?>" class="font-bold text-[14px] text-zinc-900 dark:text-zinc-100 hover:text-[#CC0000] hover:underline transition">
                                <?= htmlspecialchars($fTopic) ?>
                              </a>
                            </span>
                          <?php endif; ?>
                        </div>`;

const replace1 = `                      <!-- Baris 1: Nama, Badge, [100k] Insight Akun, >Topik, dan Titik 3 (Responsive 1 Baris di HP) -->
                      <div class="flex items-start justify-between gap-1.5 sm:gap-2">
                        <div class="min-w-0 flex items-center flex-nowrap overflow-hidden gap-1 sm:gap-1.5">
                          <a href="/profil/<?= urlencode($fUser) ?>" class="font-extrabold text-[13.5px] sm:text-[15px] text-zinc-900 dark:text-zinc-100 hover:underline truncate shrink-0 max-w-[125px] xs:max-w-[155px] sm:max-w-[220px]">
                            <?= htmlspecialchars($fAuthor) ?>
                          </a>

                          <?php if ($fAuthorBadge !== 'none'): ?>
                            <span class="shrink-0"><?= renderVerifiedBadge($fAuthorBadge, 'w-3.5 h-3.5 sm:w-4 sm:h-4') ?></span>
                          <?php endif; ?>

                          <!-- Pill Insight Akun Total: bling tier-based -->
                          <?php
                $pillVal = $fAuthorTotalViews ?: $fViews;
                if (function_exists('fmtViews')) {
                    $pillText = fmtViews($pillVal);
                } else {
                    $pillText = $pillVal >= 1000000 ? round($pillVal / 1000000, 1) . 'M' : ($pillVal >= 1000 ? round($pillVal / 1000, 1) . 'k' : (string)$pillVal);
                }
              ?>
                          <span class="shrink-0 scale-90 sm:scale-100 origin-left"><?= renderInsightPill($pillVal, $fAuthorBadge, $pillText) ?></span>

                          <!-- Topik / Kategori dengan pembatas chevron abu-abu seperti Threads -->
                          <?php if (!empty($fTopic)): ?>
                            <span class="inline-flex items-center gap-0.5 sm:gap-1 shrink min-w-0 overflow-hidden">
                              <svg class="w-3 h-3 text-zinc-400 dark:text-zinc-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                              <a href="/gents?topic=<?= urlencode($fTopic) ?>" class="font-bold text-[11.5px] sm:text-[13px] text-zinc-600 dark:text-zinc-300 hover:text-[#CC0000] hover:underline transition truncate uppercase tracking-tight">
                                <?= htmlspecialchars($fTopic) ?>
                              </a>
                            </span>
                          <?php endif; ?>
                        </div>`;

// Target 2: Feed Card di renderProfileFeedCard (Halaman Profil Pengguna)
const target2 = `          <!-- Baris 1: Nama, Badge, Insight Pill, >Topik -->
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0 flex items-center flex-wrap gap-x-2 gap-y-0.5">
              <a href="/profil/<?= urlencode($fUser) ?>" class="font-extrabold text-[15px] text-zinc-900 dark:text-zinc-100 hover:underline truncate">
                <?= htmlspecialchars($fAuthor) ?>
              </a>
              <?php if ($fAuthorBadge !== 'none'): ?>
                <?= renderVerifiedBadge($fAuthorBadge, 'w-4 h-4') ?>
              <?php endif; ?>
              <?php
                $pillVal = $fAuthorTotalViews ?: $fViews;
                if (function_exists('fmtViews')) {
                    $pillText = fmtViews($pillVal);
                } else {
                    $pillText = $pillVal >= 1000000 ? round($pillVal / 1000000, 1) . 'M' : ($pillVal >= 1000 ? round($pillVal / 1000, 1) . 'k' : (string)$pillVal);
                }
              ?>
              <?= renderInsightPill($pillVal, $fAuthorBadge, $pillText) ?>
              <?php if (!empty($fTopic)): ?>
                <span class="inline-flex items-center gap-1">
                  <svg class="w-3.5 h-3.5 text-zinc-400 dark:text-zinc-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                  <a href="/gents?topic=<?= urlencode($fTopic) ?>" class="font-bold text-[14px] text-zinc-900 dark:text-zinc-100 hover:text-[#CC0000] hover:underline transition">
                    <?= htmlspecialchars($fTopic) ?>
                  </a>
                </span>
              <?php endif; ?>
            </div>
          </div>`;

const replace2 = `          <!-- Baris 1: Nama, Badge, Insight Pill, >Topik (Responsive 1 Baris di HP) -->
          <div class="flex items-start justify-between gap-1.5 sm:gap-2">
            <div class="min-w-0 flex items-center flex-nowrap overflow-hidden gap-1 sm:gap-1.5">
              <a href="/profil/<?= urlencode($fUser) ?>" class="font-extrabold text-[13.5px] sm:text-[15px] text-zinc-900 dark:text-zinc-100 hover:underline truncate shrink-0 max-w-[125px] xs:max-w-[155px] sm:max-w-[220px]">
                <?= htmlspecialchars($fAuthor) ?>
              </a>
              <?php if ($fAuthorBadge !== 'none'): ?>
                <span class="shrink-0"><?= renderVerifiedBadge($fAuthorBadge, 'w-3.5 h-3.5 sm:w-4 sm:h-4') ?></span>
              <?php endif; ?>
              <?php
                $pillVal = $fAuthorTotalViews ?: $fViews;
                if (function_exists('fmtViews')) {
                    $pillText = fmtViews($pillVal);
                } else {
                    $pillText = $pillVal >= 1000000 ? round($pillVal / 1000000, 1) . 'M' : ($pillVal >= 1000 ? round($pillVal / 1000, 1) . 'k' : (string)$pillVal);
                }
              ?>
              <span class="shrink-0 scale-90 sm:scale-100 origin-left"><?= renderInsightPill($pillVal, $fAuthorBadge, $pillText) ?></span>
              <?php if (!empty($fTopic)): ?>
                <span class="inline-flex items-center gap-0.5 sm:gap-1 shrink min-w-0 overflow-hidden">
                  <svg class="w-3 h-3 text-zinc-400 dark:text-zinc-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                  <a href="/gents?topic=<?= urlencode($fTopic) ?>" class="font-bold text-[11.5px] sm:text-[13px] text-zinc-600 dark:text-zinc-300 hover:text-[#CC0000] hover:underline transition truncate uppercase tracking-tight">
                    <?= htmlspecialchars($fTopic) ?>
                  </a>
                </span>
              <?php endif; ?>
            </div>
          </div>`;

console.log('Target 1 found:', content.includes(target1));
console.log('Target 2 found:', content.includes(target2));

if (content.includes(target1)) {
  content = content.replace(target1, replace1);
  console.log('✅ Target 1 replaced');
}
if (content.includes(target2)) {
  content = content.replace(target2, replace2);
  console.log('✅ Target 2 replaced');
}

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('Saved public/index.php');
