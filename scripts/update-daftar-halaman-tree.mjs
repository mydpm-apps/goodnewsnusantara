import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const startMarker = '<!-- Menu 1: Tentang Kami -->';
const endMarker = '<div class="pt-4 mt-3 border-t border-zinc-100 dark:border-zinc-800/80 px-2 space-y-2">';

const sIdx = c.indexOf(startMarker);
const eIdx = c.indexOf(endMarker, sIdx);

if (sIdx === -1 || eIdx === -1) {
  console.error('Markers not found!', sIdx, eIdx);
  process.exit(1);
}

const newTreeMenu = `<!-- Struktur Hierarki Daftar Halaman -->
              <nav class="space-y-1 text-xs sm:text-[13px]">
                <!-- Level 1: Tentang Kami -->
                <a href="/?page=tentang" class="flex items-center justify-between px-3 py-2 rounded-xl font-bold transition <?= $pageParam === 'tentang' ? 'bg-[#CC0000] text-white' : 'text-zinc-800 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800/80' ?>">
                  <span>Tentang Kami</span>
                </a>
                <!-- Level 2: Platform Kami -->
                <div class="pl-3 space-y-0.5 border-l border-zinc-200 dark:border-zinc-800 ml-3">
                  <div class="px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-zinc-400">Platform Kami</div>
                  <!-- Level 3: gents platform & good news nusantara -->
                  <div class="pl-3 space-y-0.5 border-l border-zinc-200 dark:border-zinc-800 ml-2.5">
                    <a href="/?page=tentang#gents" class="block px-2.5 py-1.5 rounded-lg text-zinc-600 dark:text-zinc-400 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">gents platform</a>
                    <a href="/?page=tentang#gnn" class="block px-2.5 py-1.5 rounded-lg text-zinc-600 dark:text-zinc-400 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">Good News Nusantara</a>
                  </div>
                  <a href="/?page=redaksi" class="block px-2.5 py-1.5 rounded-lg font-semibold transition <?= $pageParam === 'redaksi' ? 'text-[#CC0000] bg-red-50 dark:bg-red-950/30' : 'text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60' ?>">Susunan Redaksi</a>
                  <a href="/?page=kontak" class="block px-2.5 py-1.5 rounded-lg font-semibold transition <?= $pageParam === 'kontak' ? 'text-[#CC0000] bg-red-50 dark:bg-red-950/30' : 'text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60' ?>">Kontak Kami</a>
                </div>

                <!-- Level 1: Pedoman Media Siber -->
                <a href="/?page=pedoman" class="flex items-center justify-between px-3 py-2 rounded-xl font-bold transition <?= $pageParam === 'pedoman' ? 'bg-[#CC0000] text-white' : 'text-zinc-800 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800/80' ?>">
                  <span>Pedoman Media Siber</span>
                </a>

                <!-- Level 1: Kebijakan Privasi -->
                <a href="/?page=privasi" class="flex items-center justify-between px-3 py-2 rounded-xl font-bold transition <?= $pageParam === 'privasi' ? 'bg-[#CC0000] text-white' : 'text-zinc-800 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800/80' ?>">
                  <span>Kebijakan Privasi</span>
                </a>

                <!-- Level 1: Ketentuan Layanan -->
                <a href="/?page=aturan" class="flex items-center justify-between px-3 py-2 rounded-xl font-bold transition <?= $pageParam === 'aturan' ? 'bg-[#CC0000] text-white' : 'text-zinc-800 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800/80' ?>">
                  <span>Ketentuan Layanan</span>
                </a>
                <!-- Level 2: Layanan Kami & Disclaimer -->
                <div class="pl-3 space-y-0.5 border-l border-zinc-200 dark:border-zinc-800 ml-3">
                  <div class="px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-zinc-400">Layanan Kami</div>
                  <!-- Level 3: News, Gents, Gentsight, gentsPay -->
                  <div class="pl-3 space-y-0.5 border-l border-zinc-200 dark:border-zinc-800 ml-2.5">
                    <a href="/?page=aturan#news" class="block px-2.5 py-1.5 rounded-lg text-zinc-600 dark:text-zinc-400 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">News</a>
                    <a href="/?page=aturan#gents" class="block px-2.5 py-1.5 rounded-lg text-zinc-600 dark:text-zinc-400 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">Gents</a>
                    <!-- Level 4: Berlangganan -->
                    <div class="pl-3 space-y-0.5 border-l border-zinc-200 dark:border-zinc-800 ml-2.5">
                      <a href="/?page=aturan#berlangganan" class="block px-2.5 py-1 rounded-lg text-[12px] text-zinc-500 dark:text-zinc-400 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">Berlangganan</a>
                    </div>
                    <a href="/?page=aturan#gentsight" class="block px-2.5 py-1.5 rounded-lg text-zinc-600 dark:text-zinc-400 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">Gentsight</a>
                    <a href="/?page=aturan#gentspay" class="block px-2.5 py-1.5 rounded-lg text-zinc-600 dark:text-zinc-400 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">gentsPay</a>
                    <!-- Level 4: Batasan Tanggung Jawab & Sengketa -->
                    <div class="pl-3 space-y-0.5 border-l border-zinc-200 dark:border-zinc-800 ml-2.5">
                      <a href="/?page=aturan#batasan-tanggung-jawab" class="block px-2.5 py-1 rounded-lg text-[12px] text-zinc-500 dark:text-zinc-400 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">Batasan Tanggung Jawab</a>
                      <a href="/?page=aturan#sengketa" class="block px-2.5 py-1 rounded-lg text-[12px] text-zinc-500 dark:text-zinc-400 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">Sengketa</a>
                    </div>
                  </div>
                  <a href="/?page=aturan#disclaimer" class="block px-2.5 py-1.5 rounded-lg font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800/60 transition">Disclaimer</a>
                </div>

                <!-- Level 1: Karir -->
                <a href="/?page=kontak#karir" class="flex items-center justify-between px-3 py-2 rounded-xl font-bold text-zinc-800 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800/80 transition">
                  <span>Karir</span>
                </a>
              </nav>

              `;

c = c.slice(0, sIdx) + newTreeMenu + c.slice(eIdx);

// Add anchor IDs to the sections in ?page=aturan so sub-links scroll smoothly
c = c.replace('<h4 class="font-bold text-zinc-900 dark:text-zinc-100">1. Portal Berita', '<h4 id="news" class="font-bold text-zinc-900 dark:text-zinc-100 scroll-mt-24">1. Portal Berita');
c = c.replace('<h4 class="font-bold text-zinc-900 dark:text-zinc-100">2. Gents', '<h4 id="gents" class="font-bold text-zinc-900 dark:text-zinc-100 scroll-mt-24">2. Gents');
c = c.replace('<h4 class="font-bold text-zinc-900 dark:text-zinc-100">3. Gentsight', '<h4 id="gentsight" class="font-bold text-zinc-900 dark:text-zinc-100 scroll-mt-24">3. Gentsight');
c = c.replace('<h4 class="font-bold text-zinc-900 dark:text-zinc-100">4. gentsPay', '<h4 id="gentspay" class="font-bold text-zinc-900 dark:text-zinc-100 scroll-mt-24">4. gentsPay');
c = c.replace('<strong>Ketentuan Konten Eksklusif:</strong>', '<span id="berlangganan" class="scroll-mt-24"></span><strong>Ketentuan Konten Eksklusif:</strong>');
c = c.replace('7</span>Penolakan Jaminan &amp; Batasan Tanggung Jawab', '7</span><span id="batasan-tanggung-jawab" class="scroll-mt-24">Penolakan Jaminan &amp; Batasan Tanggung Jawab</span>');
c = c.replace('8</span>Hukum yang Berlaku &amp; Penyelesaian Sengketa', '8</span><span id="sengketa" class="scroll-mt-24">Hukum yang Berlaku &amp; Penyelesaian Sengketa</span>');

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Updated Daftar Halaman hierarchical tree menu in public/index.php');
