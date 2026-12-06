import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

// Add "Salin tautan" button + Quick-jump pills right inside the right content column header
const rightColMarker = '<!-- RIGHT CONTENT:';
let rIdx = c.indexOf(rightColMarker);
if (rIdx === -1) rIdx = c.indexOf('Daftar Halaman');

// Find the opening of the right column content card
const copyLinkAndPills = `
              <!-- Help Center Top Bar: Breadcrumb + Salin Tautan -->
              <div class="flex items-center justify-between gap-3 pb-3 mb-4 border-b border-zinc-100 dark:border-zinc-800">
                <span class="text-xs font-semibold text-zinc-400">Pusat Informasi &amp; Bantuan gents</span>
                <button type="button" onclick="navigator.clipboard.writeText(window.location.href).then(()=>{this.textContent='✓ Tersalin';setTimeout(()=>this.textContent='🔗 Salin tautan',2000);})" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full border border-zinc-200 dark:border-zinc-700 text-xs font-bold text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition cursor-pointer">
                  🔗 Salin tautan
                </button>
              </div>
              <!-- Quick-Jump Pills -->
              <div class="flex items-center gap-2 overflow-x-auto pb-3 mb-4 no-scrollbar">
                <a href="/?page=tentang#platform-kami" class="shrink-0 px-3 py-1.5 rounded-full border border-zinc-200 dark:border-zinc-700 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:border-[#CC0000] hover:text-[#CC0000] transition">Platform Kami</a>
                <a href="/?page=tentang#redaksi" class="shrink-0 px-3 py-1.5 rounded-full border border-zinc-200 dark:border-zinc-700 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:border-[#CC0000] hover:text-[#CC0000] transition">Susunan Redaksi</a>
                <a href="/?page=aturan#layanan-kami" class="shrink-0 px-3 py-1.5 rounded-full border border-zinc-200 dark:border-zinc-700 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:border-[#CC0000] hover:text-[#CC0000] transition">Layanan Kami</a>
                <a href="/?page=aturan#gentspay" class="shrink-0 px-3 py-1.5 rounded-full border border-zinc-200 dark:border-zinc-700 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:border-[#CC0000] hover:text-[#CC0000] transition">gentsPay</a>
                <a href="/?page=aturan#disclaimer" class="shrink-0 px-3 py-1.5 rounded-full border border-zinc-200 dark:border-zinc-700 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:border-[#CC0000] hover:text-[#CC0000] transition">Disclaimer</a>
              </div>`;

const targetRightStart = `<?php if ($pageParam === 'tentang'): ?>`;
if (c.includes(targetRightStart) && !c.includes('Salin tautan')) {
  c = c.replace(targetRightStart, copyLinkAndPills + '\n              ' + targetRightStart);
  fs.writeFileSync('public/index.php', c, 'utf8');
  console.log('Added Help Center Copy Link & Quick-Jump Pills to public/index.php');
} else {
  console.log('Skipped or already present.');
}
