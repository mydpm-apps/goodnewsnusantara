import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

// 1. In feeds SQL query, add COALESCE(f.share_count, a.share_count, 0) AS display_shares
const qTarget = `COALESCE(a.views, f.views, 0) AS display_views,`;
const qReplace = `COALESCE(a.views, f.views, 0) AS display_views,
                    COALESCE(f.share_count, a.share_count, 0) AS display_shares,`;

if (!code.includes(qTarget)) {
    console.error('qTarget not found');
    process.exit(1);
}
code = code.replace(qTarget, qReplace);

// 2. In feed loop variables, extract $fShares
const varTarget = `$fViews = intval($fItem['display_views'] ?? $fItem['views'] ?? 0);`;
const varReplace = `$fViews = intval($fItem['display_views'] ?? $fItem['views'] ?? 0);
                  $fShares = intval($fItem['display_shares'] ?? $fItem['share_count'] ?? 0);`;

if (!code.includes(varTarget)) {
    console.error('varTarget not found');
    process.exit(1);
}
code = code.replace(varTarget, varReplace);

// 3. Update Action Bar: Icon Bar Chart (Insight Khusus) and Icon Paper Airplane (Share Count)
const barTarget = `<!-- 4. Insight Khusus Gent (Icon Bar Chart 📊 + 15.4k) -->
                        <div class="flex items-center gap-1.5 hover:text-sky-500 transition cursor-default" title="Insight Khusus Gent / Artikel Ini: <?= number_format($fViews) ?> kali dilihat">
                          <svg class="w-[19px] h-[19px]" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/>
                          </svg>
                          <span class="gent-views text-[13px] font-semibold tabular-nums" data-feed-id="<?= htmlspecialchars($fId) ?>"><?= fmtViews($fViews) ?></span>
                        </div>

                        <!-- 5. Share Icon (Paper Airplane ✈️ / Share) -->
                        <button type="button" onclick="navigator.clipboard.writeText(window.location.origin + '/feeds/<?= htmlspecialchars($fId) ?>').then(()=>showToast('Tautan disalin!'))" class="flex items-center gap-1.5 hover:text-blue-500 cursor-pointer transition" title="Bagikan">
                          <svg class="w-[18px] h-[18px]" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/>
                          </svg>
                          <span class="text-[13px] font-semibold tabular-nums"><?= fmtViews($fViews) ?></span>
                        </button>`;

const barReplace = `<!-- 4. Insight Khusus Gent (Icon Bar Chart 📊 + 95) -->
                        <div class="flex items-center gap-1.5 hover:text-sky-500 transition cursor-default" title="Insight Tayangan: <?= number_format($fViews) ?> kali dilihat">
                          <svg class="w-[19px] h-[19px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/>
                          </svg>
                          <span class="gent-views text-[13px] font-semibold tabular-nums" data-feed-id="<?= htmlspecialchars($fId) ?>"><?= fmtViews($fViews) ?></span>
                        </div>

                        <!-- 5. Share Icon (Paper Airplane ✈️ + 95) -->
                        <button type="button" onclick="handleContentShare('gent', '<?= htmlspecialchars($fId) ?>', this)" class="gent-share-btn flex items-center gap-1.5 hover:text-blue-500 cursor-pointer transition" title="Bagikan ke Teman">
                          <svg class="w-[18px] h-[18px] rotate-0" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/>
                          </svg>
                          <span class="gent-shares text-[13px] font-semibold tabular-nums" data-feed-id="<?= htmlspecialchars($fId) ?>"><?= fmtViews($fShares) ?></span>
                        </button>`;

if (!code.includes(barTarget)) {
    console.error('barTarget not found');
    process.exit(1);
}
code = code.replace(barTarget, barReplace);

// 4. Add handleContentShare JS function
const jsTarget = `// Follow Helper untuk Sidebar Rekomendasi Akun di Feeds`;
const jsShareFunc = `// Unified Share Handler untuk Gent, Artikel & Loker
    async function handleContentShare(contentType, contentId, btn) {
      if (!contentId) return;
      const shareUrl = window.location.origin + (contentType === 'gent' ? ('/feeds/' + contentId) : ('/' + contentId));
      
      // 1. Salin ke clipboard
      try {
        if (navigator.clipboard && window.isSecureContext) {
          await navigator.clipboard.writeText(shareUrl);
        } else {
          const ta = document.createElement('textarea');
          ta.value = shareUrl;
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          document.body.removeChild(ta);
        }
        if (typeof showToast === 'function') {
          showToast('Tautan disalin ke papan klip!');
        }
      } catch (e) {
        if (typeof showToast === 'function') {
          showToast('Tautan siap dibagikan: ' + shareUrl);
        }
      }

      // 2. Optimistic update counter share
      let counterEl = btn ? btn.querySelector('.gent-shares') : null;
      if (!counterEl && btn) {
        counterEl = btn.querySelector('span:last-child');
      }
      if (counterEl) {
        let currentNum = parseInt(counterEl.textContent.replace(/[^0-9]/g, '')) || 0;
        counterEl.textContent = (currentNum + 1).toString();
      }

      // 3. Panggil API Share
      try {
        const res = await fetch('/api/share.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({ content_type: contentType, content_id: contentId, shared_to: 'clipboard' })
        });
        const data = await res.json();
        if (data.success && counterEl && data.share_count !== undefined) {
          counterEl.textContent = data.share_count.toString();
        }
      } catch (err) {}
    }

    `;

if (!code.includes(jsTarget)) {
    console.error('jsTarget not found');
    process.exit(1);
}
code = code.replace(jsTarget, jsShareFunc + jsTarget);

fs.writeFileSync('public/index.php', code, 'utf8');
console.log('SUCCESS: Share metric (pesawat kertas) integrated into index.php!');
