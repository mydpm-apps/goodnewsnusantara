import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');
let changes = 0;

// ==========================
// 1. Update mobile redirect dari /feeds -> /gents
// ==========================
const count1 = (content.match(/Location: \/feeds/g) || []).length;
content = content.replaceAll('Location: /feeds', 'Location: /gents');
console.log('✅ 1. Updated Location: /feeds -> /gents (' + count1 + ' occurrences)'); changes++;

// ==========================
// 2. Navigasi: ganti href="/feeds" jadi href="/gents" di header nav
// ==========================
const count2 = (content.match(/href="\/feeds"/g) || []).length;
content = content.replaceAll('href="/feeds"', 'href="/gents"');
console.log('✅ 2. Updated href="/feeds" -> href="/gents" (' + count2 + ' occurrences)'); changes++;

// ==========================
// 3. Update FAB Compose links /feeds/compose -> /gents/compose
// ==========================
const count3 = (content.match(/href="\/feeds\/compose/g) || []).length;
content = content.replaceAll('href="/feeds/compose', 'href="/gents/compose');
console.log('✅ 3. Updated href="/feeds/compose -> /gents/compose (' + count3 + ' occurrences)'); changes++;

// ==========================
// 4. Update autolinkMentionsHashtags: /feeds?topic= -> /gents?topic=
// ==========================
const count4 = (content.match(/\/feeds\?topic=/g) || []).length;
content = content.replaceAll('/feeds?topic=', '/gents?topic=');
console.log('✅ 4. Updated /feeds?topic= -> /gents?topic= (' + count4 + ' occurrences)'); changes++;

// ==========================
// 5. Update Logo Section di Header H1
// ==========================
const oldLogoBlock = `      <!-- Logo GNN + Brand Tagline -->
      <a href="/" class="flex items-center gap-3 shrink-0 group select-none py-1" title="Good News Nusantara">
        <div class="bg-[#CC0000] text-white font-black px-3.5 py-1.5 rounded-xl text-lg sm:text-xl tracking-tighter shadow-sm flex items-center justify-center">
          GNN
        </div>
        <div class="border-l border-zinc-300 dark:border-zinc-700 pl-3 hidden sm:flex flex-col justify-center">
          <span class="text-xs sm:text-sm font-extrabold text-zinc-900 dark:text-zinc-100 tracking-tight leading-none group-hover:text-[#CC0000] transition-colors">Good News</span>
          <span class="text-[10px] sm:text-[11px] font-bold text-zinc-500 dark:text-zinc-400 tracking-wider uppercase leading-tight mt-0.5">Nusantara</span>
        </div>
      </a>`;

const newLogoBlock = `      <!-- Logo Dinamis: GNN untuk /news, Gents untuk /gents -->
      <?php if ($isGentsPage): ?>
        <!-- Logo Gents (halaman /gents) -->
        <a href="/gents" class="flex items-center shrink-0 group select-none py-1" title="Gents by Good News Nusantara">
          <img src="/logo_gents/logogents_bw.jpg" alt="Gents" class="h-10 sm:h-12 w-auto object-contain" id="logoGentsImg">
        </a>
        <script>
          (function() {
            const img = document.getElementById('logoGentsImg');
            if (!img) return;
            const isDark = document.documentElement.classList.contains('dark')
              || localStorage.getItem('gnn_theme') === 'dark'
              || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches && localStorage.getItem('gnn_theme') !== 'light');
            if (isDark) img.src = '/logo_gents/logogents_bh.jpg';
          })();
        </script>
      <?php else: ?>
        <!-- Logo GNN (halaman /news dan lainnya) -->
        <a href="/" class="flex items-center shrink-0 group select-none py-1" title="Good News Nusantara">
          <img src="/NewLogoGNN/HeaderW.jpg" alt="Good News Nusantara" class="h-10 sm:h-12 w-auto object-contain" id="logoGnnImg">
        </a>
        <script>
          (function() {
            const img = document.getElementById('logoGnnImg');
            if (!img) return;
            const isDark = document.documentElement.classList.contains('dark')
              || localStorage.getItem('gnn_theme') === 'dark'
              || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches && localStorage.getItem('gnn_theme') !== 'light');
            if (isDark) img.src = '/NewLogoGNN/HeaderH.jpg';
          })();
        </script>
      <?php endif; ?>`;

if (content.includes(oldLogoBlock)) {
  content = content.replace(oldLogoBlock, newLogoBlock);
  console.log('✅ 5. Updated dynamic logo block in H1 header'); changes++;
} else {
  console.log('⚠️  Logo block exact match not found');
}

// ==========================
// 6. Update /feeds?replied= and similar remaining /feeds references in JS
// ==========================
const count6 = (content.match(/\/feeds\?/g) || []).length;
content = content.replaceAll('/feeds?', '/gents?');
console.log('✅ 6. Updated remaining /feeds? -> /gents? (' + count6 + ' occurrences)'); changes++;

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('\nTotal categories changed:', changes);
console.log('File saved. Size:', content.length);
