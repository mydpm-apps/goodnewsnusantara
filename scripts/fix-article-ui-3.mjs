import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

// 1. Fix Insight Pill 3-digit format on article detail
const oldPill = `<?= renderInsightPill($artAuthorAccountViews, $artAuthorBadge, null) ?>`;
const newPill = `<?= renderInsightPill($artAuthorAccountViews, $artAuthorBadge, function_exists('fmtViews') ? fmtViews($artAuthorAccountViews) : null) ?>`;
if (!c.includes(oldPill)) {
  console.error('oldPill NOT found!');
  process.exit(1);
}
c = c.replace(oldPill, newPill);

// 2. Make Like button outline by default, and red when liked
const oldLikeBtn = `<button type="button" onclick="handleArticleLike('<?= htmlspecialchars($article['id']) ?>')" id="btnArticleLike" class="inline-flex items-center gap-1.5 px-2.5 h-8 sm:h-8.5 rounded-lg bg-red-50/70 dark:bg-red-950/20 text-[#CC0000] border border-red-200/80 dark:border-red-900/40 hover:bg-red-100/70 font-bold text-xs transition cursor-pointer shadow-xs select-none active:scale-95 shrink-0" title="Sukai Berita Ini">
                  <svg id="svgArticleLike" class="w-3.5 h-3.5 fill-current text-[#CC0000] transition transform group-active:scale-125" viewBox="0 0 24 24"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
                  <span id="articleLikesCount" class="font-bold text-xs sm:text-sm text-[#CC0000]"><?= number_format(intval($article['likes'])) ?></span>
                </button>`;

const newLikeBtn = `<button type="button" onclick="handleArticleLike('<?= htmlspecialchars($article['id']) ?>')" id="btnArticleLike" class="inline-flex items-center gap-1.5 px-2.5 h-8 sm:h-8.5 rounded-lg bg-zinc-100 dark:bg-zinc-800/80 text-zinc-600 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700 hover:bg-red-50 hover:text-[#CC0000] hover:border-red-200 font-bold text-xs transition cursor-pointer shadow-xs select-none active:scale-95 shrink-0" title="Sukai Berita Ini">
                  <svg id="svgArticleLike" class="w-3.5 h-3.5 transition transform group-active:scale-125" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                  <span id="articleLikesCount" class="font-bold text-xs sm:text-sm"><?= number_format(intval($article['likes'])) ?></span>
                </button>
                <script>
                  (function(){
                    if (localStorage.getItem('gnn_liked_<?= htmlspecialchars($article['id']) ?>')) {
                      var b = document.getElementById('btnArticleLike');
                      var s = document.getElementById('svgArticleLike');
                      if (b) { b.classList.remove('bg-zinc-100','dark:bg-zinc-800/80','text-zinc-600','dark:text-zinc-300','border-zinc-200','dark:border-zinc-700'); b.classList.add('bg-red-50/70','dark:bg-red-950/20','text-[#CC0000]','border-red-200/80'); }
                      if (s) { s.setAttribute('fill', 'currentColor'); s.removeAttribute('stroke'); }
                    }
                  })();
                </script>`;

if (!c.includes(oldLikeBtn)) {
  console.error('oldLikeBtn NOT found!');
  process.exit(1);
}
c = c.replace(oldLikeBtn, newLikeBtn);

// Also update handleArticleLike JS to turn button red on click
const likeKeyTarget = `localStorage.setItem(storageKey, '1');`;
if (c.includes(likeKeyTarget)) {
  c = c.replace(
    likeKeyTarget,
    `${likeKeyTarget}
      if (btn) { btn.classList.remove('bg-zinc-100','dark:bg-zinc-800/80','text-zinc-600','dark:text-zinc-300','border-zinc-200','dark:border-zinc-700'); btn.classList.add('bg-red-50/70','dark:bg-red-950/20','text-[#CC0000]','border-red-200/80'); }
      if (svg) { svg.setAttribute('fill', 'currentColor'); svg.removeAttribute('stroke'); }`
  );
}

// 3. Add Gift (Kado) icon button in the article action bar right after Kutip (Quote) ke Gents
const quoteBtnEnd = `title="Kutip Artikel ke Gents">`;
const quoteIdx = c.indexOf(quoteBtnEnd);
if (quoteIdx !== -1) {
  const afterQuoteA = c.indexOf('</a>', quoteIdx);
  if (afterQuoteA !== -1) {
    const giftBtnHtml = `

              <!-- Kirim Kado / Apresiasi Penulis -->
              <button type="button" onclick="if(typeof showToast==='function'){showToast('Fitur Kirim Kado (Gift) untuk penulis segera hadir!');}else{alert('Fitur Kirim Kado (Gift) untuk penulis segera hadir!');}" class="w-8 h-8 sm:w-8.5 sm:h-8.5 rounded-lg bg-zinc-100 dark:bg-zinc-800/80 hover:bg-amber-50 dark:hover:bg-amber-950/40 text-zinc-600 dark:text-zinc-300 hover:text-amber-600 flex items-center justify-center transition shrink-0 cursor-pointer" title="Kirim Kado (Gift)">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>
              </button>`;
    c = c.slice(0, afterQuoteA + 4) + giftBtnHtml + c.slice(afterQuoteA + 4);
  }
}

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Successfully updated article insight, like outline, and gift icon!');
