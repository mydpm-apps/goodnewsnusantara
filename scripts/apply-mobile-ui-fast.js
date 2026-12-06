import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// ==========================================
// 1. UPDATE HEADER 1: DESKTOP + MOBILE PATEN
// ==========================================
const h1Target = `  <header class="bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 sticky top-0 z-40 shadow-xs transition-colors w-full">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-3 h-16 sm:h-20 w-full">
      
      <!-- Logo Dinamis: GNN untuk /news, Gents untuk /gents -->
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
      <?php endif; ?>

      <!-- Menu Utama: News, Gents, Loker, Gentsight (Paten Header 1) -->
      <nav class="flex items-center justify-center gap-2 sm:gap-6 flex-1 max-w-lg mx-auto">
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
        <a href="/gents"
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

        <!-- 4. Gentsight (KOL Management & 5% Referral) -->
        <a href="/gentsight"
           class="relative py-2.5 px-3 sm:px-4 text-xs sm:text-sm font-black flex items-center gap-2 rounded-xl transition-all <?= $isGentsightPage ? 'text-[#CC0000] font-black' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>"
           title="Gentsight: KOL Management, Proyek Kampanye & Referral 5%">
          <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 <?= $isGentsightPage ? 'stroke-[#CC0000]' : 'stroke-current' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z"/>
          </svg>
          <span>Gentsight</span>
          <?php if ($isGentsightPage): ?>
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

        <!-- Direct Message / Pesan Icon -->
        <a href="/pesan" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition relative flex items-center justify-center <?= ($viewParam === 'messages') ? 'text-[#CC0000]' : '' ?>" title="Pesan Langsung">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
          </svg>
          <?php if (!empty($unreadMessagesCount) && $unreadMessagesCount > 0): ?>
            <span class="absolute top-1 right-1 w-2 h-2 bg-[#CC0000] rounded-full ring-2 ring-white dark:ring-zinc-900"></span>
          <?php endif; ?>
        </a>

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
  </header>`;

const h1Replacement = `  <?php
    $h1ProfileUrl = $currentUser ? ('/profil/' . urlencode($currentUser['username'] ?? '')) : '/studio/?tab=login';
    $h1Avatar = $currentUser ? getSafeUserAvatar($currentUser['avatar'] ?? '') : '';
    $h1Initials = $currentUser ? strtoupper(mb_substr($currentUser['name'] ?? 'U', 0, 1)) : 'U';
  ?>
  <header class="bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 sticky top-0 z-40 shadow-xs transition-colors w-full">
    <!-- ============================================== -->
    <!-- MOBILE HEADER 1 (PATEN KHUSUS HP md:hidden)   -->
    <!-- Kiri: Profil | Tengah: Logo | Kanan: Dinamis   -->
    <!-- ============================================== -->
    <div class="flex md:hidden items-center justify-between px-3.5 h-14 w-full relative">
      <!-- 1. KIRI ATAS: Avatar / Ikon Profil Pengguna -->
      <a href="<?= htmlspecialchars($h1ProfileUrl) ?>" class="flex items-center shrink-0" title="Profil Saya">
        <?php if ($currentUser && !empty($h1Avatar)): ?>
          <img src="<?= htmlspecialchars($h1Avatar) ?>" alt="<?= htmlspecialchars($currentUser['name'] ?? 'Profil') ?>" class="w-8 h-8 rounded-full object-cover border-2 border-zinc-200 dark:border-zinc-700 shadow-2xs">
        <?php elseif ($currentUser): ?>
          <div class="w-8 h-8 rounded-full bg-[#CC0000] text-white font-black text-xs flex items-center justify-center border-2 border-zinc-200 dark:border-zinc-700 shadow-2xs">
            <?= htmlspecialchars($h1Initials) ?>
          </div>
        <?php else: ?>
          <div class="w-8 h-8 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 flex items-center justify-center border border-zinc-200 dark:border-zinc-700">
            <svg class="w-4.5 h-4.5 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
          </div>
        <?php endif; ?>
      </a>

      <!-- 2. TENGAH: Logo / Brand Icon Resmi -->
      <div class="absolute left-1/2 -translate-x-1/2 flex items-center justify-center">
        <?php if ($isGentsPage): ?>
          <a href="/gents" class="flex items-center justify-center" title="Gents">
            <img src="/logo_gents/logogents_bw.jpg" alt="Gents" class="h-8 w-auto object-contain dark:hidden" onerror="this.onerror=null; this.src='/icon/LogoH-removebg-preview.png';">
            <img src="/logo_gents/logogents_bh.jpg" alt="Gents" class="h-8 w-auto object-contain hidden dark:block" onerror="this.onerror=null; this.src='/icon/Logow-removebg-preview.png';">
          </a>
        <?php else: ?>
          <a href="/" class="flex items-center justify-center" title="Good News Nusantara">
            <img src="/NewLogoGNN/HeaderW.jpg" alt="Good News Nusantara" class="h-8 w-auto object-contain dark:hidden" onerror="this.onerror=null; this.src='/icon/Logow-removebg-preview.png';">
            <img src="/NewLogoGNN/HeaderH.jpg" alt="Good News Nusantara" class="h-8 w-auto object-contain hidden dark:block" onerror="this.onerror=null; this.src='/icon/LogoH-removebg-preview.png';">
          </a>
        <?php endif; ?>
      </div>

      <!-- 3. KANAN ATAS: Dinamis Sesuai Halaman Aktif -->
      <div class="flex items-center gap-1 shrink-0">
        <?php if ($isProfilePage): ?>
          <!-- Khusus Halaman Profil: Tombol Settings / Pengaturan (⚙️) -->
          <a href="/studio/?tab=settings" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Pengaturan Profil">
            <svg class="w-5 h-5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
              <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
          </a>

        <?php elseif ($viewParam === 'messages'): ?>
          <!-- Halaman Message: Tombol Cari (🔍) & Buat Pesan Baru (➕) -->
          <button type="button" onclick="toggleSearchBar()" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Cari Pesan">
            <svg class="w-5 h-5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
          </button>
          <button type="button" onclick="if(typeof openNewChatSearchModal === 'function'){openNewChatSearchModal();}else{window.location.href='/pesan';}" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Buat Pesan Baru">
            <svg class="w-5 h-5 stroke-[2.4]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
          </button>

        <?php elseif ($isGentsightPage): ?>
          <!-- Halaman Gentsight: Tombol Cari (🔍) & Menu Garis 3 (☰) -->
          <button type="button" onclick="toggleSearchBar()" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Cari">
            <svg class="w-5 h-5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
          </button>
          <button type="button" onclick="toggleMobileNavDrawer()" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Menu Gentsight">
            <svg class="w-5 h-5 stroke-[2.4]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
          </button>

        <?php else: ?>
          <!-- Halaman Gents / News / Loker: Tombol Cari (🔍) & Notifikasi (🔔) -->
          <button type="button" onclick="toggleSearchBar()" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Cari">
            <svg class="w-5 h-5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
          </button>
          <a href="/notifikasi" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition relative flex items-center justify-center" title="Notifikasi">
            <svg class="w-5 h-5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
            <?php if (!empty($unreadNotifCount) && $unreadNotifCount > 0): ?>
              <span class="absolute top-1 right-1 w-2 h-2 bg-[#CC0000] rounded-full ring-2 ring-white dark:ring-zinc-900"></span>
            <?php endif; ?>
          </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- ============================================== -->
    <!-- DESKTOP HEADER 1 (TERSEDIA DI LAYAR LEBAR md:) -->
    <!-- ============================================== -->
    <div class="hidden md:flex max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 items-center justify-between gap-3 h-16 sm:h-20 w-full">
      
      <!-- Logo Dinamis: GNN untuk /news, Gents untuk /gents -->
      <?php if ($isGentsPage): ?>
        <a href="/gents" class="flex items-center shrink-0 group select-none py-1" title="Gents by Good News Nusantara">
          <img src="/logo_gents/logogents_bw.jpg" alt="Gents" class="h-10 sm:h-12 w-auto object-contain dark:hidden" id="logoGentsImgDesk">
          <img src="/logo_gents/logogents_bh.jpg" alt="Gents" class="h-10 sm:h-12 w-auto object-contain hidden dark:block" id="logoGentsImgDarkDesk">
        </a>
      <?php else: ?>
        <a href="/" class="flex items-center shrink-0 group select-none py-1" title="Good News Nusantara">
          <img src="/NewLogoGNN/HeaderW.jpg" alt="Good News Nusantara" class="h-10 sm:h-12 w-auto object-contain dark:hidden" id="logoGnnImgDesk">
          <img src="/NewLogoGNN/HeaderH.jpg" alt="Good News Nusantara" class="h-10 sm:h-12 w-auto object-contain hidden dark:block" id="logoGnnImgDarkDesk">
        </a>
      <?php endif; ?>

      <!-- Menu Utama Desktop: News, Gents, Loker, Gentsight (Paten Header 1) -->
      <nav class="flex items-center justify-center gap-2 sm:gap-6 flex-1 max-w-lg mx-auto">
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
        <a href="/gents"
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

        <!-- 4. Gentsight (KOL Management & 5% Referral) -->
        <a href="/gentsight"
           class="relative py-2.5 px-3 sm:px-4 text-xs sm:text-sm font-black flex items-center gap-2 rounded-xl transition-all <?= $isGentsightPage ? 'text-[#CC0000] font-black' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>"
           title="Gentsight: KOL Management, Proyek Kampanye & Referral 5%">
          <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 <?= $isGentsightPage ? 'stroke-[#CC0000]' : 'stroke-current' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z"/>
          </svg>
          <span>Gentsight</span>
          <?php if ($isGentsightPage): ?>
            <span class="absolute bottom-0 inset-x-2 h-[3px] bg-[#CC0000] rounded-full"></span>
          <?php endif; ?>
        </a>
      </nav>

      <!-- Right Header Desktop: Search, Direct Message, Profile/Account -->
      <div class="flex items-center gap-2 sm:gap-3 shrink-0">
        <!-- Search Button Desktop -->
        <button type="button" onclick="toggleSearchBar()" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition cursor-pointer" title="Cari Berita">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
          </svg>
        </button>

        <!-- Direct Message Desktop -->
        <a href="/pesan" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition relative flex items-center justify-center <?= ($viewParam === 'messages') ? 'text-[#CC0000]' : '' ?>" title="Pesan Langsung">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
          </svg>
          <?php if (!empty($unreadMessagesCount) && $unreadMessagesCount > 0): ?>
            <span class="absolute top-1 right-1 w-2 h-2 bg-[#CC0000] rounded-full ring-2 ring-white dark:ring-zinc-900"></span>
          <?php endif; ?>
        </a>

        <!-- Profile/Login Icon Desktop -->
        <a href="<?= htmlspecialchars($h1ProfileUrl) ?>" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition flex items-center justify-center" title="Akun Saya">
          <?php if ($currentUser && !empty($h1Avatar)): ?>
            <img src="<?= htmlspecialchars($h1Avatar) ?>" alt="<?= htmlspecialchars($currentUser['name'] ?? 'Profil') ?>" class="w-6 h-6 rounded-full object-cover border border-zinc-200 dark:border-zinc-700">
          <?php else: ?>
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
          <?php endif; ?>
        </a>
      </div>
    </div>

    <!-- Search Popup Dropdown (Desktop & Mobile) -->
    <div id="searchDropdownBar" class="hidden absolute top-full left-0 right-0 bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 p-3 shadow-lg z-50">
      <div class="max-w-xl mx-auto flex items-center gap-2">
        <form method="GET" action="/" class="relative flex-1">
          <input type="text" name="q" id="headerSearchInput" value="<?= htmlspecialchars($queryParam) ?>" placeholder="Ketik kata kunci berita atau topik & tekan Enter..." class="w-full bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-full py-2 pl-4 pr-10 text-xs sm:text-sm font-medium text-zinc-900 dark:text-white placeholder-zinc-400 focus:outline-none focus:border-[#CC0000]">
          <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-zinc-400 hover:text-[#CC0000]">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
          </button>
        </form>
        <button type="button" onclick="toggleSearchBar()" class="p-2 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 text-xs font-bold">
          ✕
        </button>
      </div>
    </div>
  </header>`;

// ==============================================================
// 2. UPDATE FOOTER BOTTOM NAVIGATION BAR (5 MENUBAR PATEN)
// Gents (🏠) | News (📃) | Message (✈️) | Loker (💼) | Gentsight (✨)
// ==============================================================
const bottomNavTarget = `  <!-- ============================================================== -->
  <!-- MOBILE BOTTOM NAVIGATION BAR (KHUSUS TAMPILAN HP) -->
  <!-- Home (Feeds), News (Berita), Gent (Tulis), Notifikasi, Profil -->
  <!-- ============================================================== -->
  <?php
    // Cek unread notification count
    $unreadNotifCount = 0;
    if ($currentUserId) {
        try {
            $stUnr = $db->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND is_read = 0");
            $stUnr->execute([$currentUserId]);
            $unreadNotifCount = (int)($stUnr->fetch()['cnt'] ?? 0);
        } catch (Exception $e) {}
    }

    $isHomeActive = ($viewParam === 'feeds');
    $isNewsActive = ($viewParam === 'news' || (empty($viewParam) && empty($articleParam) && empty($pageParam) && empty($queryParam)));
    $isNotifActive = ($viewParam === 'notifications');
    $isProfileActive = ($viewParam === 'author' && !empty($_GET['user']) && $currentUser && strtolower($_GET['user']) === strtolower($currentUser['username'] ?? ''));
    $myProfileUrl = $currentUser ? ('/profil/' . urlencode($currentUser['username'] ?? '')) : '/studio/?tab=login';
    $myAvatar = $currentUser ? getSafeUserAvatar($currentUser['avatar'] ?? '') : '';
  ?>
  <nav class="md:hidden fixed bottom-0 inset-x-0 z-50 bg-white/95 dark:bg-zinc-900/95 backdrop-blur-md border-t border-zinc-200/90 dark:border-zinc-800/90 pb-[env(safe-area-inset-bottom)] shadow-[0_-4px_20px_rgba(0,0,0,0.06)]">
    <div class="grid grid-cols-5 items-center h-12 px-1 max-w-md mx-auto">
      
      <!-- 1. HOME (Beranda Feeds) -->
      <a href="/gents" class="flex items-center justify-center h-full transition group <?= $isHomeActive ? 'text-[#E64A19]' : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>" title="Home (Feeds)">
        <div class="relative flex items-center justify-center p-1.5 rounded-full transition group-hover:bg-zinc-100 dark:group-hover:bg-zinc-800">
          <svg class="w-6 h-6 <?= $isHomeActive ? 'stroke-[2.5]' : 'stroke-2' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
          </svg>
          <?php if ($isHomeActive): ?>
            <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-[#E64A19]"></span>
          <?php endif; ?>
        </div>
      </a>

      <!-- 2. NEWS (Beranda Berita / Artikel) -->
      <a href="/news" class="flex items-center justify-center h-full transition group <?= $isNewsActive ? 'text-[#CC0000]' : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>" title="News (Berita)">
        <div class="relative flex items-center justify-center p-1.5 rounded-full transition group-hover:bg-zinc-100 dark:group-hover:bg-zinc-800">
          <svg class="w-6 h-6 <?= $isNewsActive ? 'stroke-[2.5]' : 'stroke-2' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/>
          </svg>
          <?php if ($isNewsActive): ?>
            <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-[#CC0000]"></span>
          <?php endif; ?>
        </div>
      </a>

      <!-- 3. GENT (Aksi Cepat Buat Gent di Tengah) -->
      <div class="flex items-center justify-center -mt-3.5">
        <button type="button" onclick="openGentQuickModal()" class="w-11 h-11 rounded-full bg-gradient-to-tr from-[#CC0000] to-[#E64A19] text-white flex items-center justify-center shadow-lg shadow-red-500/35 active:scale-95 transition transform cursor-pointer" title="Tulis Gent">
          <svg class="w-6 h-6 stroke-[2.6]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
          </svg>
        </button>
      </div>

      <!-- 4. NOTIFIKASI -->
      <a href="/notifikasi" class="flex items-center justify-center h-full transition group relative <?= $isNotifActive ? 'text-[#CC0000]' : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>" title="Notifikasi">
        <div class="relative flex items-center justify-center p-1.5 rounded-full transition group-hover:bg-zinc-100 dark:group-hover:bg-zinc-800">
          <svg class="w-6 h-6 <?= $isNotifActive ? 'stroke-[2.5]' : 'stroke-2' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
          </svg>
          <?php if ($unreadNotifCount > 0): ?>
            <span id="mobileNotifBadge" class="absolute top-0.5 right-0.5 w-2.5 h-2.5 bg-[#CC0000] rounded-full border-2 border-white dark:border-zinc-900"></span>
          <?php endif; ?>
          <?php if ($isNotifActive): ?>
            <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-[#CC0000]"></span>
          <?php endif; ?>
        </div>
      </a>

      <!-- 5. PROFIL -->
      <a href="<?= htmlspecialchars($myProfileUrl) ?>" class="flex items-center justify-center h-full transition group <?= $isProfileActive ? 'text-[#CC0000]' : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>" title="Profil">
        <div class="relative flex items-center justify-center p-1 rounded-full transition group-hover:bg-zinc-100 dark:group-hover:bg-zinc-800">
          <?php if ($currentUser && !empty($myAvatar)): ?>
            <img src="<?= htmlspecialchars($myAvatar) ?>" alt="<?= htmlspecialchars($currentUser['name'] ?? 'User') ?>" class="w-6 h-6 rounded-full object-cover border-2 <?= $isProfileActive ? 'border-[#CC0000]' : 'border-zinc-300 dark:border-zinc-700' ?>">
          <?php else: ?>
            <svg class="w-6 h-6 <?= $isProfileActive ? 'stroke-[2.5]' : 'stroke-2' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
          <?php endif; ?>
          <?php if ($isProfileActive): ?>
            <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-[#CC0000]"></span>
          <?php endif; ?>
        </div>
      </a>

    </div>
  </nav>`;

const bottomNavReplacement = `  <!-- ============================================================== -->
  <!-- MOBILE BOTTOM NAVIGATION BAR (PATEN 5 MENUBAR RESMI)            -->
  <!-- Gents (🏠) | News (📃) | Message (✈️) | Loker (💼) | Gentsight (✨) -->
  <!-- ============================================================== -->
  <?php
    $bNavGentsActive = ($viewParam === 'feeds' || $isGentsPage);
    $bNavNewsActive = ($viewParam === 'news' || (empty($viewParam) && empty($articleParam) && empty($pageParam) && empty($queryParam)) || $isNewsPage);
    $bNavMsgActive = ($viewParam === 'messages');
    $bNavLokerActive = ($viewParam === 'loker');
    $bNavGentsightActive = ($viewParam === 'gentsight');
  ?>
  <nav class="md:hidden fixed bottom-0 inset-x-0 z-50 bg-white/95 dark:bg-zinc-900/95 backdrop-blur-md border-t border-zinc-200/90 dark:border-zinc-800/90 pb-[env(safe-area-inset-bottom)] shadow-[0_-4px_20px_rgba(0,0,0,0.06)]">
    <div class="grid grid-cols-5 items-center h-14 px-1 max-w-md mx-auto text-[11px] font-bold">
      
      <!-- 1. Gents (🏠) -->
      <a href="/gents" class="flex flex-col items-center justify-center h-full transition group <?= $bNavGentsActive ? 'text-[#CC0000] font-black' : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>" title="Gents (Feeds)">
        <div class="relative flex flex-col items-center justify-center gap-0.5">
          <svg class="w-5 h-5 <?= $bNavGentsActive ? 'stroke-[2.4]' : 'stroke-2' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
          </svg>
          <span class="text-[10px] leading-tight">Gents</span>
          <?php if ($bNavGentsActive): ?>
            <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-[#CC0000]"></span>
          <?php endif; ?>
        </div>
      </a>

      <!-- 2. News (📃) -->
      <a href="/news" class="flex flex-col items-center justify-center h-full transition group <?= $bNavNewsActive ? 'text-[#CC0000] font-black' : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>" title="News (Berita)">
        <div class="relative flex flex-col items-center justify-center gap-0.5">
          <svg class="w-5 h-5 <?= $bNavNewsActive ? 'stroke-[2.4]' : 'stroke-2' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/>
          </svg>
          <span class="text-[10px] leading-tight">News</span>
          <?php if ($bNavNewsActive): ?>
            <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-[#CC0000]"></span>
          <?php endif; ?>
        </div>
      </a>

      <!-- 3. Message (✈️) -->
      <a href="/pesan" class="flex flex-col items-center justify-center h-full transition group relative <?= $bNavMsgActive ? 'text-[#CC0000] font-black' : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>" title="Pesan (Chat)">
        <div class="relative flex flex-col items-center justify-center gap-0.5">
          <svg class="w-5 h-5 <?= $bNavMsgActive ? 'stroke-[2.4]' : 'stroke-2' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
          </svg>
          <span class="text-[10px] leading-tight">Message</span>
          <?php if (!empty($unreadMessagesCount) && $unreadMessagesCount > 0): ?>
            <span class="absolute -top-1 -right-2 px-1.5 py-0.2 rounded-full bg-[#CC0000] text-white text-[9px] font-black leading-none">
              <?= $unreadMessagesCount > 9 ? '9+' : $unreadMessagesCount ?>
            </span>
          <?php endif; ?>
          <?php if ($bNavMsgActive): ?>
            <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-[#CC0000]"></span>
          <?php endif; ?>
        </div>
      </a>

      <!-- 4. Loker (💼) -->
      <a href="/loker" class="flex flex-col items-center justify-center h-full transition group <?= $bNavLokerActive ? 'text-[#CC0000] font-black' : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>" title="Loker">
        <div class="relative flex flex-col items-center justify-center gap-0.5">
          <svg class="w-5 h-5 <?= $bNavLokerActive ? 'stroke-[2.4]' : 'stroke-2' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
          </svg>
          <span class="text-[10px] leading-tight">Loker</span>
          <?php if ($bNavLokerActive): ?>
            <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-[#CC0000]"></span>
          <?php endif; ?>
        </div>
      </a>

      <!-- 5. Gentsight (✨) -->
      <a href="/gentsight" class="flex flex-col items-center justify-center h-full transition group <?= $bNavGentsightActive ? 'text-[#CC0000] font-black' : 'text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>" title="Gentsight">
        <div class="relative flex flex-col items-center justify-center gap-0.5">
          <svg class="w-5 h-5 <?= $bNavGentsightActive ? 'stroke-[2.4]' : 'stroke-2' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z"/>
          </svg>
          <span class="text-[10px] leading-tight">Gentsight</span>
          <?php if ($bNavGentsightActive): ?>
            <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 w-1.5 h-1.5 rounded-full bg-[#CC0000]"></span>
          <?php endif; ?>
        </div>
      </a>

    </div>
  </nav>`;

// ==============================================================
// 3. UPDATE FLOATING ACTION BUTTON (PENSIL MENGAMBANG)
// Posisi: di kanan bawah di atas footer (bottom-20) pada page Gent, News, Loker
// ==============================================================
const fabTarget = `      <!-- Floating Action Button (FAB) Kanan Bawah dengan 2 Menu: Buat Gent & Buat Artikel -->
      <div class="fixed bottom-6 right-6 z-40">
        <!-- Floating Menu Options (Muncul saat tombol pensil ditekan) -->
        <div id="fabCreateMenu" class="hidden mb-3 flex flex-col items-end gap-2.5 transition-all">
          <!-- 1. Tombol Buat Gent (Membuka /feeds/compose) -->
          <a href="/gents/compose" class="group flex items-center gap-2.5 px-4 py-2.5 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-xl hover:bg-orange-50 dark:hover:bg-orange-950/30 transition transform hover:scale-102">
            <span class="text-xs font-bold text-zinc-800 dark:text-zinc-200 group-hover:text-[#E64A19] whitespace-nowrap">Buat Gent</span>
            <div class="w-8 h-8 rounded-xl bg-orange-500 text-white flex items-center justify-center shadow-xs shrink-0">
              <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
            </div>
          </a>

          <!-- 2. Tombol Buat Artikel (Membuka /tulis) -->
          <a href="/tulis" class="group flex items-center gap-2.5 px-4 py-2.5 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-xl hover:bg-red-50 dark:hover:bg-red-950/30 transition transform hover:scale-102">
            <span class="text-xs font-bold text-zinc-800 dark:text-zinc-200 group-hover:text-[#CC0000] whitespace-nowrap">Buat Artikel</span>
            <div class="w-8 h-8 rounded-xl bg-[#CC0000] text-white flex items-center justify-center shadow-xs shrink-0">
              <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
            </div>
          </a>
        </div>

        <!-- Tombol Utama Pensil (FAB Toggle) -->
        <button type="button" id="fabToggleBtn" onclick="toggleFabMenu()" class="w-14 h-14 rounded-full bg-gradient-to-tr from-[#CC0000] to-[#E64A19] hover:from-[#b00000] hover:to-[#d04215] text-white shadow-xl flex items-center justify-center transition-all transform hover:scale-105 active:scale-95 cursor-pointer" title="Buat Konten Baru">
          <svg id="fabPencilIcon" class="w-6 h-6 stroke-[2.2] transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
          <svg id="fabCloseIcon" class="w-6 h-6 stroke-[2.2] hidden transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
      </div>`;

const fabReplacement = `      <!-- Floating Action Button (FAB Pensil Mengambang) di atas Footer Menubar -->
      <?php
        $showFab = ($isGentsPage || $isNewsPage || $isLokerPage);
      ?>
      <?php if ($showFab): ?>
        <div class="fixed bottom-20 md:bottom-8 right-4 sm:right-6 z-40">
          <!-- Floating Menu Options (Muncul saat tombol pensil ditekan) -->
          <div id="fabCreateMenu" class="hidden mb-3 flex flex-col items-end gap-2.5 transition-all">
            <!-- 1. Tombol Buat Gent (Membuka modal atau /gents/compose) -->
            <a href="/gents/compose" class="group flex items-center gap-2.5 px-4 py-2 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-xl hover:bg-orange-50 dark:hover:bg-orange-950/30 transition transform hover:scale-102">
              <span class="text-xs font-bold text-zinc-800 dark:text-zinc-200 group-hover:text-[#E64A19] whitespace-nowrap">Tulis Gent</span>
              <div class="w-8 h-8 rounded-xl bg-orange-500 text-white flex items-center justify-center shadow-xs shrink-0">
                <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
              </div>
            </a>

            <!-- 2. Tombol Buat Artikel (Membuka /tulis) -->
            <a href="/tulis" class="group flex items-center gap-2.5 px-4 py-2 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-xl hover:bg-red-50 dark:hover:bg-red-950/30 transition transform hover:scale-102">
              <span class="text-xs font-bold text-zinc-800 dark:text-zinc-200 group-hover:text-[#CC0000] whitespace-nowrap">Tulis Artikel</span>
              <div class="w-8 h-8 rounded-xl bg-[#CC0000] text-white flex items-center justify-center shadow-xs shrink-0">
                <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
              </div>
            </a>

            <!-- 3. Tombol Pasang Loker -->
            <a href="/loker" class="group flex items-center gap-2.5 px-4 py-2 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-xl hover:bg-blue-50 dark:hover:bg-blue-950/30 transition transform hover:scale-102">
              <span class="text-xs font-bold text-zinc-800 dark:text-zinc-200 group-hover:text-blue-600 whitespace-nowrap">Pasang Loker</span>
              <div class="w-8 h-8 rounded-xl bg-blue-600 text-white flex items-center justify-center shadow-xs shrink-0">
                <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
              </div>
            </a>
          </div>

          <!-- Tombol Utama Pensil (FAB Unggah Mengambang) -->
          <button type="button" id="fabToggleBtn" onclick="toggleFabMenu()" class="w-13 h-13 sm:w-14 sm:h-14 rounded-full bg-gradient-to-tr from-[#CC0000] to-[#E64A19] hover:from-[#b00000] hover:to-[#d04215] text-white shadow-xl flex items-center justify-center transition-all transform hover:scale-105 active:scale-95 cursor-pointer ring-4 ring-white/50 dark:ring-zinc-900/50" title="Unggah / Buat Konten">
            <svg id="fabPencilIcon" class="w-6 h-6 stroke-[2.2] transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
            <svg id="fabCloseIcon" class="w-6 h-6 stroke-[2.2] hidden transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
          </button>
        </div>
      <?php endif; ?>`;

let success = true;

if (content.includes(h1Target)) {
  content = content.replace(h1Target, h1Replacement);
  console.log('✅ H1 replaced successfully');
} else {
  console.error('❌ h1Target not found');
  success = false;
}

if (content.includes(bottomNavTarget)) {
  content = content.replace(bottomNavTarget, bottomNavReplacement);
  console.log('✅ Bottom Nav replaced successfully');
} else {
  console.error('❌ bottomNavTarget not found');
  success = false;
}

if (content.includes(fabTarget)) {
  content = content.replace(fabTarget, fabReplacement);
  console.log('✅ FAB replaced successfully');
} else {
  console.error('❌ fabTarget not found');
  success = false;
}

if (success) {
  fs.writeFileSync('public/index.php', content, 'utf8');
  console.log('🚀 ALL UPDATES SAVED TO public/index.php');
} else {
  console.log('⚠️ Skipping write due to missing targets');
}
