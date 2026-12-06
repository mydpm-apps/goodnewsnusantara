import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

const target = `            <!-- CAROUSEL 1: EKONOMI (DI ATAS, DI ANTARA KABAR BERITA TERKINI & SOSIAL) -->`;

const insertion = `            <!-- SECTION BARU 1: CITIZEN JOURNALISM (GAYA "JANGAN LEWATKAN!") -->
            <?php
              $citizenJournalismList = array_values(array_filter($allArticles ?? [], function($a) {
                  $c = strtolower($a['category'] ?? '');
                  $sc = strtolower($a['sub_category'] ?? '');
                  $t = strtolower($a['title'] ?? '');
                  return str_contains($c, 'citizen') || str_contains($sc, 'citizen') || str_contains($c, 'jurnalisme warga') || str_contains($sc, 'jurnalisme warga');
              }));
              if (count($citizenJournalismList) < 4) {
                  $citizenJournalismList = array_slice($otherArticles ?? ($allArticles ?? []), 12, 4);
              } else {
                  $citizenJournalismList = array_slice($citizenJournalismList, 0, 4);
              }
            ?>
            <?php if (!empty($citizenJournalismList)): ?>
              <section class="border-t-2 border-zinc-900 dark:border-zinc-100 pt-3 pb-8 border-b border-zinc-200 dark:border-zinc-800">
                <h2 class="font-black text-base sm:text-lg text-zinc-900 dark:text-zinc-100 tracking-tight mb-4">Citizen Journalism</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-5">
                  <?php foreach ($citizenJournalismList as $cjArt): ?>
                    <a href="<?= getArticleUrl($cjArt) ?>" class="group block">
                      <div class="aspect-16/9 rounded-xl overflow-hidden bg-zinc-100 dark:bg-zinc-800 mb-2.5 relative">
                        <img src="<?= htmlspecialchars(getSafeArticleImage($cjArt['image'] ?? '', $cjArt['category'] ?? '', $cjArt['id'] ?? '')) ?>" alt="<?= htmlspecialchars($cjArt['title']) ?>" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80';" class="w-full h-full object-cover group-hover:scale-105 transition duration-300" loading="lazy">
                      </div>
                      <div class="text-[10px] font-bold uppercase tracking-wider text-[#CC0000] mb-1 truncate">
                        <?= htmlspecialchars($cjArt['sub_category'] ?: $cjArt['category']) ?>
                      </div>
                      <h3 class="text-sm font-bold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition leading-snug line-clamp-3">
                        <?= htmlspecialchars($cjArt['title']) ?>
                      </h3>
                      <div class="text-[10px] text-zinc-500 mt-1.5 flex items-center gap-1 flex-wrap">
                        <span class="font-semibold"><?= htmlspecialchars($cjArt['author'] ?: 'Redaksi') ?></span>
                        <?= function_exists('renderAuthorBadgePill') ? renderAuthorBadgePill($cjArt['author'] ?? '') : '' ?>
                        <span class="text-zinc-400"><?= htmlspecialchars($cjArt['date'] ?: date('d M Y', strtotime($cjArt['created_at']))) ?></span>
                      </div>
                    </a>
                  <?php endforeach; ?>
                </div>
              </section>
            <?php endif; ?>

            <!-- SECTION BARU 2: LINGKUNGAN (GAYA "KABAR BERITA TERKINI") -->
            <?php
              $lingkunganList = array_values(array_filter($allArticles ?? [], function($a) {
                  $c = strtoupper($a['category'] ?? '');
                  $sc = strtolower($a['sub_category'] ?? '');
                  return $c === 'LINGKUNGAN' || in_array($sc, ['konservasi', 'iklim', 'energi & ebt', 'maritim', 'kehutanan', 'satwa & biodiversitas', 'bencana']);
              }));
              if (empty($lingkunganList)) {
                  $lingkunganList = array_slice($allArticles ?? [], 0, 5);
              }
              $lingFeatured = $lingkunganList[0] ?? null;
              $lingRest = array_slice($lingkunganList, 1, 4);
            ?>
            <?php if ($lingFeatured): ?>
              <div>
                <div class="flex items-center justify-between mb-3.5 pb-1.5 border-b border-zinc-100 dark:border-zinc-800">
                  <h2 class="font-sans font-black text-xl sm:text-2xl text-zinc-900 dark:text-zinc-100 tracking-tight">
                    Lingkungan
                  </h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 sm:gap-5 items-stretch">
                  <div class="md:col-span-6">
                    <a href="<?= getArticleUrl($lingFeatured) ?>" class="group relative block w-full h-full min-h-[280px] sm:min-h-[380px] rounded-xl overflow-hidden bg-zinc-900 shadow-sm">
                      <img src="<?= htmlspecialchars(getSafeArticleImage($lingFeatured['image'] ?? '', $lingFeatured['category'] ?? '', $lingFeatured['id'] ?? '')) ?>" alt="<?= htmlspecialchars($lingFeatured['title']) ?>" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80';" class="w-full h-full object-cover group-hover:scale-105 transition duration-500">
                      <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/95 via-black/75 to-transparent pt-16 pb-4 px-4 flex flex-col justify-end">
                        <span class="text-[10px] font-black uppercase tracking-wider text-red-400 mb-1">
                          <?= htmlspecialchars($lingFeatured['sub_category'] ?: $lingFeatured['category']) ?>
                        </span>
                        <h3 class="font-black text-base sm:text-lg text-white group-hover:text-red-200 transition leading-snug line-clamp-3">
                          <?= htmlspecialchars($lingFeatured['title']) ?>
                        </h3>
                        <div class="text-[10px] text-zinc-300 mt-2 flex items-center gap-1.5 flex-wrap">
                          <span class="font-semibold text-white"><?= htmlspecialchars($lingFeatured['author'] ?: 'Redaksi') ?></span>
                          <?= function_exists('renderAuthorBadgePill') ? renderAuthorBadgePill($lingFeatured['author'] ?? '') : '' ?>
                          <span><?= htmlspecialchars($lingFeatured['date'] ?: date('d M Y', strtotime($lingFeatured['created_at']))) ?></span>
                        </div>
                      </div>
                    </a>
                  </div>
                  <div class="md:col-span-6 grid grid-cols-2 gap-4">
                    <?php foreach ($lingRest as $art): ?>
                      <a href="<?= getArticleUrl($art) ?>" class="group block">
                        <div class="aspect-16/9 rounded-xl overflow-hidden bg-zinc-100 dark:bg-zinc-800 mb-2">
                          <img src="<?= htmlspecialchars(getSafeArticleImage($art['image'] ?? '', $art['category'] ?? '', $art['id'] ?? '')) ?>" alt="<?= htmlspecialchars($art['title']) ?>" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80';" class="w-full h-full object-cover group-hover:scale-105 transition duration-300" loading="lazy">
                        </div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-[#CC0000] mb-0.5 truncate">
                          <?= htmlspecialchars($art['sub_category'] ?: $art['category']) ?>
                        </div>
                        <h3 class="font-bold text-xs sm:text-[13px] text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition leading-snug line-clamp-3">
                          <?= htmlspecialchars($art['title']) ?>
                        </h3>
                        <div class="text-[10px] text-zinc-500 mt-1 flex items-center gap-1 flex-wrap">
                          <span class="font-semibold"><?= htmlspecialchars($art['author'] ?: 'Redaksi') ?></span>
                          <?= function_exists('renderAuthorBadgePill') ? renderAuthorBadgePill($art['author'] ?? '') : '' ?>
                          <span class="text-zinc-400"><?= htmlspecialchars($art['date'] ?: date('d M Y', strtotime($art['created_at']))) ?></span>
                        </div>
                      </a>
                    <?php endforeach; ?>
                  </div>
                </div>
              </div>
            <?php endif; ?>

`;

if (!content.includes(target)) {
  console.error('❌ Target not found!');
  process.exit(1);
}

content = content.replace(target, insertion + target);
fs.writeFileSync('public/index.php', content, 'utf8');
console.log('✅ Added Citizen Journalism and Lingkungan sections to public/index.php');
