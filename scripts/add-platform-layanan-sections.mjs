import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

// 1. Link "Platform Kami" and "Layanan Kami" in the sidebar tree
c = c.replace(
  '<div class="px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-zinc-400">Platform Kami</div>',
  '<a href="/?page=tentang#platform-kami" class="block px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-zinc-500 hover:text-[#CC0000] transition">Platform Kami</a>'
);
c = c.replace(
  '<div class="px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-zinc-400">Layanan Kami</div>',
  '<a href="/?page=aturan#layanan-kami" class="block px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-zinc-500 hover:text-[#CC0000] transition">Layanan Kami</a>'
);

// 2. Add Platform Kami (gents platform & Good News Nusantara) section to ?page=tentang
const tentangMarker = `elseif ($pageParam === 'tentang'):`;
const tIdx = c.indexOf(tentangMarker);
if (tIdx !== -1 && !c.includes('id="platform-kami"')) {
  const spaceYIdx = c.indexOf('<div class="space-y-', tIdx);
  if (spaceYIdx !== -1) {
    const afterTag = c.indexOf('>', spaceYIdx) + 1;
    const platformSection = `
              <!-- Platform Kami: gents platform & Good News Nusantara -->
              <div id="platform-kami" class="space-y-4 pb-5 border-b border-zinc-200 dark:border-zinc-800 scroll-mt-24">
                <h2 class="text-lg sm:text-xl font-black text-zinc-900 dark:text-zinc-100">Platform Kami</h2>
                <p class="text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  Kami mengelola dua identitas platform digital yang saling terhubung namun memiliki fokus layanan masing-masing:
                </p>
                <div id="gents" class="space-y-1.5 scroll-mt-24">
                  <h3 class="text-base font-bold text-zinc-900 dark:text-zinc-100">1. gents platform (gents.my.id)</h3>
                  <p class="text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                    <strong>gents</strong> adalah <em>social-news platform</em> yang menggabungkan portal berita positif dengan jejaring sosial interaktif (Feeds Gent, Circle komunitas, Pesan Langsung, Gentsight untuk kreator/KOL, serta dompet saldo gentsPay).
                  </p>
                </div>
                <div id="gnn" class="space-y-1.5 scroll-mt-24">
                  <h3 class="text-base font-bold text-zinc-900 dark:text-zinc-100">2. Good News Nusantara (goodnewsnusantara.my.id)</h3>
                  <p class="text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                    <strong>Good News Nusantara (GNN)</strong> adalah portal media siber independen yang berfokus menyajikan berita positif, inovasi lokal, prestasi anak bangsa, budaya, dan kabar inspiratif dari seluruh Indonesia.
                  </p>
                </div>
              </div>
`;
    c = c.slice(0, afterTag) + platformSection + c.slice(afterTag);
    console.log('Added Platform Kami section to ?page=tentang.');
  }
}

// 3. Ensure id="layanan-kami" is on Ketentuan Layanan Per Fitur
c = c.replace(
  '<h3 class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100">Ketentuan Layanan Per Fitur</h3>',
  '<h3 id="layanan-kami" class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100 scroll-mt-24">Layanan Kami &amp; Ketentuan Per Fitur</h3>'
);

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Successfully updated Platform Kami & Layanan Kami.');
