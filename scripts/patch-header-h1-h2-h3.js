import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// =========================================================================
// 1. Definisikan komponen H1, H2, H3 yang bersih, terstruktur & presisi sesuai rekomendasi:
// H1: Tinggi desktop 76-84px (sm:h-20), Logo GNN + Brand, Menu (News, Gents, Loker), Search, Bookmark, Profile
// H2: Kategori berita dinamis (khusus News), tinggi desktop 54-58px (sm:h-14)
// H3: Breaking News ticker (khusus News), tinggi desktop 44-48px (sm:h-11)
// =========================================================================

const newHeaderHierarchy = `
  <!-- ============================================================== -->
  <!-- HIERARKI HEADER RESMI GNN (H1 - H2 - H3) -->
  <!-- ============================================================== -->
  <?php
    // Deteksi halaman aktif
    $isNewsPage = ($viewParam === 'news' || (empty($viewParam) && empty($articleParam) && empty($pageParam) && empty($queryParam)) || !empty($articleParam) || !empty($categoryParam));
    $isGentsPage = ($viewParam === 'feeds' || $viewParam === 'feeds_compose');
    $isLokerPage = ($viewParam === 'loker');

    // Jika masuk ke Gents atau Loker, ruang H2 dan H3 disembunyikan sepenuhnya (tidak menyisakan tempat kosong)
    $showH2 = $isNewsPage;
    $showH3 = $isNewsPage;
  ?>

  <!-- ============================================================== -->
  <!-- H1 — NAVIGASI UTAMA (TINGGI DESKTOP 76-84px: h-16 sm:h-20) -->
  <!-- KONSISTEN DI SEMUA HALAMAN AGAR IDENTITAS PLATFORM TETAP UTUH -->
  <!-- ============================================================== -->
  <header class="bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 sticky top-0 z-40 shadow-xs transition-colors w-full">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-3 h-16 sm:h-20 w-full">
      
      <!-- Logo GNN + Brand Tagline -->
      <a href="/" class="flex items-center gap-3 shrink-0 group select-none py-1" title="Good News Nusantara">
        <div class="bg-[#CC0000] text-white font-black px-3.5 py-1.5 rounded-xl text-lg sm:text-xl tracking-tighter shadow-sm flex items-center justify-center">
          GNN
        </div>
        <div class="border-l border-zinc-300 dark:border-zinc-700 pl-3 hidden sm:flex flex-col justify-center">
          <span class="text-xs sm:text-sm font-extrabold text-zinc-900 dark:text-zinc-100 tracking-tight leading-none group-hover:text-[#CC0000] transition-colors">Good News</span>
          <span class="text-[10px] sm:text-[11px] font-bold text-zinc-500 dark:text-zinc-400 tracking-wider uppercase leading-tight mt-0.5">Nusantara</span>
        </div>
      </a>

      <!-- Menu Utama: News, Gents, Loker -->
      <nav class="flex items-center justify-center gap-2 sm:gap-6 flex-1 max-w-md mx-auto">
        <!-- 1. News -->
        <a href="/news"
           class="relative py-2.5 px-3 sm:px-4 text-xs sm:text-sm font-black flex items-center gap-2 rounded-xl transition-all <?= $isNewsPage ? 'text-[#CC0000] font-black' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>"
           title="Portal Berita Positif">
          <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 <?= $isNewsPage ? 'stroke-[#CC0000]' : 'stroke-current' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/>
          </svg>
          <span>News</span>
          <?php if ($isNewsPage): ?>
            <span class="absolute bottom-0 inset-x-2 h-[3px] bg-[#CC0000] rounded-full"></span>
          <?php endif; ?>
        </a>

        <!-- 2. Gents -->
        <a href="/feeds"
           class="relative py-2.5 px-3 sm:px-4 text-xs sm:text-sm font-black flex items-center gap-2 rounded-xl transition-all <?= $isGentsPage ? 'text-[#CC0000] font-black' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>"
           title="Gents Social Media Feed">
          <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 <?= $isGentsPage ? 'stroke-[#CC0000]' : 'stroke-current' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
          </svg>
          <span>Gents</span>
          <?php if ($isGentsPage): ?>
            <span class="absolute bottom-0 inset-x-2 h-[3px] bg-[#CC0000] rounded-full"></span>
          <?php endif; ?>
        </a>

        <!-- 3. Loker -->
        <a href="/loker"
           class="relative py-2.5 px-3 sm:px-4 text-xs sm:text-sm font-black flex items-center gap-2 rounded-xl transition-all <?= $isLokerPage ? 'text-[#CC0000] font-black' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>"
           title="Portal Lowongan Kerja">
          <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 <?= $isLokerPage ? 'stroke-[#CC0000]' : 'stroke-current' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
          </svg>
          <span>Loker</span>
          <?php if ($isLokerPage): ?>
            <span class="absolute bottom-0 inset-x-2 h-[3px] bg-[#CC0000] rounded-full"></span>
          <?php endif; ?>
        </a>
      </nav>

      <!-- Right Header: Search, Bookmark, Profile/Account -->
      <div class="flex items-center gap-2 sm:gap-3 shrink-0">
        <!-- Search Button -->
        <button type="button" onclick="toggleSearchBar()" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition cursor-pointer" title="Cari Berita">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
          </svg>
        </button>

        <!-- Search Popup (Slide Down when Clicked) -->
        <div id="searchDropdownBar" class="hidden absolute top-full left-0 right-0 bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 p-3 shadow-lg z-50">
          <div class="max-w-xl mx-auto flex items-center gap-2">
            <form method="GET" action="/" class="relative flex-1">
              <input type="text" name="q" id="headerSearchInput" value="<?= htmlspecialchars($queryParam) ?>" placeholder="Ketik kata kunci berita & tekan Enter..." class="w-full bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-full py-2 pl-4 pr-10 text-xs sm:text-sm font-medium text-zinc-900 dark:text-white placeholder-zinc-400 focus:outline-none focus:border-[#CC0000]">
              <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-zinc-400 hover:text-[#CC0000]">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
              </button>
            </form>
            <button type="button" onclick="toggleSearchBar()" class="p-2 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 text-xs font-bold">
              ✕
            </button>
          </div>
        </div>

        <!-- Bookmark Button -->
        <a href="/news" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition hidden sm:inline-flex" title="Berita Tersimpan">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/>
          </svg>
        </a>

        <!-- Profile/Login Icon -->
        <a href="/studio/" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition flex items-center justify-center" title="Masuk / Akun Studio">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
          </svg>
        </a>

        <!-- Mobile Hamburger Toggle -->
        <button type="button" onclick="toggleMobileNavDrawer()" class="p-2 md:hidden text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] rounded-xl focus:outline-none" title="Menu Kategori">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
        </button>
      </div>
    </div>
  </header>

  <!-- ============================================================== -->
  <!-- H2 — KATEGORI BERITA (KHUSUS NEWS, TINGGI DESKTOP 54-58px: sm:h-14) -->
  <!-- DINAMIS DENGAN DROPDOWN SUBKATEGORI -->
  <!-- ============================================================== -->
  <?php if ($showH2): ?>
    <?php
      $h2Categories = [
          ['name' => 'Nasional', 'subs' => ['Politik', 'Pemerintahan', 'Hukum', 'Pertahanan']],
          ['name' => 'Daerah', 'subs' => ['Jawa', 'Sumatera', 'Kalimantan', 'Sulawesi', 'Bali & Nusa Tenggara', 'Maluku & Papua']],
          ['name' => 'Ekonomi', 'subs' => ['Keuangan', 'Bisnis & UMKM', 'Investasi', 'Perekonomian']],
          ['name' => 'Teknologi', 'subs' => ['AI & Robotika', 'Gadget', 'Internet', 'Sains & Riset']],
          ['name' => 'Olahraga', 'subs' => ['Sepak Bola', 'Bulu Tangkis', 'Otomotif', 'E-Sports']],
          ['name' => 'Gaya Hidup', 'subs' => ['Kesehatan', 'Kuliner', 'Wisata', 'Otomotif', 'Entertainment']],
          ['name' => 'Internasional', 'subs' => ['Asia', 'Eropa', 'Amerika', 'Timur Tengah']]
      ];
    ?>
    <nav class="bg-white dark:bg-zinc-900 border-b border-zinc-200/80 dark:border-zinc-800 shadow-2xs w-full transition-colors z-30">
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
                <a href="?q=<?= urlencode($sub) ?>"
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
    </nav>
  <?php endif; ?>

  <!-- ============================================================== -->
  <!-- H3 — BREAKING NEWS (KHUSUS NEWS, TINGGI DESKTOP 44-48px: sm:h-11) -->
  <!-- TICKER BERJALAN OTOMATIS & DAPAT DIKLIK MENUJU BERITA TERKAIT -->
  <!-- ============================================================== -->
  <?php if ($showH3): ?>
    <?php
      $breakingArticles = array_filter($allArticles, function($a) {
          return !empty($a['breaking']);
      });
      if (empty($breakingArticles)) {
          $breakingArticles = array_slice($allArticles, 0, 5);
      }
    ?>
    <div class="bg-[#CC0000] text-white h-10 sm:h-11 px-4 sm:px-6 flex items-center gap-3 overflow-hidden shadow-xs z-20">
      <!-- Label Breaking News Pill Putih -->
      <div class="bg-white text-[#CC0000] px-3 py-1 font-black uppercase text-[10.5px] sm:text-xs tracking-wider shrink-0 rounded-full flex items-center gap-1.5 shadow-xs">
        <svg class="w-3.5 h-3.5 fill-current text-[#CC0000]" viewBox="0 0 24 24"><path d="M12 23c6.075 0 11-4.925 11-11 0-4.043-2.185-7.585-5.464-9.518-.328-.194-.746-.113-.984.19-.24.305-.188.75.122 1 .288.232.553.488.793.766-1.558-.093-3.082.463-4.225 1.54C11.516 7.643 10.74 9.948 11.08 12.19c.07.45-.23.87-.68.94-.45.07-.87-.23-.94-.68-.39-2.58.46-5.23 2.34-7.01-1.34.62-2.48 1.65-3.23 2.94-.95 1.63-1.22 3.56-.76 5.43.08.33-.08.67-.39.8-.31.13-.67.01-.84-.28C6.18 13.62 6 12.83 6 12c0-1.8.63-3.46 1.7-4.78.26-.32.22-.79-.09-1.06-.31-.27-.78-.24-1.06.07C5.04 8.01 4.25 10.12 4.25 12.4c0 5.86 4.75 10.6 10.6 10.6H12z"/></svg>
        <span>BREAKING NEWS</span>
      </div>

      <div class="h-4 w-px bg-white/30 shrink-0 hidden sm:block"></div>
      
      <!-- Ticker Berjalan Otomatis (Marquee) & Dapat Diklik Menuju Berita -->
      <div class="overflow-hidden whitespace-nowrap flex-grow relative group/marquee py-0.5">
        <div class="inline-flex gap-8 text-[12px] sm:text-[13px] font-semibold animate-marquee group-hover/marquee:[animation-play-state:paused]">
          <?php foreach (array_merge($breakingArticles, $breakingArticles) as $bItem): ?>
            <a href="<?= getArticleUrl($bItem) ?>" class="hover:underline inline-flex items-center gap-2 shrink-0 text-white transition-opacity hover:opacity-90">
              <span class="font-black text-yellow-200">[<?= htmlspecialchars($bItem['category']) ?>]</span>
              <span><?= htmlspecialchars($bItem['title']) ?></span>
              <span class="text-white/60">•</span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Tombol Selengkapnya di Kanan -->
      <a href="/news" class="shrink-0 text-xs font-black text-white hover:text-yellow-200 flex items-center gap-1 pl-3 border-l border-white/20 transition whitespace-nowrap" title="Lihat Semua Berita">
        <span class="hidden sm:inline">Selengkapnya</span>
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
      </a>
    </div>
  <?php endif; ?>

  <!-- ============================================================== -->
  <!-- MOBILE SLIDE-OVER NAVIGATION DRAWER -->
  <!-- ============================================================== -->
  <div id="mobileNavBackdrop" onclick="toggleMobileNavDrawer()" class="hidden fixed inset-0 bg-black/60 backdrop-blur-xs z-50 transition-opacity duration-300"></div>

  <div id="mobileNavDrawer" class="fixed inset-y-0 right-0 w-[85%] max-w-[340px] bg-white dark:bg-zinc-900 z-50 shadow-2xl transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col justify-between">
    <div class="p-4 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between">
      <div class="flex items-center gap-2">
        <div class="bg-[#CC0000] text-white font-black px-2.5 py-1 rounded-lg text-sm">GNN</div>
        <span class="text-xs font-extrabold text-zinc-900 dark:text-white">Good News Nusantara</span>
      </div>
      <button type="button" onclick="toggleMobileNavDrawer()" class="w-8 h-8 rounded-full bg-zinc-100 dark:bg-zinc-800 flex items-center justify-center text-zinc-500 hover:text-zinc-900 dark:hover:text-white transition" title="Tutup Menu">
        ✕
      </button>
    </div>

    <div class="flex-1 overflow-y-auto px-4 py-3 divide-y divide-zinc-100 dark:divide-zinc-800/60 text-sm font-semibold text-zinc-800 dark:text-zinc-200">
      <div class="pb-3">
        <form method="GET" action="/" class="relative w-full">
          <input type="text" name="q" value="<?= htmlspecialchars($queryParam) ?>" placeholder="Cari berita atau topik..." class="w-full bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-xl py-2 pl-3.5 pr-9 text-xs font-medium text-zinc-900 dark:text-white placeholder-zinc-400 focus:outline-none focus:border-[#CC0000]">
          <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-zinc-400">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
          </button>
        </form>
      </div>

      <!-- Menu Utama Mobile: News, Gents, Loker -->
      <div class="py-2 space-y-1">
        <a href="/news" class="flex items-center justify-between py-2.5 px-3 rounded-xl font-bold <?= $isNewsPage ? 'bg-red-50 dark:bg-red-950/40 text-[#CC0000]' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-800 dark:text-zinc-200' ?>">
          <span class="flex items-center gap-2.5">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
            <span>News (Berita)</span>
          </span>
          <svg class="w-4 h-4 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
        </a>

        <a href="/feeds" class="flex items-center justify-between py-2.5 px-3 rounded-xl font-bold <?= $isGentsPage ? 'bg-orange-50 dark:bg-orange-950/40 text-[#E64A19]' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-800 dark:text-zinc-200' ?>">
          <span class="flex items-center gap-2.5">
            <span class="w-2.5 h-2.5 rounded-full bg-[#E64A19] animate-pulse"></span>
            <span>Gents (Feeds Sosial)</span>
          </span>
          <svg class="w-4 h-4 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
        </a>

        <a href="/loker" class="flex items-center justify-between py-2.5 px-3 rounded-xl font-bold <?= $isLokerPage ? 'bg-red-50 dark:bg-red-950/40 text-[#CC0000]' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-800 dark:text-zinc-200' ?>">
          <span class="flex items-center gap-2.5">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
            <span>Loker (Lowongan Kerja)</span>
          </span>
          <span class="text-[10px] px-2 py-0.5 rounded-full bg-red-100 dark:bg-red-950 text-[#CC0000] font-black">Soon</span>
        </a>
      </div>

      <!-- Kategori Berita Mobile -->
      <div class="py-2 space-y-1">
        <div class="text-[11px] font-black uppercase tracking-wider text-zinc-400 py-1">Kategori Berita</div>
        <?php foreach ($h2Categories as $idx => $item): ?>
          <?php $hasSubs = !empty($item['subs']); ?>
          <div class="py-0.5">
            <div class="flex items-center justify-between py-2 px-1 rounded-lg">
              <a href="?category=<?= urlencode(strtoupper($item['name'])) ?>" class="flex-1 text-zinc-900 dark:text-zinc-100 hover:text-[#CC0000] transition">
                <?= htmlspecialchars($item['name']) ?>
              </a>
              <?php if ($hasSubs): ?>
                <button type="button" onclick="toggleMobileSub('mob_sub_<?= $idx ?>', this)" class="p-1 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 cursor-pointer">
                  <svg class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
              <?php endif; ?>
            </div>

            <?php if ($hasSubs): ?>
              <div id="mob_sub_<?= $idx ?>" class="hidden pl-3 pb-2 pt-1 flex flex-wrap gap-1.5">
                <?php foreach ($item['subs'] as $sub): ?>
                  <a href="?q=<?= urlencode($sub) ?>" class="text-xs px-2.5 py-1 rounded-md bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40">
                    <?= htmlspecialchars($sub) ?>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

    </div>

    <!-- Drawer Footer Actions -->
    <div class="p-4 border-t border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900/80 flex items-center justify-between gap-3">
      <button type="button" onclick="toggleDarkMode()" class="flex-1 flex items-center justify-center gap-2 px-3 py-2.5 rounded-xl bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 text-xs font-bold text-zinc-700 dark:text-zinc-200 shadow-2xs hover:bg-zinc-100 dark:hover:bg-zinc-700 transition">
        <svg class="w-4 h-4 fill-current dark:hidden text-zinc-700" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
        <svg class="w-4 h-4 fill-current hidden dark:block text-amber-400" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"></circle><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"></path></svg>
        <span class="dark:hidden">Mode Gelap</span>
        <span class="hidden dark:inline">Mode Terang</span>
      </button>

      <a href="/studio/" class="flex-1 flex items-center justify-center gap-2 py-2.5 bg-[#CC0000] hover:bg-red-700 text-white rounded-xl text-xs font-bold transition shadow-2xs">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
        </svg>
        <span>Masuk</span>
      </a>
    </div>
  </div>
`;

// Cari posisi awal <header dan posisi akhir sebelum <!-- MAIN BODY -->
const startIndex = content.indexOf('<header');
const endIndex = content.indexOf('<!-- MAIN BODY -->');

if (startIndex === -1 || endIndex === -1) {
  console.error("Could not find start or end markers for header block");
  process.exit(1);
}

const beforeBlock = content.substring(0, startIndex);
const afterBlock = content.substring(endIndex);

content = beforeBlock + newHeaderHierarchy + '\n  ' + afterBlock;

fs.writeFileSync('public/index.php', content, 'utf8');
console.log("Successfully replaced header with exact H1, H2, H3 hierarchy structure!");
