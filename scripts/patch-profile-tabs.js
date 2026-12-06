import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Render function untuk kartu Feed di profil
const profileFeedCardHelper = `
<?php
/**
 * Helper render kartu feed di dalam profil user
 */
function renderProfileFeedCard($fItem, $currentUser) {
    $fId = $fItem['id'] ?? '';
    $fContent = $fItem['content'] ?? '';
    $fAuthor = $fItem['author'] ?? 'Pengguna Gents';
    $fUser = $fItem['author_username'] ?? 'user';
    $fTopic = $fItem['topic_name'] ?? '';
    $fMedia = !empty($fItem['media']) ? (is_array($fItem['media']) ? $fItem['media'] : json_decode($fItem['media'], true)) : [];
    $fLikesArr = !empty($fItem['likes']) ? (is_array($fItem['likes']) ? $fItem['likes'] : json_decode($fItem['likes'], true)) : [];
    $fLikes = is_array($fLikesArr) ? count($fLikesArr) : intval($fItem['likes'] ?? 0);
    $fRepostsArr = !empty($fItem['reposts']) ? (is_array($fItem['reposts']) ? $fItem['reposts'] : json_decode($fItem['reposts'], true)) : [];
    $fReposts = is_array($fRepostsArr) ? count($fRepostsArr) : 0;
    $fReplies = intval($fItem['reply_count'] ?? 0);
    $fAvatar = !empty($fItem['author_avatar']) ? $fItem['author_avatar'] : 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80';
    $curUserStr = $currentUser['username'] ?? strtolower(explode('@', $currentUser['email'] ?? '')[0]);
    $isUserLiked = in_array(strtolower($curUserStr), array_map('strtolower', is_array($fLikesArr) ? $fLikesArr : []));
    $isUserReposted = in_array(strtolower($curUserStr), array_map('strtolower', is_array($fRepostsArr) ? $fRepostsArr : []));
    $fCreatedAtRaw = $fItem['created_at'] ?? gmdate('Y-m-d H:i:s');
    $fCreatedAtIso = (strpos($fCreatedAtRaw, 'Z') !== false || strpos($fCreatedAtRaw, '+') !== false) ? $fCreatedAtRaw : (str_replace(' ', 'T', $fCreatedAtRaw) . 'Z');
    
    $fAuthorBadge = $fItem['verified_badge'] ?? 'none';
    if ($fAuthorBadge === 'none' && in_array(strtolower($fUser), ['gents', 'fadhilalanshor', 'fadhilalanshor511', 'goodnewsnusantara', 'infognextindonesia', 'yoikijatim', 'lumajangtalks', 'abcagency'])) {
        $fAuthorBadge = 'platinum_red';
    }
?>
    <div class="rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 sm:p-5 shadow-xs space-y-3">
      <div class="flex items-start gap-3">
        <a href="/profil/<?= urlencode($fUser) ?>" class="shrink-0">
          <img src="<?= htmlspecialchars($fAvatar) ?>" alt="<?= htmlspecialchars($fAuthor) ?>" class="w-10 h-10 rounded-full object-cover border border-zinc-200 dark:border-zinc-700">
        </a>
        <div class="flex-1 min-w-0">
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-1.5 flex-wrap leading-none">
              <a href="/profil/<?= urlencode($fUser) ?>" class="font-bold text-xs sm:text-sm text-zinc-900 dark:text-zinc-100 hover:text-[#E64A19] transition">
                <?= htmlspecialchars($fAuthor) ?>
              </a>
              <?= renderVerifiedBadge($fAuthorBadge, 'w-3.5 h-3.5') ?>
              <span class="text-[11px] text-zinc-400">@<?= htmlspecialchars($fUser) ?></span>
              <span class="text-[10px] text-zinc-400">&bull;</span>
              <span class="text-[10px] text-zinc-400 font-medium gnn-local-time cursor-default hover:text-zinc-600 dark:hover:text-zinc-300 transition-colors" data-utc="<?= htmlspecialchars($fCreatedAtIso) ?>">
                <?= htmlspecialchars($fCreatedAtRaw) ?>
              </span>
            </div>
          </div>
          <?php if (!empty($fTopic)): ?>
            <div class="mt-1">
              <span class="inline-flex text-[11px] font-bold text-[#E64A19] bg-orange-50 dark:bg-orange-950/40 px-2 py-0.5 rounded-full">
                #<?= htmlspecialchars($fTopic) ?>
              </span>
            </div>
          <?php endif; ?>
          <p class="text-xs sm:text-sm text-zinc-800 dark:text-zinc-200 leading-snug mt-1.5 whitespace-pre-line font-normal break-words">
            <?= nl2br(htmlspecialchars($fContent)) ?>
          </p>

          <?php if (!empty($fItem['article_title'])): ?>
            <!-- Preview Card Berita Terkait -->
            <a href="<?= htmlspecialchars(!empty($fItem['article_url']) ? $fItem['article_url'] : ('/' . slugify($fItem['article_category'] ?? 'berita') . '/' . slugify($fItem['article_title']))) ?>" class="mt-2.5 block rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-800 bg-zinc-50/60 dark:bg-zinc-800/40 hover:bg-zinc-100 dark:hover:bg-zinc-800/80 transition-all group/art">
              <?php if (!empty($fItem['article_image'])): ?>
                <div class="aspect-[21/9] sm:aspect-[2/1] overflow-hidden bg-zinc-100 dark:bg-zinc-800 relative">
                  <img src="<?= htmlspecialchars($fItem['article_image']) ?>" alt="<?= htmlspecialchars($fItem['article_title']) ?>" class="w-full h-full object-cover group-hover/art:scale-102 transition-transform duration-300" loading="lazy">
                  <?php if (!empty($fItem['article_category'])): ?>
                    <span class="absolute top-2.5 left-2.5 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-[#CC0000] text-white shadow-xs">
                      <?= htmlspecialchars($fItem['article_category']) ?>
                    </span>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
              <div class="p-3 sm:p-3.5 space-y-1">
                <div class="text-[11px] font-medium text-zinc-400 flex items-center gap-1">
                  <span>gents.my.id</span>
                  <span>&bull;</span>
                  <span>Artikel Berita</span>
                </div>
                <h4 class="text-xs sm:text-sm font-bold text-zinc-900 dark:text-zinc-100 group-hover/art:text-[#CC0000] transition-colors leading-snug line-clamp-2">
                  <?= htmlspecialchars($fItem['article_title']) ?>
                </h4>
              </div>
            </a>
          <?php endif; ?>

          <?php if (!empty($fMedia) && is_array($fMedia) && count($fMedia) > 0): ?>
            <?php 
              $mediaJson = htmlspecialchars(json_encode(array_values($fMedia)), ENT_QUOTES, 'UTF-8');
            ?>
            <div class="mt-3 relative rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-800 max-h-80 bg-zinc-100 dark:bg-zinc-800 cursor-pointer group/feedmedia" onclick="openProfileMediaViewer(<?= $mediaJson ?>, 0)">
              <img src="<?= htmlspecialchars($fMedia[0]) ?>" alt="Media" class="w-full h-auto max-h-80 object-cover group-hover/feedmedia:scale-[1.02] transition duration-300" loading="lazy">
              <?php if (count($fMedia) > 1): ?>
                <span class="absolute top-2.5 right-2.5 px-2.5 py-1 rounded-full text-[10px] font-black bg-black/75 text-white backdrop-blur-xs flex items-center gap-1 shadow-md">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                  1/<?= count($fMedia) ?>
                </span>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <!-- Actions: Like, Reply, Repost, Share -->
          <div class="flex items-center justify-between max-w-xs mt-3 pt-2 text-zinc-500 dark:text-zinc-400 text-xs font-semibold">
            <!-- Like Button -->
            <button type="button" onclick="handleFeedLike('<?= htmlspecialchars($fId) ?>', this)" class="flex items-center gap-1.5 hover:text-[#CC0000] cursor-pointer transition <?= $isUserLiked ? 'text-[#CC0000] font-bold' : '' ?>" title="Suka">
              <svg class="w-4 h-4 <?= $isUserLiked ? 'fill-[#CC0000] stroke-[#CC0000]' : '' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
              <span class="count"><?= $fLikes ?></span>
            </button>

            <!-- Reply Button -->
            <a href="/feeds/compose?reply_to=<?= htmlspecialchars($fId) ?>" class="flex items-center gap-1.5 hover:text-[#E64A19] cursor-pointer transition" title="Balas Gent">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
              <span><?= $fReplies ?></span>
            </a>

            <!-- Repost Button -->
            <button type="button" onclick="handleFeedRepost('<?= htmlspecialchars($fId) ?>', this)" class="flex items-center gap-1.5 hover:text-emerald-600 cursor-pointer transition <?= $isUserReposted ? 'text-emerald-600 font-bold' : '' ?>" title="Repost">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
              <span class="count"><?= $fReposts ?></span>
            </button>

            <!-- Share Button -->
            <button type="button" onclick="navigator.clipboard.writeText(window.location.origin + '/feeds'); alert('Tautan disalin!');" class="flex items-center gap-1.5 hover:text-blue-500 cursor-pointer transition" title="Salin Tautan">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
            </button>
          </div>
        </div>
      </div>
    </div>
<?php
}
?>
`;

// Cari blok TAB CONTENT
const tabContentStart = `<!-- TAB CONTENT -->`;
const tabContentEnd = `</div>\n\n      <?php else: ?>\n        <!-- NOT FOUND STATE -->`;

// Potongan yang akan diganti adalah seluruh bagian dari <!-- TAB CONTENT --> sampai sebelum <!-- NOT FOUND STATE -->
const startIndex = content.indexOf(tabContentStart);
const endIndex = content.indexOf(`<!-- NOT FOUND STATE -->`);

if (startIndex === -1 || endIndex === -1) {
  console.error("Tab content markers not found!");
  process.exit(1);
}

// Cari penutup div wrapper profil sebelum NOT FOUND STATE
const wrapperCloseIndex = content.lastIndexOf(`</div>`, endIndex);

const oldTabSection = content.substring(startIndex, wrapperCloseIndex);

const newTabSection = `<!-- TAB CONTENT -->
          ${profileFeedCardHelper}

          <?php if ($tabParam === 'posts'): ?>
            <!-- TAB GENTS (Seluruh Postingan Teks / Artikel karya pengguna) -->
            <div class="space-y-4">
              <?php if (empty($authorFeeds)): ?>
                <div class="bg-white dark:bg-zinc-900 rounded-2xl sm:rounded-3xl border border-zinc-200/80 dark:border-zinc-800 p-12 text-center text-zinc-400">
                  <div class="w-12 h-12 rounded-2xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                  </div>
                  <h3 class="text-sm font-bold text-zinc-800 dark:text-zinc-200 mb-1">Belum Ada Postingan Gents</h3>
                  <p class="text-xs text-zinc-400">Akun ini belum membagikan kiriman gent.</p>
                </div>
              <?php else: ?>
                <?php foreach ($authorFeeds as $fItem): ?>
                  <?php renderProfileFeedCard($fItem, $currentUser); ?>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>

          <?php elseif ($tabParam === 'replies'): ?>
            <!-- TAB REPLY (Khusus Balasan) -->
            <div class="space-y-4">
              <?php if (empty($authorReplies)): ?>
                <div class="bg-white dark:bg-zinc-900 rounded-2xl sm:rounded-3xl border border-zinc-200/80 dark:border-zinc-800 p-12 text-center text-zinc-400">
                  <div class="w-12 h-12 rounded-2xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                  </div>
                  <h3 class="text-sm font-bold text-zinc-800 dark:text-zinc-200 mb-1">Belum Ada Balasan</h3>
                  <p class="text-xs text-zinc-400">Akun ini belum membalas postingan gent manapun.</p>
                </div>
              <?php else: ?>
                <?php foreach ($authorReplies as $fItem): ?>
                  <?php renderProfileFeedCard($fItem, $currentUser); ?>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>

          <?php elseif ($tabParam === 'reposts'): ?>
            <!-- TAB REPOST (Khusus Posting Ulang) -->
            <div class="space-y-4">
              <?php if (empty($authorReposts)): ?>
                <div class="bg-white dark:bg-zinc-900 rounded-2xl sm:rounded-3xl border border-zinc-200/80 dark:border-zinc-800 p-12 text-center text-zinc-400">
                  <div class="w-12 h-12 rounded-2xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                  </div>
                  <h3 class="text-sm font-bold text-zinc-800 dark:text-zinc-200 mb-1">Belum Ada Repost</h3>
                  <p class="text-xs text-zinc-400">Akun ini belum memposting ulang gent lain.</p>
                </div>
              <?php else: ?>
                <?php foreach ($authorReposts as $fItem): ?>
                  <?php renderProfileFeedCard($fItem, $currentUser); ?>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>

          <?php elseif ($tabParam === 'media'): ?>
            <!-- TAB MEDIA (Menampilkan media tiap post; jika 1 post ada 2+ media, tampilkan media ke-1, klik bisa geser kanan-kiri) -->
            <div class="bg-white dark:bg-zinc-900 rounded-2xl sm:rounded-3xl border border-zinc-200/80 dark:border-zinc-800 p-4 sm:p-6">
              <div class="flex items-center justify-between pb-3.5 mb-4 border-b border-zinc-100 dark:border-zinc-800">
                <h2 class="text-sm sm:text-base font-extrabold text-zinc-900 dark:text-white tracking-tight flex items-center gap-2">
                  <svg class="w-5 h-5 text-[#E64A19]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                  <span>Galeri Media Postingan</span>
                </h2>
                <span class="text-xs font-bold text-zinc-400">• <?= count($authorMediaFeeds) ?> Postingan</span>
              </div>

              <?php if (empty($authorMediaFeeds)): ?>
                <div class="py-16 text-center text-zinc-400">
                  <div class="w-12 h-12 rounded-2xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                  </div>
                  <p class="text-xs font-semibold">Belum ada foto atau media yang diunggah oleh akun ini.</p>
                </div>
              <?php else: ?>
                <!-- Grid Galeri 3 Kolom -->
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 sm:gap-4">
                  <?php foreach ($authorMediaFeeds as $fItem): ?>
                    <?php
                      $fMedia = !empty($fItem['media']) ? (is_array($fItem['media']) ? $fItem['media'] : json_decode($fItem['media'], true)) : [];
                      if (empty($fMedia) || !isset($fMedia[0])) continue;
                      $mediaCount = count($fMedia);
                      $mediaJson = htmlspecialchars(json_encode(array_values($fMedia)), ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="group relative aspect-square rounded-xl overflow-hidden bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-800 cursor-pointer shadow-2xs"
                         onclick="openProfileMediaViewer(<?= $mediaJson ?>, 0)">
                      <img src="<?= htmlspecialchars($fMedia[0]) ?>" alt="Media Post" class="w-full h-full object-cover group-hover:scale-105 transition duration-500" loading="lazy">
                      <div class="absolute inset-0 bg-black/0 group-hover:bg-black/30 transition duration-300 flex items-center justify-center">
                        <svg class="w-6 h-6 text-white opacity-0 group-hover:opacity-100 transition duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7"/></svg>
                      </div>
                      <?php if ($mediaCount > 1): ?>
                        <!-- Indikator Multi Foto (Geser Kanan Kiri) -->
                        <span class="absolute top-2 right-2 px-2 py-0.5 rounded-md text-[10px] font-black bg-black/75 text-white backdrop-blur-xs flex items-center gap-1 shadow-xs">
                          <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                          <span><?= $mediaCount ?></span>
                        </span>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

          <?php elseif ($tabParam === 'likes' && $isOwnerUser): ?>
            <!-- TAB LIKES (Riwayat Suka - Khusus Pemilik Akun) -->
            <div class="space-y-4">
              <?php if (empty($authorLikesFeeds)): ?>
                <div class="bg-white dark:bg-zinc-900 rounded-2xl sm:rounded-3xl border border-zinc-200/80 dark:border-zinc-800 p-12 text-center text-zinc-400">
                  <div class="w-12 h-12 rounded-2xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-5 h-5 text-red-500 fill-current" viewBox="0 0 24 24"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
                  </div>
                  <h3 class="text-sm font-bold text-zinc-800 dark:text-zinc-200 mb-1">Belum Ada Suka</h3>
                  <p class="text-xs text-zinc-400">Postingan yang Anda sukai akan muncul di sini secara privat.</p>
                </div>
              <?php else: ?>
                <?php foreach ($authorLikesFeeds as $fItem): ?>
                  <?php renderProfileFeedCard($fItem, $currentUser); ?>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>

          <?php elseif ($activeProfileTab === 'about' && !empty($authorData['about'])): ?>
            <!-- About Full Bio Tab -->
            <div class="bg-white dark:bg-zinc-900 rounded-2xl sm:rounded-3xl border border-zinc-200/80 dark:border-zinc-800 shadow-xs p-5 sm:p-8 space-y-4">
              <h2 class="text-base font-extrabold text-zinc-900 dark:text-white tracking-tight">Tentang <?= htmlspecialchars($authorData['name']) ?></h2>
              <div class="text-xs sm:text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed space-y-3 prose dark:prose-invert max-w-none">
                <?= nl2br(htmlspecialchars($authorData['about'])) ?>
              </div>
            </div>

          <?php else: ?>
            <!-- TAB ARTIKEL (Default: Khusus Artikel Berita Karya Pengguna) -->
            <div class="bg-white dark:bg-zinc-900 rounded-2xl sm:rounded-3xl border border-zinc-200/80 dark:border-zinc-800 shadow-xs p-4 sm:p-8">
              <!-- Filter Bar & Judul Arsip -->
              <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3.5 mb-5 border-b border-zinc-100 dark:border-zinc-800">
                <div class="flex items-center gap-2">
                  <h2 class="text-sm sm:text-base font-extrabold text-zinc-900 dark:text-white tracking-tight">
                    Arsip Karya Tulisan
                  </h2>
                  <span class="text-xs font-bold text-zinc-400">• <?= number_format($totalArticles) ?> Artikel</span>
                </div>

                <!-- Opsi Filter: Terbaru / Terlama / Teramai -->
                <?php
                  $authorBaseUrl = '/profil/' . urlencode($authorData['username'] ?: slugify($authorData['name']));
                ?>
                <div class="flex items-center gap-1.5 self-start sm:self-auto bg-zinc-100 dark:bg-zinc-800/80 p-1 rounded-xl text-xs font-bold">
                  <a href="<?= $authorBaseUrl ?>?tab=articles&sort=terbaru" class="px-3 py-1.5 rounded-lg transition <?= $sortFilter === 'terbaru' ? 'bg-white dark:bg-zinc-700 text-[#CC0000] shadow-2xs' : 'text-zinc-600 dark:text-zinc-300 hover:text-zinc-900' ?>">
                    Terbaru
                  </a>
                  <a href="<?= $authorBaseUrl ?>?tab=articles&sort=terlama" class="px-3 py-1.5 rounded-lg transition <?= $sortFilter === 'terlama' ? 'bg-white dark:bg-zinc-700 text-[#CC0000] shadow-2xs' : 'text-zinc-600 dark:text-zinc-300 hover:text-zinc-900' ?>">
                    Terlama
                  </a>
                  <a href="<?= $authorBaseUrl ?>?tab=articles&sort=teramai" class="px-3 py-1.5 rounded-lg transition <?= $sortFilter === 'teramai' ? 'bg-white dark:bg-zinc-700 text-[#CC0000] shadow-2xs' : 'text-zinc-600 dark:text-zinc-300 hover:text-zinc-900' ?>">
                    Teramai 🔥
                  </a>
                </div>
              </div>

              <?php if (empty($pagedAuthorArticles)): ?>
                <div class="py-16 text-center text-zinc-400">
                  <div class="w-12 h-12 rounded-2xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                  </div>
                  <p class="text-xs font-semibold">Penulis ini belum memiliki artikel yang dipublikasikan.</p>
                </div>
              <?php else: ?>
                <!-- Grid 10 Artikel per Halaman -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6">
                  <?php foreach ($pagedAuthorArticles as $artItem): ?>
                    <?php
                      $artUrl = getArticleUrl($artItem);
                      $coverImg = getSafeArticleImage($artItem['image'] ?? '', $artItem['category'] ?? '', $artItem['id'] ?? '');
                      $dateStr = !empty($artItem['date']) ? $artItem['date'] : date('d M Y', strtotime($artItem['created_at']));
                    ?>
                    <article class="group flex gap-3.5 sm:gap-4 p-3 rounded-xl sm:rounded-2xl hover:bg-zinc-50 dark:hover:bg-zinc-800/40 transition border border-zinc-100 dark:border-zinc-800 hover:border-zinc-200 dark:hover:border-zinc-700 shadow-2xs">
                      <!-- Image Thumbnail -->
                      <a href="<?= htmlspecialchars($artUrl) ?>" class="w-24 sm:w-36 h-20 sm:h-24 rounded-lg sm:rounded-xl overflow-hidden shrink-0 bg-zinc-100 dark:bg-zinc-800 block relative">
                        <img src="<?= htmlspecialchars($coverImg) ?>" alt="<?= htmlspecialchars($artItem['title']) ?>" class="w-full h-full object-cover group-hover:scale-105 transition duration-500" loading="lazy">
                        <span class="absolute top-1 left-1 px-1.5 py-0.5 rounded text-[8.5px] font-black uppercase tracking-wider bg-black/75 text-white backdrop-blur-xs">
                          <?= htmlspecialchars($artItem['category'] ?: 'KABAR BAIK') ?>
                        </span>
                      </a>

                      <!-- Content Info -->
                      <div class="flex-1 min-w-0 flex flex-col justify-between py-0.5">
                        <h3 class="font-extrabold text-xs sm:text-sm text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition line-clamp-2 leading-snug">
                          <a href="<?= htmlspecialchars($artUrl) ?>">
                            <?= htmlspecialchars($artItem['title']) ?>
                          </a>
                        </h3>

                        <div class="text-[9.5px] sm:text-[11px] text-zinc-400 font-semibold flex items-center gap-1.5 flex-wrap mt-1.5">
                          <span><?= htmlspecialchars($dateStr) ?></span>
                          <span>•</span>
                          <span><?= number_format(intval($artItem['views'] ?? 0)) ?> views</span>
                        </div>
                      </div>
                    </article>
                  <?php endforeach; ?>
                </div>

                <!-- Paginasi Geser Kiri / Kanan -->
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
                <?php endif; ?>
              <?php endif; ?>
            </div>
          <?php endif; ?>
`;

content = content.substring(0, startIndex) + newTabSection + content.substring(wrapperCloseIndex);

console.log("Successfully replaced TAB CONTENT with segregated tabs (Gents, Replies, Reposts, Media, Articles)!");
fs.writeFileSync('public/index.php', content, 'utf8');
