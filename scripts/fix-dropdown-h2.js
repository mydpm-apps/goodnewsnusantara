import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Replace the H2 Nav section with responsive overflow and click-toggle support
const oldH2Nav = `    <nav class="bg-white dark:bg-zinc-900 border-b border-zinc-200/80 dark:border-zinc-800 shadow-2xs w-full transition-colors z-30">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between sm:justify-start gap-1 sm:gap-2 h-12 sm:h-14 overflow-x-auto no-scrollbar py-1">
        <!-- Tombol Semua Berita (Badge Merah Sesuai Mockup) -->
        <a href="/news"
           class="px-3.5 py-1.5 rounded-lg text-xs font-black transition-all shrink-0 flex items-center gap-1 <?= (empty($categoryParam) && empty($queryParam)) ? 'bg-[#CC0000] text-white shadow-xs' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 hover:bg-[#CC0000] hover:text-white' ?>">
          <span>Semua Berita</span>
        </a>

        <!-- Daftar Kategori dengan Chevron Dropdown Subkategori -->
        <?php foreach ($h2Categories as $cat): ?>
          <?php
            $catActive = (strcasecmp($categoryParam ?? '', $cat['name']) === 0 || strcasecmp($_GET['q'] ?? '', $cat['name']) === 0);
          ?>
          <div class="relative group py-1.5 shrink-0">
            <a href="?category=<?= urlencode(strtoupper($cat['name'])) ?>"
               class="px-2.5 sm:px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1 whitespace-nowrap <?= $catActive ? 'text-[#CC0000] font-black' : 'text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000]' ?>">
              <span><?= htmlspecialchars($cat['name']) ?></span>
              <svg class="w-3 h-3 stroke-[2.5] text-zinc-400 group-hover:text-[#CC0000] transition-transform duration-200 group-hover:rotate-180 opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path>
              </svg>
            </a>

            <!-- Subkategori Dropdown Menu -->
            <div class="absolute top-full left-0 mt-0.5 w-48 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl shadow-xl py-2 z-50 hidden group-hover:block transition-all duration-150">
              <?php foreach ($cat['subs'] as $sub): ?>
                <a href="?category=<?= urlencode(strtoupper($cat['name'])) ?>&sub=<?= urlencode($sub) ?>"
                   class="w-full text-left px-4 py-2 text-xs font-semibold transition-colors flex items-center justify-between text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800">
                  <span><?= htmlspecialchars($sub) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>

        <!-- Menu Lainnya dengan Grid Icon -->
        <div class="relative group py-1.5 shrink-0 sm:ml-auto">
          <button type="button" class="px-2.5 sm:px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] cursor-pointer">
            <svg class="w-3.5 h-3.5 text-zinc-500 group-hover:text-[#CC0000]" fill="currentColor" viewBox="0 0 24 24"><path d="M4 4h4v4H4V4zm6 0h4v4h-4V4zm6 0h4v4h-4V4zM4 10h4v4H4v-4zm6 0h4v4h-4v-4zm6 0h4v4h-4v-4zM4 16h4v4H4v-4zm6 0h4v4h-4v-4zm6 0h4v4h-4v-4z"/></svg>
            <span>Lainnya</span>
            <svg class="w-3 h-3 stroke-[2.5] text-zinc-400 group-hover:text-[#CC0000] transition-transform duration-200 group-hover:rotate-180 opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path>
            </svg>
          </button>
          <div class="absolute top-full right-0 mt-0.5 w-52 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl shadow-xl py-2 z-50 hidden group-hover:block transition-all duration-150">
            <a href="?view=tv" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>📺</span> GNN Video TV
            </a>
            <a href="?view=gallery" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>🖼️</span> Galeri Foto
            </a>
            <a href="?category=LINGKUNGAN" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>🌱</span> Lingkungan & Iklim
            </a>
            <a href="?category=SOSIAL" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>🤝</span> Sosial & Budaya
            </a>
          </div>
        </div>

      </div>
    </nav>`;

const newH2Nav = `    <nav class="bg-white dark:bg-zinc-900 border-b border-zinc-200/80 dark:border-zinc-800 shadow-2xs w-full transition-colors relative z-40">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between sm:justify-start gap-1 sm:gap-2 h-12 sm:h-14 overflow-x-auto sm:overflow-visible no-scrollbar py-1">
        <!-- Tombol Semua Berita (Badge Merah Sesuai Mockup) -->
        <a href="/news"
           class="px-3.5 py-1.5 rounded-lg text-xs font-black transition-all shrink-0 flex items-center gap-1 <?= (empty($categoryParam) && empty($queryParam)) ? 'bg-[#CC0000] text-white shadow-xs' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 hover:bg-[#CC0000] hover:text-white' ?>">
          <span>Semua Berita</span>
        </a>

        <!-- Daftar Kategori dengan Chevron Dropdown Subkategori -->
        <?php foreach ($h2Categories as $idx => $cat): ?>
          <?php
            $catActive = (strcasecmp($categoryParam ?? '', $cat['name']) === 0 || strcasecmp($_GET['q'] ?? '', $cat['name']) === 0);
          ?>
          <div class="relative h2-dropdown-group group py-1.5 shrink-0" data-dropdown-id="h2_dd_<?= $idx ?>">
            <div class="flex items-center rounded-lg hover:bg-zinc-50 dark:hover:bg-zinc-800/60 transition">
              <a href="?category=<?= urlencode(strtoupper($cat['name'])) ?>"
                 class="pl-2.5 sm:pl-3 pr-1 py-1.5 text-xs font-bold transition flex items-center gap-1 whitespace-nowrap <?= $catActive ? 'text-[#CC0000] font-black' : 'text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000]' ?>">
                <span><?= htmlspecialchars($cat['name']) ?></span>
              </a>
              <button type="button" onclick="toggleH2Dropdown('h2_dd_<?= $idx ?>', event)" class="p-1.5 text-zinc-400 hover:text-[#CC0000] transition cursor-pointer" title="Lihat Subkategori">
                <svg class="w-3 h-3 stroke-[2.5] transition-transform duration-200 h2-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path>
                </svg>
              </button>
            </div>

            <!-- Subkategori Dropdown Menu -->
            <div id="h2_dd_<?= $idx ?>" class="h2-dropdown-menu absolute top-full left-0 mt-1 w-52 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl shadow-2xl py-2 z-50 hidden group-hover:block transition-all duration-150">
              <div class="px-3.5 py-1 text-[10px] font-black uppercase tracking-wider text-zinc-400 border-b border-zinc-100 dark:border-zinc-800/80 mb-1">
                Subkategori <?= htmlspecialchars($cat['name']) ?>
              </div>
              <?php foreach ($cat['subs'] as $sub): ?>
                <a href="?category=<?= urlencode(strtoupper($cat['name'])) ?>&sub=<?= urlencode($sub) ?>"
                   class="w-full text-left px-3.5 py-2 text-xs font-semibold transition-colors flex items-center justify-between text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-red-50 dark:hover:bg-red-950/30">
                  <span><?= htmlspecialchars($sub) ?></span>
                  <svg class="w-3 h-3 text-zinc-300 dark:text-zinc-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>

        <!-- Menu Lainnya dengan Grid Icon -->
        <div class="relative h2-dropdown-group group py-1.5 shrink-0 sm:ml-auto" data-dropdown-id="h2_dd_more">
          <button type="button" onclick="toggleH2Dropdown('h2_dd_more', event)" class="px-2.5 sm:px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] cursor-pointer">
            <svg class="w-3.5 h-3.5 text-zinc-500 group-hover:text-[#CC0000]" fill="currentColor" viewBox="0 0 24 24"><path d="M4 4h4v4H4V4zm6 0h4v4h-4V4zm6 0h4v4h-4V4zM4 10h4v4H4v-4zm6 0h4v4h-4v-4zm6 0h4v4h-4v-4zM4 16h4v4H4v-4zm6 0h4v4h-4v-4zm6 0h4v4h-4v-4z"/></svg>
            <span>Lainnya</span>
            <svg class="w-3 h-3 stroke-[2.5] text-zinc-400 group-hover:text-[#CC0000] transition-transform duration-200 h2-chevron opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path>
            </svg>
          </button>
          <div id="h2_dd_more" class="h2-dropdown-menu absolute top-full right-0 mt-1 w-52 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl shadow-2xl py-2 z-50 hidden group-hover:block transition-all duration-150">
            <a href="?view=tv" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>📺</span> GNN Video TV
            </a>
            <a href="?view=gallery" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>🖼️</span> Galeri Foto
            </a>
            <a href="?category=LINGKUNGAN" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>🌱</span> Lingkungan & Iklim
            </a>
            <a href="?category=SOSIAL" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>🤝</span> Sosial & Budaya
            </a>
          </div>
        </div>

      </div>
    </nav>
    <script>
      function toggleH2Dropdown(id, e) {
        if (e) {
          e.preventDefault();
          e.stopPropagation();
        }
        const target = document.getElementById(id);
        const isOpen = target && !target.classList.contains('hidden');
        
        // Tutup dropdown lain
        document.querySelectorAll('.h2-dropdown-menu').forEach(function(el) {
          el.classList.add('hidden');
        });
        document.querySelectorAll('.h2-chevron').forEach(function(ch) {
          ch.classList.remove('rotate-180', 'text-[#CC0000]');
        });

        if (target && !isOpen) {
          target.classList.remove('hidden');
          const group = target.closest('.h2-dropdown-group');
          if (group) {
            const chevron = group.querySelector('.h2-chevron');
            if (chevron) chevron.classList.add('rotate-180', 'text-[#CC0000]');
          }
        }
      }

      // Close dropdown when clicking outside
      document.addEventListener('click', function(e) {
        if (!e.target.closest('.h2-dropdown-group')) {
          document.querySelectorAll('.h2-dropdown-menu').forEach(function(el) {
            el.classList.add('hidden');
          });
          document.querySelectorAll('.h2-chevron').forEach(function(ch) {
            ch.classList.remove('rotate-180', 'text-[#CC0000]');
          });
        }
      });
    </script>`;

if (!content.includes(oldH2Nav)) {
    console.error("oldH2Nav not found!");
    process.exit(1);
}

content = content.replace(oldH2Nav, newH2Nav);
fs.writeFileSync('public/index.php', content, 'utf8');
console.log("public/index.php updated with both hover AND click support for Header 2 dropdowns, plus overflow-visible on desktop!");
