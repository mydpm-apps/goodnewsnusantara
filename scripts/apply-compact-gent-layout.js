import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Manfaatkan space kosong container utama (HP, Tab, Desktop)
content = content.replace(
  'grid grid-cols-1 md:grid-cols-12 lg:grid-cols-12 gap-5 w-full max-w-7xl mx-auto py-3 px-3 sm:px-4',
  'grid grid-cols-1 md:grid-cols-12 lg:grid-cols-12 gap-3 sm:gap-4 lg:gap-5 w-full max-w-7xl mx-auto py-1 sm:py-2.5 px-2 sm:px-3 lg:px-4'
);

// 2. Kompakkan Quick Composer Card
content = content.replace(
  '<a href="/gents/compose" class="flex items-center justify-between gap-3 bg-white dark:bg-zinc-900 rounded-3xl border border-zinc-200/80 dark:border-zinc-800 px-4 py-3.5 shadow-xs hover:border-zinc-300 dark:hover:border-zinc-700 transition group">\n            <div class="flex items-center gap-3 min-w-0 flex-1">\n              <img src="<?= htmlspecialchars($myAvatarImg) ?>" alt="Avatar" class="w-10 h-10 rounded-full object-cover ring-1 ring-zinc-200 dark:ring-zinc-700 shrink-0">\n              <span class="text-zinc-400 dark:text-zinc-500 text-[15px] font-normal truncate">\n                Apa yang baru?\n              </span>\n            </div>\n            <span class="shrink-0 px-4 py-1.5 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 text-sm font-bold group-hover:bg-zinc-50 dark:group-hover:bg-zinc-800 transition">\n              Posting\n            </span>\n          </a>',
  '<a href="/gents/compose" class="flex items-center justify-between gap-2.5 bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200/80 dark:border-zinc-800 px-3 py-2 sm:py-2.5 shadow-xs hover:border-zinc-300 dark:hover:border-zinc-700 transition group">\n            <div class="flex items-center gap-2.5 min-w-0 flex-1">\n              <img src="<?= htmlspecialchars($myAvatarImg) ?>" alt="Avatar" class="w-8 h-8 rounded-full object-cover ring-1 ring-zinc-200 dark:ring-zinc-700 shrink-0">\n              <span class="text-zinc-400 dark:text-zinc-500 text-xs sm:text-sm font-normal truncate">\n                Apa yang baru?\n              </span>\n            </div>\n            <span class="shrink-0 px-3 py-1 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-zinc-100 text-xs font-bold group-hover:bg-zinc-50 dark:group-hover:bg-zinc-800 transition">\n              Posting\n            </span>\n          </a>'
);

// 3. Spacing timeline feeds
content = content.replace(
  '<!-- Feeds Timeline List (X Style Cards) -->\n          <div class="space-y-3.5">',
  '<!-- Feeds Timeline List (X Style Cards - Kompak) -->\n          <div class="space-y-2 sm:space-y-3">'
);

// 4. Kompakkan Kartu Gent Utama di Halaman /gents
const oldGentCard = `                <!-- GENT CARD: X STYLE PERSIS REFERENSI -->
                <article class="gent-card relative rounded-3xl border border-zinc-200/90 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 sm:p-5 shadow-xs transition duration-150" data-feed-id="<?= htmlspecialchars($fId) ?>">
                  <div class="flex items-start gap-3.5">
                    
                    <!-- Avatar Lingkaran Kiri -->
                    <a href="/profil/<?= urlencode($fUser) ?>" class="shrink-0">
                      <img src="<?= htmlspecialchars($fAvatar) ?>" alt="<?= htmlspecialchars($fAuthor) ?>"
                        class="w-12 h-12 rounded-full object-cover ring-1 ring-zinc-200 dark:ring-zinc-700 hover:opacity-90 transition">
                    </a>`;

const newGentCard = `                <!-- GENT CARD: X STYLE PERSIS REFERENSI (KOMPAK) -->
                <article class="gent-card relative rounded-2xl border border-zinc-200/90 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-2.5 sm:p-3.5 shadow-xs transition duration-150" data-feed-id="<?= htmlspecialchars($fId) ?>">
                  <div class="flex items-start gap-2.5 sm:gap-3">
                    
                    <!-- Avatar Lingkaran Kiri -->
                    <a href="/profil/<?= urlencode($fUser) ?>" class="shrink-0">
                      <img src="<?= htmlspecialchars($fAvatar) ?>" alt="<?= htmlspecialchars($fAuthor) ?>"
                        class="w-9 h-9 sm:w-10 sm:h-10 rounded-full object-cover ring-1 ring-zinc-200 dark:ring-zinc-700 hover:opacity-90 transition">
                    </a>`;

content = content.replace(oldGentCard, newGentCard);

// 5. Kompakkan Baris 2 & Baris 3 Teks Konten Utama
content = content.replace(
  `                      <!-- Baris 2: @username · 2j lalu -->
                      <div class="text-[13px] text-zinc-400 dark:text-zinc-500 font-normal -mt-1.5 mb-1.5 leading-tight">
                        <a href="/profil/<?= urlencode($fUser) ?>" class="hover:underline">@<?= htmlspecialchars($fUser) ?></a>
                        <span> · </span>
                        <time class="gnn-local-time" data-utc="<?= htmlspecialchars($fCreatedAtIso) ?>"><?= htmlspecialchars($fTimeAgo) ?></time>
                      </div>

                      <!-- Baris 3: Teks Konten Gent -->
                      <?php if (!empty($fContent)): ?>
                        <div class="gent-text-content text-[15px] sm:text-[16px] text-zinc-900 dark:text-zinc-100 leading-relaxed font-normal whitespace-pre-line break-words mb-3"><?= autolinkMentionsHashtags(trim($fContent)) ?></div>
                      <?php endif; ?>`,
  `                      <!-- Baris 2: @username · 2j lalu -->
                      <div class="text-[11.5px] sm:text-[12.5px] text-zinc-400 dark:text-zinc-500 font-normal -mt-1 mb-1 leading-tight">
                        <a href="/profil/<?= urlencode($fUser) ?>" class="hover:underline">@<?= htmlspecialchars($fUser) ?></a>
                        <span> · </span>
                        <time class="gnn-local-time" data-utc="<?= htmlspecialchars($fCreatedAtIso) ?>"><?= htmlspecialchars($fTimeAgo) ?></time>
                      </div>

                      <!-- Baris 3: Teks Konten Gent -->
                      <?php if (!empty($fContent)): ?>
                        <div class="gent-text-content text-[13px] sm:text-[14px] text-zinc-900 dark:text-zinc-100 leading-snug font-normal whitespace-pre-line break-words mb-2"><?= autolinkMentionsHashtags(trim($fContent)) ?></div>
                      <?php endif; ?>`
);

// 6. Kompakkan Embed Artikel & Media
content = content.replace(
  `class="mb-3 block rounded-2xl overflow-hidden border border-zinc-200 dark:border-zinc-800 hover:border-zinc-300 dark:hover:border-zinc-700 bg-white dark:bg-zinc-900/60 transition group/art">
                          <?php if (!empty($fItem['article_image'])): ?>
                            <div class="aspect-[2/1] overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                              <img src="<?= htmlspecialchars($fItem['article_image']) ?>" alt="" class="w-full h-full object-cover group-hover/art:scale-[1.01] transition-transform duration-300">
                            </div>
                          <?php endif; ?>
                          <div class="p-3.5">
                            <h4 class="font-bold text-sm text-zinc-900 dark:text-zinc-100 group-hover/art:text-[#CC0000] transition line-clamp-2 leading-snug">
                              <?= htmlspecialchars($fItem['article_title']) ?>
                            </h4>`,
  `class="mb-2 block rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-800 hover:border-zinc-300 dark:hover:border-zinc-700 bg-white dark:bg-zinc-900/60 transition group/art">
                          <?php if (!empty($fItem['article_image'])): ?>
                            <div class="aspect-[2.4/1] max-h-36 sm:max-h-48 overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                              <img src="<?= htmlspecialchars($fItem['article_image']) ?>" alt="" class="w-full h-full object-cover group-hover/art:scale-[1.01] transition-transform duration-300">
                            </div>
                          <?php endif; ?>
                          <div class="p-2 sm:p-2.5">
                            <h4 class="font-bold text-xs sm:text-[13px] text-zinc-900 dark:text-zinc-100 group-hover/art:text-[#CC0000] transition line-clamp-2 leading-snug">
                              <?= htmlspecialchars($fItem['article_title']) ?>
                            </h4>`
);

// 7. Kompakkan Action Bar Bawah
content = content.replace(
  `<!-- Baris 4: Garis Tipis Pemisah & Action Bar Bawah (Love, Comment, Repost, Bar/Insight, Send) -->
                      <div class="flex items-center justify-between pt-2 border-t border-zinc-100 dark:border-zinc-800/80 text-zinc-500 dark:text-zinc-400 text-xs font-semibold">`,
  `<!-- Baris 4: Garis Tipis Pemisah & Action Bar Bawah (Love, Comment, Repost, Bar/Insight, Send - Kompak) -->
                      <div class="flex items-center justify-between pt-1.5 border-t border-zinc-100 dark:border-zinc-800/80 text-zinc-500 dark:text-zinc-400 text-[11px] sm:text-xs font-semibold">`
);

// 8. Kompakkan juga renderProfileFeedCard (Kartu Gent di Halaman Profil)
content = content.replace(
  `<article class="rounded-2xl border border-zinc-200/80 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 sm:p-5 shadow-xs space-y-3 hover:border-zinc-300 dark:hover:border-zinc-700 transition">
      <div class="flex items-start gap-3.5">
        <a href="/profil/<?= urlencode($fUser) ?>" class="shrink-0">
          <img src="<?= htmlspecialchars($fAvatar) ?>" alt="<?= htmlspecialchars($fAuthor) ?>" class="w-12 h-12 rounded-full object-cover border border-zinc-200 dark:border-zinc-700">
        </a>`,
  `<article class="rounded-2xl border border-zinc-200/80 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-2.5 sm:p-3.5 shadow-xs space-y-2 hover:border-zinc-300 dark:hover:border-zinc-700 transition">
      <div class="flex items-start gap-2.5 sm:gap-3">
        <a href="/profil/<?= urlencode($fUser) ?>" class="shrink-0">
          <img src="<?= htmlspecialchars($fAvatar) ?>" alt="<?= htmlspecialchars($fAuthor) ?>" class="w-9 h-9 sm:w-10 sm:h-10 rounded-full object-cover border border-zinc-200 dark:border-zinc-700">
        </a>`
);

content = content.replace(
  `          <!-- Baris 2: @username · waktu -->
          <div class="text-[13px] text-zinc-400 dark:text-zinc-500 font-normal mt-0.5 mb-2 leading-tight">
            <a href="/profil/<?= urlencode($fUser) ?>" class="hover:underline">@<?= htmlspecialchars($fUser) ?></a>
            <span> · </span>
            <time class="gnn-local-time" data-utc="<?= htmlspecialchars($fCreatedAtIso) ?>"><?= htmlspecialchars($fCreatedAtRaw) ?></time>
          </div>

          <?php if (!empty($fContent)): ?>
            <div class="gent-text-content text-[15px] sm:text-[16px] text-zinc-900 dark:text-zinc-100 leading-relaxed font-normal whitespace-pre-line break-words mb-3"><?= autolinkMentionsHashtags(trim($fContent)) ?></div>
          <?php endif; ?>`,
  `          <!-- Baris 2: @username · waktu -->
          <div class="text-[11.5px] sm:text-[12.5px] text-zinc-400 dark:text-zinc-500 font-normal mt-0.5 mb-1 leading-tight">
            <a href="/profil/<?= urlencode($fUser) ?>" class="hover:underline">@<?= htmlspecialchars($fUser) ?></a>
            <span> · </span>
            <time class="gnn-local-time" data-utc="<?= htmlspecialchars($fCreatedAtIso) ?>"><?= htmlspecialchars($fCreatedAtRaw) ?></time>
          </div>

          <?php if (!empty($fContent)): ?>
            <div class="gent-text-content text-[13px] sm:text-[14px] text-zinc-900 dark:text-zinc-100 leading-snug font-normal whitespace-pre-line break-words mb-2"><?= autolinkMentionsHashtags(trim($fContent)) ?></div>
          <?php endif; ?>`
);

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('✅ public/index.php successfully updated with compact gent layout!');
