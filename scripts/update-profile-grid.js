import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Target blok grid artikel dan paginasi lama
const targetOldGrid = `                <!-- Grid 10 Artikel per Halaman -->
                <div class="grid grid-cols-1 gap-3">
                  <?php foreach ($pagedAuthorArticles as $artItem): ?>
                    <?php
                      $artUrl = getArticleUrl($artItem);
                      $coverImg = getSafeArticleImage($artItem['image'] ?? '', $artItem['category'] ?? '', $artItem['id'] ?? '');
                      $artDateStr = !empty($artItem['date']) ? date('d M Y', strtotime($artItem['date'])) : date('d M Y', strtotime($artItem['created_at'] ?? 'now'));
                      $artViews = intval($artItem['views'] ?? 0);
                      $artViewsFmt = $artViews >= 1000000 ? round($artViews/1000000,1).'jt' : ($artViews >= 1000 ? round($artViews/1000,1).'rb' : $artViews);
                      // Author info for card header
                      $artAuthorName = $authorData['name'] ?? $artItem['author'] ?? '';
                      $artAuthorUser = $authorData['username'] ?? slugify($artAuthorName);
                      $artAuthorAvatar = $authorData['profile_image'] ?? '';
                      $artAuthorBadge = $authorData['verification_badge'] ?? 'none';
                      // Bling pill vars
                      $artPillTier = $artAuthorBadge;
                      $artPillViews = $totalInsightViews ?? 0;
                    ?>
                    <article class="group bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-100 dark:border-zinc-800 shadow-2xs hover:border-zinc-200 dark:hover:border-zinc-700 transition overflow-hidden">
                      <!-- Card Header: Avatar + Nama + Badge + Pill + Tanggal·Views -->
                      <div class="flex items-start gap-3 px-4 pt-4 pb-3">
                        <!-- Avatar -->
                        <a href="/profil/<?= urlencode($artAuthorUser) ?>" class="shrink-0">
                          <?php if (!empty($artAuthorAvatar)): ?>
                            <img src="<?= htmlspecialchars($artAuthorAvatar) ?>" alt="<?= htmlspecialchars($artAuthorName) ?>"
                              class="w-11 h-11 rounded-full object-cover border-2 border-zinc-100 dark:border-zinc-800">
                          <?php else: ?>
                            <div class="w-11 h-11 rounded-full bg-[#CC0000] flex items-center justify-center text-white font-black text-base border-2 border-zinc-100 dark:border-zinc-800">
                              <?= strtoupper(mb_substr($artAuthorName, 0, 2)) ?>
                            </div>
                          <?php endif; ?>
                        </a>
                        <!-- Name + Badge + Pill -->
                        <div class="flex-1 min-w-0">
                          <div class="flex items-center flex-wrap gap-x-1.5 gap-y-0.5">
                            <a href="/profil/<?= urlencode($artAuthorUser) ?>" class="font-extrabold text-[14px] text-zinc-900 dark:text-zinc-100 hover:underline leading-tight truncate max-w-[140px]">
                              <?= htmlspecialchars($artAuthorName) ?>
                            </a>
                            <?= renderVerifiedBadge($artAuthorBadge) ?>
                            <?php if ($artPillViews > 0 && $artAuthorBadge !== 'none'): ?>
                              <?= renderInsightPill($artPillViews, $artPillTier, null) ?>
                            <?php endif; ?>
                          </div>
                          <!-- Tanggal • Views -->
                          <div class="text-[11.5px] text-zinc-400 font-medium mt-0.5 flex items-center gap-1 flex-wrap">
                            <span><?= htmlspecialchars($artDateStr) ?></span>
                            <span>•</span>
                            <span><?= $artViewsFmt ?> views</span>
                          </div>
                        </div>
                      </div>

                      <!-- Thumbnail + Judul -->
                      <a href="<?= htmlspecialchars($artUrl) ?>" class="block mx-4 mb-4 rounded-xl overflow-hidden border border-zinc-100 dark:border-zinc-800 group/artcard">
                        <div class="relative">
                          <img src="<?= htmlspecialchars($coverImg) ?>" alt="<?= htmlspecialchars($artItem['title']) ?>"
                            class="w-full aspect-[16/8] object-cover group-hover/artcard:scale-[1.03] transition duration-500" loading="lazy">
                          <span class="absolute top-2 left-2 px-2 py-0.5 rounded text-[9px] font-black uppercase tracking-wider bg-[#CC0000] text-white shadow-xs">
                            <?= htmlspecialchars($artItem['category'] ?: 'KABAR BAIK') ?>
                          </span>
                        </div>
                        <div class="p-3 bg-zinc-50 dark:bg-zinc-800/50">
                          <h3 class="font-extrabold text-[13px] sm:text-sm text-zinc-900 dark:text-zinc-100 group-hover/artcard:text-[#CC0000] transition line-clamp-2 leading-snug">
                            <?= htmlspecialchars($artItem['title']) ?>
                          </h3>
                          <div class="text-[10px] text-zinc-400 font-medium mt-1">gents.my.id • Artikel Berita</div>
                        </div>
                      </a>
                    </article>
                  <?php endforeach; ?>
                </div>`;

const newGridReplacement = `                <!-- Grid 2 Kolom Artikel Rapi & Elegan (10 per halaman) -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5">
                  <?php foreach ($pagedAuthorArticles as $artItem): ?>
                    <?php
                      $artUrl = getArticleUrl($artItem);
                      $coverImg = getSafeArticleImage($artItem['image'] ?? '', $artItem['category'] ?? '', $artItem['id'] ?? '');
                      $artDateStr = !empty($artItem['date']) ? date('d M Y', strtotime($artItem['date'])) : date('d M Y', strtotime($artItem['created_at'] ?? 'now'));
                      $artViews = intval($artItem['views'] ?? 0);
                      $artViewsFmt = $artViews >= 1000000 ? round($artViews/1000000,1).'jt' : ($artViews >= 1000 ? round($artViews/1000,1).'rb' : $artViews);
                      $artAuthorName = $authorData['name'] ?? $artItem['author'] ?? '';
                      $artAuthorUser = $authorData['username'] ?? slugify($artAuthorName);
                      $artAuthorAvatar = $authorData['profile_image'] ?? '';
                      $artAuthorBadge = $authorData['verification_badge'] ?? 'none';
                      $artPillTier = $artAuthorBadge;
                      $artPillViews = $totalInsightViews ?? 0;
                    ?>
                    <article class="group bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200/80 dark:border-zinc-800 shadow-2xs hover:border-[#CC0000]/40 dark:hover:border-red-900/60 hover:shadow-md transition-all duration-300 flex flex-col justify-between overflow-hidden">
                      <div>
                        <!-- Author Mini Header -->
                        <div class="flex items-center gap-2.5 px-3.5 pt-3.5 pb-2.5">
                          <a href="/profil/<?= urlencode($artAuthorUser) ?>" class="shrink-0">
                            <?php if (!empty($artAuthorAvatar)): ?>
                              <img src="<?= htmlspecialchars($artAuthorAvatar) ?>" alt="<?= htmlspecialchars($artAuthorName) ?>"
                                class="w-8 h-8 rounded-full object-cover border border-zinc-200 dark:border-zinc-700">
                            <?php else: ?>
                              <div class="w-8 h-8 rounded-full bg-[#CC0000] flex items-center justify-center text-white font-black text-xs border border-zinc-200 dark:border-zinc-700">
                                <?= strtoupper(mb_substr($artAuthorName, 0, 2)) ?>
                              </div>
                            <?php endif; ?>
                          </a>
                          <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                              <a href="/profil/<?= urlencode($artAuthorUser) ?>" class="font-bold text-xs text-zinc-900 dark:text-zinc-100 hover:text-[#CC0000] transition truncate max-w-[130px]">
                                <?= htmlspecialchars($artAuthorName) ?>
                              </a>
                              <?= renderVerifiedBadge($artAuthorBadge) ?>
                            </div>
                            <div class="text-[10.5px] text-zinc-400 font-medium">
                              <span><?= htmlspecialchars($artDateStr) ?></span>
                              <span>•</span>
                              <span><?= $artViewsFmt ?> views</span>
                            </div>
                          </div>
                        </div>

                        <!-- Cover Thumbnail 16:9 + Category Badge -->
                        <a href="<?= htmlspecialchars($artUrl) ?>" class="block relative aspect-16/9 overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                          <img src="<?= htmlspecialchars($coverImg) ?>" alt="<?= htmlspecialchars($artItem['title']) ?>"
                            class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" loading="lazy">
                          <span class="absolute top-2.5 left-2.5 px-2 py-0.5 rounded-md text-[9px] font-black uppercase tracking-wider bg-[#CC0000] text-white shadow-xs">
                            <?= htmlspecialchars($artItem['category'] ?: 'KABAR BAIK') ?>
                          </span>
                        </a>

                        <!-- Title & Excerpt -->
                        <div class="p-3.5">
                          <h3 class="font-serif font-bold text-sm sm:text-base text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition-colors duration-200 line-clamp-2 leading-snug">
                            <a href="<?= htmlspecialchars($artUrl) ?>">
                              <?= htmlspecialchars($artItem['title']) ?>
                            </a>
                          </h3>
                          <?php if (!empty($artItem['content'])): ?>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 line-clamp-2 mt-1.5 leading-relaxed">
                              <?= htmlspecialchars(strip_tags($artItem['content'])) ?>
                            </p>
                          <?php endif; ?>
                        </div>
                      </div>

                      <!-- Footer Card Meta: Baca & Render -->
                      <div class="px-3.5 pb-3 pt-0 flex items-center justify-between border-t border-zinc-100 dark:border-zinc-800/80 text-[11px] text-zinc-400 mt-auto">
                        <span class="font-medium text-zinc-500 dark:text-zinc-400">Artikel GNN</span>
                        <a href="<?= htmlspecialchars($artUrl) ?>" class="text-[#CC0000] hover:underline font-bold inline-flex items-center gap-1">
                          <span>Baca Berita</span>
                          <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </a>
                      </div>
                    </article>
                  <?php endforeach; ?>
                </div>`;

if (content.includes(targetOldGrid)) {
  content = content.replace(targetOldGrid, newGridReplacement);
  fs.writeFileSync('public/index.php', content, 'utf8');
  console.log('SUCCESS: Replaced article tab grid with 2-column layout in public/index.php');
} else {
  console.log('ERROR: targetOldGrid not found in public/index.php');
}
